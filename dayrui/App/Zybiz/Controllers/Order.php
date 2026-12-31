<?php namespace Phpcmf\Controllers;

/**
 * 订单控制器 —— PC 端下单/结果/mock 回调（T2-08）
 *
 * 路由：
 *   POST index.php?s=zybiz&c=order&m=create   创建订单并返回收银台地址
 *   GET  index.php?s=zybiz&c=order&m=result   支付结果页（按单号查状态）
 *   POST index.php?s=zybiz&c=order&m=mock_notify  仅 IS_DEV：mock 支付回调
 *   POST index.php?s=zybiz&c=order&m=cancel       取消待支付订单
 *
 * 合规：payable=0 的产品在 Order::create / Pay_order::pay_before 双层拒绝；
 *       前台模板层（T2-01 show.html）不渲染可购入口（FR-PAY-04）。
 */

class Order extends \Phpcmf\Common {

    /**
     * 创建订单（PC 表单 AJAX 提交）
     */
    public function create() {

        if (!IS_POST) {
            $this->_json(0, '请求方式不正确');
        }

        $in = \Phpcmf\Service::L('input');
        // V-03：type/amount 不接受客户端传入（前台仅产品直购，金额服务端计价）
        $rt = \Phpcmf\Service::M('pay_lib', 'zybiz')->create_and_pay([
            'type' => 'product',
            'product_id' => (int)$in->post('product_id'),
            'sku_id' => (int)$in->post('sku_id'),
            'num' => (int)$in->post('num'),
            'contact_name' => (string)$in->post('contact_name'),
            'contact_phone' => (string)$in->post('contact_phone'),
            'ship_address' => (string)$in->post('ship_address'),
            'client_request_id' => (string)$in->post('client_request_id'),
            'uid' => (int)($this->uid ?? 0),
            'username' => (string)($this->member['username'] ?? ''),
        ]);

        if (!$rt[0]) {
            $this->_json(0, $rt[1]);
        }
        $this->_json(1, $rt[1], $rt[2]);
    }

    /**
     * 支付结果页（官方收银台支付完成跳回）
     */
    public function result() {

        $sn = dr_safe_replace((string)\Phpcmf\Service::L('input')->get('sn'));
        $order = $sn ? \Phpcmf\Service::M('order', 'zybiz')->find_by_sn($sn) : null;

        \Phpcmf\Service::V()->assign([
            'order' => $order,
            'status_name' => $order ? (\Phpcmf\Model\Zybiz\Order::$statusName[$order['status']] ?? '未知') : '',
            'meta_title' => '支付结果'.SITE_SEOJOIN.SITE_NAME,
            'meta_keywords' => '订单支付结果,中亿泰昌',
            'meta_description' => '中亿泰昌订单支付结果页面，展示订单支付状态与后续指引。',
        ]);
        \Phpcmf\Service::V()->display('order_result.html');
    }

    /**
     * 订单支付状态查询（结果页轮询 AJAX，只回状态不回敏感字段）
     * V-07：IP 限流 30 次/分钟（合法轮询 3 秒一次绰绰有余）
     */
    public function status() {

        $this->_rate_limit('order_status', 30, 60);

        $sn = dr_safe_replace((string)\Phpcmf\Service::L('input')->get('sn'));
        $order = $sn ? \Phpcmf\Service::M('order', 'zybiz')->find_by_sn($sn) : null;
        if (!$order) {
            $this->_json(0, '订单不存在');
        }
        $this->_json(1, 'ok', [
            'status' => (int)$order['status'],
            'paytime' => (int)$order['paytime'],
        ]);
    }

    /**
     * 简易 IP 限流（文件计数，V-07 / Cron 共用风格）
     * @return bool 是否放行；超限时直接输出 JSON 终止
     */
    protected function _rate_limit($key, $max, $window) {

        $dir = ROOTPATH.'cache/zy_rate/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; // REMOTE_ADDR-only：迅睿 ip_address() 优先读可伪造头
        $f = $dir.md5($key.'|'.$ip).'.json';
        $now = SYS_TIME;
        $data = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
        if (!is_array($data) || ($now - (int)($data['start'] ?? 0)) >= $window) {
            $data = ['start' => $now, 'n' => 0];
        }
        $data['n']++;
        @file_put_contents($f, json_encode($data), LOCK_EX);
        if ($data['n'] > $max) {
            $this->_json(0, '请求过于频繁，请稍后再试');
        }
    }

