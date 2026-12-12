<?php namespace Phpcmf\Model\Zybiz;

/**
 * 线索模型（T2-07 / FR-FORM-01/02/03/04）
 *
 * 物理表：dr_zy_lead（线索）+ dr_zy_notify_log（通知重试日志）
 * 提交流程：校验 → 落库 → record_form 会员归并（FR-MEMBER-02）→ 通知业务员（失败不阻塞，落重试日志）
 * 文档原设计走迅睿表单系统 hooks，大众版无 Form 应用 → 绿区自建（与 faq 同先例），
 * 提交钩子等价为本控制器的 submit 后处理链。
 */

class Lead extends \Phpcmf\Model {

    protected $tbl = 'zy_lead';

    /** 跟进状态（FR-FORM-04） */
    const WAIT  = 0; // 待跟进
    const CONTACTED = 1; // 已联系
    const SAMPLED = 2; // 已寄样
    const DEAL = 3; // 已成交
    const INVALID = 4; // 无效

    public static $followName = [
        0 => '待跟进', 1 => '已联系', 2 => '已寄样', 3 => '已成交', 4 => '无效',
    ];

    /** 类型 */
    public static $typeName = [
        'sample' => '寄样', 'quote' => '报价',
    ];

    protected function tb() {
        return $this->db->table($this->tbl);
    }

    /**
     * 前台提交线索（字段压缩到 3 行：联系方式/需求产品/备注，FR-FORM-01/02）
     * @param array $in [type, name, phone, product_model, source_page, note]
     * @return array [code, msg, data]
     */
    public function submit($in) {

        $type = ($in['type'] ?? '') === 'sample' ? 'sample' : 'quote';
        $name = dr_safe_replace(trim((string)($in['name'] ?? '')));
        $phone = dr_safe_replace(trim((string)($in['phone'] ?? '')));
        $model = dr_safe_replace(trim((string)($in['product_model'] ?? '')));
        $source = dr_safe_replace(trim((string)($in['source_page'] ?? '')));
        $note = dr_safe_replace(trim((string)($in['note'] ?? '')));

        if (!preg_match('/^1[3-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9]$/', $phone)) {
            return [0, '请填写正确的手机号', []];
        }
        if ($name === '') {
            return [0, '请填写联系人姓名', []];
        }

        $now = SYS_TIME;
        try {
            $this->tb()->insert([
                'type' => $type,
                'name' => $name,
                'phone' => $phone,
                'product_model' => $model,
                'source_page' => mb_substr($source, 0, 255),
                'note' => mb_substr($note, 0, 500),
                'follow_status' => self::WAIT,
                'follow_note' => '',
                'uid' => (int)($in['uid'] ?? 0),
                'ip' => \Phpcmf\Service::L('input')->ip_address(),
                'inputtime' => $now,
                'updatetime' => $now,
            ]);
        } catch (\Throwable $e) {
            if (IS_DEV) {
                return [0, '提交异常: '.$e->getMessage(), []];
            }
            return [0, '提交失败，请稍后重试', []];
        }
        $leadId = $this->db->insertID();

        // 会员归并（FR-MEMBER-02：表单提交回写会员档案）
        try {
            \Phpcmf\Service::M('member_ext', 'zybiz')->record_form($phone, (int)($in['uid'] ?? 0), $name);
        } catch (\Throwable $e) {
            log_message('error', 'Zybiz线索会员归并失败 lead='.$leadId.' : '.$e->getMessage());
        }

        // 通知业务员（FR-FORM-03：失败不阻塞提交，落重试日志）
        $notify = $this->notify_salesman($leadId, [
            'type' => $type,
            'name' => $name,
            'phone' => $phone,
            'model' => $model,
            'note' => $note,
            'source' => $source,
        ]);

        return [1, '提交成功，我们会尽快联系您', ['id' => $leadId, 'notify' => $notify]];
    }

