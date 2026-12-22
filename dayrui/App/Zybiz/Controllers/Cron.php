<?php namespace Phpcmf\Controllers;

/**
 * 计划任务控制器（F-2 对账生产入口 / F-8 发货自动完成）
 *
 * 供服务器 cron 调用，密钥保护：config/custom.php zy_cron_key（留空 = 全部拒绝）。
 * 密钥优先走请求头 X-Zy-Cron-Key（安全加固 P1-2：URL 参数会落入 access.log，
 * 头方式不落日志；URL 参数保留兼容，建议停用）。
 *   每日对账：index.php?s=zybiz&c=cron&m=reconcile
 *   自动完成：index.php?s=zybiz&c=cron&m=auto_complete
 *
 * 建议服务器 crontab（示例，每日 08:30 对账、每 30 分钟自动完成巡检）：
 *   30 8 * * * curl -s -H "X-Zy-Cron-Key: 密钥" "https://站点/index.php?s=zybiz&c=cron&m=reconcile" >/dev/null
 *   *\/30 * * * * curl -s -H "X-Zy-Cron-Key: 密钥" "https://站点/index.php?s=zybiz&c=cron&m=auto_complete" >/dev/null
 *
 * 后台另有手动对账页（管理员任意日期）：zybiz/order/reconcile
 */

class Cron extends \Phpcmf\Common {

    /** 密钥校验：通过返回 true，失败直接输出 JSON 并终止 */
    private function _auth() {

        $cfg = '';
        $custom = WEBPATH.'config/custom.php';
        if (is_file($custom)) {
            $arr = require $custom;
            $cfg = (string)($arr['zy_cron_key'] ?? '');
        }
        if ($cfg === '') {
            $this->_json(0, '计划任务未启用：请在 config/custom.php 设置 zy_cron_key');
        }
        // P1-2：优先请求头，兼容 URL 参数（老 crontab 不改也能跑）
        $key = (string)($_SERVER['HTTP_X_ZY_CRON_KEY'] ?? '');
        if ($key === '') {
            $key = (string)\Phpcmf\Service::L('input')->get('key');
        }
        if (!hash_equals($cfg, $key)) {
            // 简单限频防爆破：同 IP 每分钟 10 次
            $this->_rate_limit('cron_auth', 10, 60);
            $this->_json(0, '密钥错误');
        }
        return true;
    }

    /** 简易文件限频（与 Order::status 同风格） */
    private function _rate_limit($key, $max, $window) {

        $dir = ROOTPATH.'cache/zy_rate/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $f = $dir.md5($key.'|'.$ip).'.json';
        $now = SYS_TIME;
        $data = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
        if (!is_array($data) || ($now - (int)($data['start'] ?? 0)) >= $window) {
            $data = ['start' => $now, 'n' => 0];
        }
        $data['n']++;
        @file_put_contents($f, json_encode($data), LOCK_EX);
        if ($data['n'] > $max) {
            $this->_json(0, '请求过于频繁');
        }
    }

    /** 写 cron 日志（按日轮转，7 天） */
    private function _log($line) {

        try {
            $dir = ROOTPATH.'cache/';
            $file = $dir.'zy_cron_'.date('Ymd').'.log';
            file_put_contents($file, date('Y-m-d H:i:s').' '.$line.PHP_EOL, FILE_APPEND | LOCK_EX);
            foreach (glob($dir.'zy_cron_*.log') ?: [] as $old) {
                if (basename($old) < 'zy_cron_'.date('Ymd', SYS_TIME - 86400 * 7)) {
                    @unlink($old);
                }
            }
        } catch (\Throwable $e) {
            // 日志失败不影响业务
        }
    }