    /**
     * 我的订单（F-7 会员订单中心）：登录会员按 uid 查列表，含状态/物流/再次支付入口
     */
    public function my() {

        $uid = (int)($this->uid ?? 0);
        if (!$uid) {
            // 未登录 → 跳会员登录，登录后回跳本页（dr_url 内部会做 urlencode，勿提前编码）
            dr_redirect(dr_url('member/login/index', ['back' => dr_url('zybiz/order/my')]));
            exit;
        }

        $db = \Phpcmf\Service::M('order', 'zybiz')->db->table('zy_order')->where('uid', $uid);
        $total = $db->countAllResults(false);
        $page = max(1, (int)\Phpcmf\Service::L('input')->get('page'));
        $size = 10;
        $list = $db->orderBy('id', 'desc')->limit($size, ($page - 1) * $size)->get()->getResultArray();

        foreach ($list as $k => $r) {
            // 模板编译器不支持复杂表达式，PHP 侧先算好展示字段
            $list[$k]['status_name'] = \Phpcmf\Model\Zybiz\Order::$statusName[$r['status']] ?? '未知';
            $list[$k]['can_pay'] = ((int)$r['status'] === \Phpcmf\Model\Zybiz\Order::WAIT_PAY);
            $list[$k]['can_cancel'] = ((int)$r['status'] === \Phpcmf\Model\Zybiz\Order::WAIT_PAY);
            $list[$k]['inputtime_txt'] = date('Y-m-d H:i', (int)$r['inputtime']);
            $list[$k]['paytime_txt'] = (int)$r['paytime'] ? date('Y-m-d H:i', (int)$r['paytime']) : '-';
        }

        // 分页 HTML（迅睿模板编译器对 for 循环支持不稳，控制器生成）
        $pageHtml = '';
        for ($i = 1; $i <= (int)ceil($total / $size); $i++) {
            $pageHtml .= ($i == $page)
                ? '<b style="margin:0 6px;color:#0a58ce;">'.$i.'</b>'
                : '<a style="margin:0 6px;" href="'.dr_url('zybiz/order/my', ['page' => $i]).'">'.$i.'</a>';
        }

        \Phpcmf\Service::V()->assign([
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'pages' => (int)ceil($total / $size),
            'page_html' => $pageHtml,
            'meta_title' => '我的订单'.SITE_SEOJOIN.SITE_NAME,
            'meta_keywords' => '我的订单,订单查询,中亿泰昌',
            'meta_description' => '中亿泰昌我的订单列表，查看订单状态、物流与售后进度。',
        ]);
        \Phpcmf\Service::V()->display('order_my.html');
    }