    /**
     * 通知业务员：邮件（FR-FORM-03）。失败/无SMTP配置均落 zy_notify_log 重试日志
     * @return array [ok, msg]
     */
    public function notify_salesman($leadId, $d) {

        $to = $this->salesman_email();
        if (!$to) {
            $this->_log_notify($leadId, $to, 0, '未配置业务员邮箱（config/custom.php zy_salesman_email）');
            return [0, '未配置业务员邮箱，已落重试日志'];
        }

        $subject = '【中亿泰昌】新线索：'.self::$typeName[$d['type']].' - '.$d['name'].' '.$d['phone'];
        $body = "新线索提交\r\n"
            . '类型：'.self::$typeName[$d['type']]."\r\n"
            . '联系人：'.$d['name']."\r\n"
            . '手机号：'.$d['phone']."\r\n"
            . '需求产品：'.($d['model'] ?: '-')."\r\n"
            . '备注：'.($d['note'] ?: '-')."\r\n"
            . '来源页：'.($d['source'] ?: '-')."\r\n"
            . '时间：'.date('Y-m-d H:i:s')."（后台可跟进处理）";

        try {
            $rt = \Phpcmf\Service::M('Email')->sendmail($to, $subject, nl2br($body));
        } catch (\Throwable $e) {
            $rt = [0, '邮件异常：'.$e->getMessage()];
        }

        $ok = (int)($rt[0] ?? 0) === 1;
        $this->_log_notify($leadId, $to, $ok ? 1 : 0, $ok ? '' : (string)($rt[1] ?? '发送失败'));
        return $ok ? [1, '通知已发送'] : [0, '通知失败已落重试日志：'.($rt[1] ?? '')];
    }

    /** 业务员邮箱（config/custom.php 返回数组键 zy_salesman_email） */
    public function salesman_email() {
        static $email = null;
        if ($email === null) {
            $email = '';
            $custom = WEBPATH.'config/custom.php';
            if (is_file($custom)) {
                $arr = require $custom;
                if (is_array($arr) && !empty($arr['zy_salesman_email'])) {
                    $email = (string)$arr['zy_salesman_email'];
                }
            }
        }
        return $email;
    }

    /** 落通知日志（重试依据） */
    protected function _log_notify($leadId, $target, $status, $error) {
        try {
            $this->db->table('zy_notify_log')->insert([
                'lead_id' => (int)$leadId,
                'channel' => 'email',
                'target' => (string)$target,
                'status' => (int)$status,
                'error' => mb_substr(dr_safe_replace((string)$error), 0, 500),
                'retry_count' => 0,
                'inputtime' => SYS_TIME,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Zybiz通知日志落库失败 lead='.$leadId);
        }
    }

    /** 重试通知失败记录（后台按钮） */
    public function retry_notify($logId) {
        $log = $this->db->table('zy_notify_log')->where('id', (int)$logId)->get()->getRowArray();
        if (!$log || (int)$log['status'] === 1) {
            return [0, '记录不存在或已发送成功'];
        }
        $lead = $this->find_by_id($log['lead_id']);
        if (!$lead) {
            return [0, '关联线索不存在'];
        }
        $rt = $this->notify_salesman($lead['id'], [
            'type' => $lead['type'],
            'name' => $lead['name'],
            'phone' => $lead['phone'],
            'model' => $lead['product_model'],
            'note' => $lead['note'],
            'source' => $lead['source_page'],
        ]);
        if ((int)$rt[0] === 1) {
            $this->db->table('zy_notify_log')->where('id', (int)$logId)->update([
                'status' => 1,
                'retry_count' => (int)$log['retry_count'] + 1,
                'error' => '',
            ]);
            return [1, '重试发送成功'];
        }
        $this->db->table('zy_notify_log')->where('id', (int)$logId)->update([
            'retry_count' => (int)$log['retry_count'] + 1,
            'error' => mb_substr((string)$rt[1], 0, 500),
        ]);
        return [0, '重试仍失败：'.(string)$rt[1]];
    }

    /**
     * 后台跟进流转（FR-FORM-04）：状态 + 备注
     */
    public function follow($leadId, $status, $note = '') {
        $status = (int)$status;
        if (!isset(self::$followName[$status])) {
            return [0, '无效的跟进状态'];
        }
        $this->tb()->where('id', (int)$leadId)->update([
            'follow_status' => $status,
            'follow_note' => mb_substr(dr_safe_replace((string)$note), 0, 500),
            'updatetime' => SYS_TIME,
        ]);
        return [1, '跟进已保存：'.self::$followName[$status]];
    }

    public function find_by_id($id) {
        return $this->tb()->where('id', (int)$id)->get()->getRowArray();
    }
}