    /**
     * 日终对账（F-2）：跑昨日（或 ?day=YYYY-MM-DD），差异超过阈值邮件告警业务员
     */
    public function reconcile() {

        $this->_auth();
        $day = dr_safe_replace((string)\Phpcmf\Service::L('input')->get('day'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
            $day = date('Y-m-d', SYS_TIME - 3600 * 24); // 默认昨日
        }

        $r = \Phpcmf\Service::M('pay_lib', 'zybiz')->reconcile($day);
        $diff = (float)$r['diff'];
        $r['alert'] = 0;

        // 差异告警：>1 分视为异常（分单位容忍浮点尾差）
        if (abs($diff) > 0.01) {
            $r['alert'] = 1;
            $to = \Phpcmf\Service::M('lead', 'zybiz')->salesman_email();
            if ($to) {
                $subject = '【中亿泰昌】对账差异告警 '.$day.' 差额 '.$diff.' 元';
                $body = '<p>日终对账发现差异，请登录后台核对：</p>'
                    .'<p>日期：'.$day.'<br>'
                    .'订单有效收款：'.$r['order_total'].' 元<br>'
                    .'寄样邮费收入：'.$r['fee_total'].' 元<br>'
                    .'回调日志入账：'.$r['notify_total'].' 元<br>'
                    .'官方成功流水：'.$r['paylog_total'].' 元<br>'
                    .'<b style="color:#d4380d">差额：'.$diff.' 元</b></p>'
                    .'<p>后台对账页：'.dr_url('zybiz/order/reconcile', ['day' => $day]).'</p>';
                try {
                    $mail = \Phpcmf\Service::M('Email')->sendmail($to, $subject, $body);
                    $r['mail'] = (int)($mail[0] ?? 0) === 1 ? '已发送' : '发送失败：'.($mail[1] ?? '');
                } catch (\Throwable $e) {
                    $r['mail'] = '邮件异常：'.$e->getMessage();
                }
            } else {
                $r['mail'] = '未配置业务员邮箱，仅落日志';
            }
            $this->_log('RECONCILE_DIFF day='.$day.' diff='.$diff.' order='.$r['order_total'].' paylog='.$r['paylog_total']);
        } else {
            $this->_log('RECONCILE_OK day='.$day.' diff='.$diff);
        }

        $this->_json(1, abs($diff) > 0.01 ? '对账完成，存在差异，请查看邮件/日志' : '对账完成，无差异', $r);
    }

    /**
     * 发货自动完成（F-8）：SHIPPED 超过 zy_auto_complete_days 天 → COMPLETED
     * 以 updatetime 近似发货时间（发货动作会刷新 updatetime）
     */
    public function auto_complete() {

        $this->_auth();
        $custom = is_file(WEBPATH.'config/custom.php') ? require WEBPATH.'config/custom.php' : [];
        $days = max(1, (int)($custom['zy_auto_complete_days'] ?? 7));
        $deadline = SYS_TIME - $days * 86400;

        $orderM = \Phpcmf\Service::M('order', 'zybiz');
        $rows = $orderM->db->table('zy_order')
            ->select('id, order_sn')
            ->where('status', \Phpcmf\Model\Zybiz\Order::SHIPPED)
            ->where('updatetime <=', $deadline)
            ->get()->getResultArray();

        $done = [];
        foreach ($rows as $r) {
            $ok = $orderM->db->table('zy_order')
                ->where('id', (int)$r['id'])
                ->where('status', \Phpcmf\Model\Zybiz\Order::SHIPPED) // 条件更新防并发误翻
                ->update([
                    'status' => \Phpcmf\Model\Zybiz\Order::COMPLETED,
                    'updatetime' => SYS_TIME,
                ]);
            if ($ok && $orderM->db->affectedRows()) {
                $done[] = (string)$r['order_sn'];
            }
        }

        if ($done) {
            $this->_log('AUTO_COMPLETE days='.$days.' count='.count($done).' sns='.implode(',', $done));
        }
        $this->_json(1, '自动完成巡检结束', [
            'days' => $days,
            'deadline' => date('Y-m-d H:i:s', $deadline),
            'completed' => $done,
        ]);
    }
}