    /**
     * 订单查询（游客可用）：单框智能识别——手机号 / 订单号(ZY开头) / 快递单号
     * 安全口径：IP 限流 10 次/分钟；列表不展示联系人姓名（手机号半公开，防陌生人枚举他人信息）
     */
    public function query() {

        $this->_rate_limit('order_query', 10, 60);

        $input = \Phpcmf\Service::L('input');
        $kw = trim((string)$input->get('kw'));

        $list = [];
        $err = '';
        $searched = ($kw !== '');
        $phoneMode = false;

        if ($searched) {
            $M = \Phpcmf\Service::M('order', 'zybiz');
            $digits = preg_replace('/\D/', '', $kw);

            if (preg_match('/^1\d{10}$/', $digits)) {
                // 手机号：SQL 归一化比对（去空格/横线/点），查该号码全部订单（新→旧）
                $db = $M->db->table('zy_order');
                $norm = "REPLACE(REPLACE(REPLACE(contact_phone, ' ', ''), '-', ''), '.', '')";
                $list = $db->where($norm, $digits)
                    ->orderBy('id', 'desc')->limit(50)
                    ->get()->getResultArray();
                $phoneMode = true;
            } elseif (preg_match('/^ZY/i', $kw)) {
                // 订单号：单笔精确查（持有完整单号 = 有凭证，明细直出）
                $o = $M->find_by_sn(dr_safe_replace($kw));
                if ($o) {
                    $list[] = $o;
                }
            } else {
                // 快递单号：已发货订单精确匹配（同上，单号即凭证）
                $shipNo = dr_safe_replace($kw);
                if ($shipNo !== '') {
                    $list = $M->db->table('zy_order')
                        ->where('ship_no', $shipNo)
                        ->orderBy('id', 'desc')->limit(50)
                        ->get()->getResultArray();
                }
            }

            if ($searched && !$list) {
                $err = '没有找到相关订单，请核对后重试';
            }
        }

        // 展示字段预处理（模板编译器不支持复杂表达式）
        if ($phoneMode) {
            // P1-3 分级展示：手机号查列表只留状态/物流/时间/打码单号，
            // 金额、产品标题、收发件人等敏感字段一律不进模板（防凭手机号枚举）
            foreach ($list as $k => $r) {
                $sn = (string)$r['order_sn'];
                $list[$k] = [
                    'order_sn' => $sn,
                    'sn_masked' => dr_safe_replace(substr($sn, 0, strlen($sn) - 4)).'****',
                    'sn_pre' => dr_safe_replace(substr($sn, 0, strlen($sn) - 4)),
                    'status' => (int)$r['status'],
                    'status_name' => \Phpcmf\Model\Zybiz\Order::$statusName[$r['status']] ?? '未知',
                    'inputtime_txt' => (int)$r['inputtime'] ? date('Y-m-d H:i', (int)$r['inputtime']) : '-',
                    'paytime_txt' => (int)$r['paytime'] ? date('Y-m-d H:i', (int)$r['paytime']) : '-',
                    'ship_company' => (string)$r['ship_company'],
                    'ship_no' => (string)$r['ship_no'],
                ];
            }
        } else {
            foreach ($list as $k => $r) {
                $list[$k]['status_name'] = \Phpcmf\Model\Zybiz\Order::$statusName[$r['status']] ?? '未知';
                $list[$k]['inputtime_txt'] = (int)$r['inputtime'] ? date('Y-m-d H:i', (int)$r['inputtime']) : '-';
                $list[$k]['paytime_txt'] = (int)$r['paytime'] ? date('Y-m-d H:i', (int)$r['paytime']) : '-';
            }
        }

        \Phpcmf\Service::V()->assign([
            'kw' => $kw,
            'searched' => $searched,
            'phone_mode' => $phoneMode,
            'err' => $err,
            'list' => $list,
            'meta_title' => '订单查询'.SITE_SEOJOIN.SITE_NAME,
            'meta_keywords' => '订单查询,订单追踪,中亿泰昌',
            'meta_description' => '中亿泰昌订单查询页面，支持手机号、订单号或快递单号查询订单进度。',
        ]);
        \Phpcmf\Service::V()->display('order_query.html');
    }

    /**
     * 分级展示明细接口（P1-3）：手机号 + 订单号前缀 + 后 4 位 命中才回明细
     * 白名单输出：产品/数量/金额/状态/时间/收货地区前缀（省/市/区），不含收件人、详细地址、手机号
     */
    public function query_detail() {

        if (!IS_POST) {
            $this->_json(0, '请求方式不正确');
        }
        $this->_rate_limit('order_qdetail', 10, 60);

        $in = \Phpcmf\Service::L('input');
        $digits = preg_replace('/\D/', '', (string)$in->post('phone'));
        $pre = dr_safe_replace((string)$in->post('pre'));
        $last4 = preg_replace('/\D/', '', (string)$in->post('last4'));
        if (!preg_match('/^1\d{10}$/', $digits) || strlen($pre) < 6 || strlen($last4) !== 4) {
            $this->_json(0, '参数不完整，请重新查询');
        }

        $M = \Phpcmf\Service::M('order', 'zybiz');
        $norm = "REPLACE(REPLACE(REPLACE(contact_phone, ' ', ''), '-', ''), '.', '')";
        $o = $M->db->table('zy_order')
            ->where($norm, $digits)
            ->like('order_sn', $pre, 'after')
            ->orderBy('id', 'desc')
            ->get()->getRowArray();

        if (!$o || substr((string)$o['order_sn'], -4) !== $last4) {
            $this->_json(0, '订单号后 4 位不匹配，请核对发货短信或下单成功页的订单编号');
        }

        // 收货地区前缀（省/市/区），详细地址不回传
        $region = '';
        $addr = (string)$o['ship_address'];
        if ($addr !== '') {
            $parts = explode('/', $addr);
            $region = implode('/', array_slice($parts, 0, 3));
        }

        $this->_json(1, 'ok', [
            'order_sn' => (string)$o['order_sn'],
            'title' => (string)$o['title'],
            'num' => (int)$o['num'],
            'amount' => (string)$o['amount'],
            'status_name' => \Phpcmf\Model\Zybiz\Order::$statusName[$o['status']] ?? '未知',
            'inputtime_txt' => (int)$o['inputtime'] ? date('Y-m-d H:i', (int)$o['inputtime']) : '-',
            'paytime_txt' => (int)$o['paytime'] ? date('Y-m-d H:i', (int)$o['paytime']) : '-',
            'region' => $region,
        ]);
    }

    /**
     * 查询页/结果页拉起支付（GET 能力 URL）：按单号拉收银台
     * 安全口径：单号含随机段不可枚举；拉起只允许付款不泄露额外信息；限流 10 次/分钟
     */
    public function payq() {

        $this->_rate_limit('order_payq', 10, 60);

        $sn = dr_safe_replace((string)\Phpcmf\Service::L('input')->get('sn'));
        $rt = \Phpcmf\Service::M('pay_lib', 'zybiz')->payq($sn);
        if (!$rt[0] || empty($rt[2]['pay_url'])) {
            // 单不存在等异常 → 回查询页
            dr_redirect(dr_url('zybiz/order/query'));
            exit;
        }
        dr_redirect($rt[2]['pay_url']);
        exit;
    }

    /**
     * 再次拉起支付（F-7）：会员单凭登录 uid，游客单凭 cancel_token
     */
    public function repay() {

        if (!IS_POST) {
            $this->_json(0, '请求方式不正确');
        }
        $in = \Phpcmf\Service::L('input');
        $sn = (string)$in->post('order_sn');
        $token = (string)$in->post('token');
        $rt = \Phpcmf\Service::M('pay_lib', 'zybiz')->repay(
            $sn,
            (int)($this->uid ?? 0),
            $token,
            (string)($this->member['username'] ?? '')
        );
        $this->_json((int)$rt[0], $rt[1], $rt[2]);
    }

    /**
     * 取消待支付订单
     */
    public function cancel() {

        if (!IS_POST) {
            $this->_json(0, '请求方式不正确');
        }
        $in = \Phpcmf\Service::L('input');
        $sn = (string)$in->post('order_sn');
        $token = (string)$in->post('token');
        $order = $sn ? \Phpcmf\Service::M('order', 'zybiz')->find_by_sn($sn) : null;
        if (!$order) {
            $this->_json(0, '订单不存在');
        }
        if ((int)$order['status'] !== 0) {
            $this->_json(0, '仅待支付订单可取消');
        }
        // V-04：游客订单取消必须凭建单时下发的 cancel_token（防枚举单号取消他人订单）
        if ($token === '' || !hash_equals((string)$order['cancel_token'], $token)) {
            $this->_json(0, '取消凭据无效');
        }
        $rt = \Phpcmf\Service::M('order', 'zybiz')->cancel($order['id'], $token, $this->uid !== null ? (int)$this->uid : null);
        $this->_json($rt ? 1 : 0, $rt ? '订单已取消' : '取消失败');
    }

    /**
     * mock 支付回调（仅 IS_DEV；与真实回调同一官方路径）
     */
    public function mock_notify() {

        if (!IS_DEV) {
            $this->_json(0, 'mock 仅限开发环境');
        }
        if (!IS_POST) {
            $this->_json(0, '请求方式不正确');
        }
        $sn = (string)\Phpcmf\Service::L('input')->post('order_sn');
        $rt = \Phpcmf\Service::M('pay_lib', 'zybiz')->mock_notify($sn);
        $this->_json((int)$rt[0], $rt[1], $rt[2]);
    }
}
