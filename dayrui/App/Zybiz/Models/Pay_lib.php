<?php namespace Phpcmf\Model\Zybiz;

/**
 * 支付封装 Pay_lib —— T2-08 下单/回调/对账统一入口
 *
 * 下单全流程（服务端计价，金额唯一真相在 Order::resolve_price / 官方 get_row）：
 *   Order::create() 建单（payable 拒绝 + 幂等）
 *   → Pay::post(mark=mid, type=支付方式)  官方插流水（status=0）
 *   → Order::set_pay_id() 回填 pay_id
 *   → 返回收银台地址 PAY_URL.'index.php?s=pay&id={pay_id}'
 *
 * 回调链路（真实与 mock 同路径）：
 *   官方收银台收到微信回调 → Pay::paysuccess($mark, $transaction_id)
 *   → 官方翻转流水 + 调 Pay_order::success() → Order::mark_paid()
 *   本地无商户号时走 mock_notify()（仅 IS_DEV），同样调 Pay::paysuccess。
 *
 * 对账（日终）：
 *   reconcile() 以 dr_my_pay_notify_log 金额合计与官方 member_paylog（status=1,
 *   mid 前缀 my-zybiz_pay_order-）金额合计核对，返回差异。
 */

class Pay_lib extends \Phpcmf\Model {

    /** 支付方式（本地联调与微信正式共用 V2 接口文件） */
    const PAY_TYPE = 'weixin';

    /**
     * 创建订单并发起支付
     * @param array $in [type, product_id, sku_id, num, contact_name, contact_phone, client_request_id, amount(运费单)]
     * @return array [code, msg, data=[order_sn, pay_url]]
     */
    public function create_and_pay($in) {

        $orderM = \Phpcmf\Service::M('order', 'zybiz');

        // 建单（含 payable 拒绝、幂等）
        list($code, $msg, $data) = $orderM->create($in);
        if (!$code) {
            return [0, $msg, []];
        }
        $order = $data['order'];
        $orderStatusM = '\Phpcmf\Model\Zybiz\Order';
        $status = (int)$order['status'];

        // N-1：非待支付单一律不再拉起收银台（防重复支付/已取消单复活）
        if ($status !== $orderStatusM::WAIT_PAY) {
            if (in_array($status, [$orderStatusM::PAYED, $orderStatusM::SHIPPED, $orderStatusM::COMPLETED], true)) {
                return [1, '订单已支付，无需再次支付', [
                    'order_sn' => $order['order_sn'],
                    'pay_url' => dr_url('zybiz/order/result', ['sn' => $order['order_sn']]), // 指向结果页
                    'idempotent' => 1,
                ]];
            }
            if ($status === $orderStatusM::REFUNDED) {
                return [1, '订单已退款', [
                    'order_sn' => $order['order_sn'],
                    'pay_url' => dr_url('zybiz/order/result', ['sn' => $order['order_sn']]),
                    'idempotent' => 1,
                ]];
            }
            // CANCELED：取消单不允许支付（若已收款会由 mark_paid 落 refund_pending 走人工退款）
            return [0, '订单已取消，请重新下单', ['order_sn' => $order['order_sn']]];
        }

        // 待支付单已有 pay_id：重新拉起收银台
        if ((int)$order['pay_id'] > 0) {
            return [1, '订单已存在，重新拉起收银台', [
                'order_sn' => $order['order_sn'],
                'pay_url' => PAY_URL.'index.php?s=pay&id='.(int)$order['pay_id'],
                'cancel_token' => (string)$order['cancel_token'],
            ]];
        }

        // 官方下单（status=0 流水）
        $rt = \Phpcmf\Service::M('Pay', 'pay')->post([
            'mark' => \Phpcmf\Service::M('pay_order', 'zybiz')->mid($order['id']),
            'uid' => (int)($in['uid'] ?? 0),
            'username' => (string)($in['username'] ?? ''),
            'type' => self::PAY_TYPE,
            'url' => dr_url('zybiz/order/result', ['sn' => $order['order_sn']]),
            'money' => (float)$order['amount'],
            'title' => $order['title'],
        ]);
        if (!$rt['code']) {
            return [0, $rt['msg'] ?: '支付下单失败', []];
        }

        // 回填 pay_id
        $orderM->set_pay_id($order['id'], (int)$rt['code']);

        return [1, '下单成功', [
            'order_sn' => $order['order_sn'],
            'pay_id' => (int)$rt['code'],
            'pay_url' => PAY_URL.'index.php?s=pay&id='.(int)$rt['code'],
            'cancel_token' => (string)$order['cancel_token'],
        ]];
    }

    /**
     * 小程序 JSAPI 支付参数（wx.requestPayment 入参）—— P1
     *
     * 完全复用官方 api/pay/weixin/ SDK 与凭据（官方后台「支付接口→微信支付」
     * 的 mchid/key/xcx_appid）；out_trade_no 用官方 paylog 流水号 pay_sn，
     * 回调沿用官方 notify_url.php → Pay::paysuccess() → Order::mark_paid()
     * 现有链路，与官网收银台同一条对账线。
     *
     * @param array  $order  dr_zy_order 行（须已有 pay_id）
     * @param string $openid 小程序 openid（须与 xcx_appid 同 AppId 下）
     * @return array [code, msg, data=[payParams, orderSn]]
     */
    public function jsapi_params($order, $openid) {

        $openid = trim((string)$openid);
        if ($openid === '') {
            return [0, '缺少小程序 openid，请先调用 user/login', []];
        }
        $payId = (int)($order['pay_id'] ?? 0);
        if ($payId <= 0) {
            return [0, '订单尚未生成支付流水', []];
        }

        // 凭据：官方支付接口 weixin 配置
        $cfg = \Phpcmf\Service::C()->member_cache['payapi']['weixin'] ?? [];
        $cfg = is_array($cfg) ? $cfg : [];
        $mchid = trim((string)($cfg['mchid'] ?? ''));
        $mchKey = trim((string)($cfg['key'] ?? ''));
        $appid = trim((string)($cfg['xcx_appid'] ?? ''));
        $secret = trim((string)($cfg['xcx_appsecret'] ?? ''));
        if ($mchid === '' || $mchKey === '' || $appid === '') {
            return [0, '支付凭据未配置：请在官方后台「订单支付→支付接口→微信支付」填写 MCHID/KEY 与小程序 AppId', []];
        }

        // 官方 paylog → pay_sn（与官方收银台 out_trade_no 同口径，回调按此解析）
        $paylog = $this->db->table('member_paylog')->where('id', $payId)->get()->getRowArray();
        if (!$paylog) {
            return [0, '官方支付流水不存在（pay_id='.$payId.'）', []];
        }
        $paySn = \Phpcmf\Service::M('Pay', 'pay')->get_pay_sn(['id' => $payId]);

        // SDK 初始化（全局常量，与官方 pay.php 同名同义；防重复定义）
        if (!defined('WXPAY_ZY_LOADED')) {
            define('APPID', $appid);
            define('APPSECRET', $secret);
            define('MCHID', $mchid);
            define('KEY', $mchKey);
            define('NOTIFY_URL', ROOT_URL.'api/pay/weixin/notify_url.php');
            define('REPORT_LEVENL', 0);
            $dir = ROOTPATH.'api/pay/weixin/';
            require_once $dir.'WxPay.Data.php';
            require_once $dir.'WxPay.Api.php';
            require_once $dir.'WxPay.JsApiPay.php';
            define('WXPAY_ZY_LOADED', 1);
        } elseif (APPID !== $appid) {
            return [0, '支付凭据已变更，请刷新后重试', []];
        }

        try {
            $input = new \WxPayUnifiedOrder();
            $input->SetBody(dr_strcut($order['title'], 30));
            $input->SetOut_trade_no($paySn);
            $input->SetTotal_fee((int)round(((float)$order['amount']) * 100));
            $input->SetTime_start(date('YmdHis', SYS_TIME));
            $input->SetTime_expire(date('YmdHis', SYS_TIME + 7200));
            $input->SetNotify_url(NOTIFY_URL);
            $input->SetTrade_type('JSAPI');
            if (!empty($order['product_id'])) {
                $input->SetProduct_id((string)$order['product_id']);
            }
            $input->SetOpenid($openid);
            $wxOrder = \WxPayApi::unifiedOrder($input);

            // 微信侧失败判定（与官方 pay.php 同口径）
            if (isset($wxOrder['return_code']) && $wxOrder['return_code'] !== 'SUCCESS') {
                return [0, '微信服务端: '.($wxOrder['return_msg'] ?? '通信失败'), []];
            }
            if (isset($wxOrder['result_code']) && $wxOrder['result_code'] !== 'SUCCESS') {
                return [0, '微信下单失败: '.($wxOrder['err_code_des'] ?? ($wxOrder['err_code'] ?? '')), []];
            }
            if (isset($wxOrder['code']) && (int)$wxOrder['code'] === 0) {
                return [0, '微信下单失败: '.($wxOrder['msg'] ?? ''), []];
            }

            $tools = new \JsApiPay();
            $param = $tools->GetJsApiParameters($wxOrder);
            $arr = is_string($param) ? json_decode($param, true) : null;
            if (!is_array($arr) || empty($arr['paySign'])) {
                return [0, '生成小程序支付参数失败', []];
            }
        } catch (\Throwable $e) {
            log_message('error', 'Zybiz jsapi_params: '.$e->getMessage());
            return [0, '支付下单异常，请稍后重试', []];
        }

        return [1, 'ok', [
            'payParams' => $arr, // wx.requestPayment(...) 原样入参
            'orderSn' => (string)$order['order_sn'],
        ]];
    }

    /**
     * mock 回调（仅 IS_DEV）—— 与真实微信回调走同一函数 Pay::paysuccess()
     * @param string $orderSn 我方订单号
     * @return array [code, msg, data]
     */
    public function mock_notify($orderSn) {

        if (!IS_DEV) {
            return [0, 'mock 仅限开发环境', []];
        }

        $order = \Phpcmf\Service::M('order', 'zybiz')->find_by_sn($orderSn);
        if (!$order) {
            return [0, '订单不存在', []];
        }
        if ((int)$order['status'] !== \Phpcmf\Model\Zybiz\Order::WAIT_PAY) {
            return [0, '订单非待支付状态', []];
        }

        // 官方 paylog
        $paylog = $this->db->table('member_paylog')->where('id', (int)$order['pay_id'])->get()->getRowArray();
        if (!$paylog) {
            return [0, '官方流水不存在（pay_id='.(int)$order['pay_id'].'）', []];
        }

        // 与真实回调同路径：官方收银台将微信 out_trade_no（get_pay_sn 生成的流水号）
        // 传给 paysuccess，内部 get_pay_id 按定长前缀解析出 paylog id
        $paySn = \Phpcmf\Service::M('Pay', 'pay')->get_pay_sn(['id' => $paylog['id']]);
        $transId = 'MOCK'.date('YmdHis').str_pad((string)random_int(0, 999), 3, '0', STR_PAD_LEFT);
        $rt = \Phpcmf\Service::M('Pay', 'pay')->paysuccess($paySn, $transId);

        $after = \Phpcmf\Service::M('order', 'zybiz')->find_by_sn($orderSn);
        return [(int)$rt['code'], (string)$rt['msg'], [
            'order_sn' => $orderSn,
            'transaction_id' => $transId,
            'order_status' => (int)$after['status'],
        ]];
    }

    /**
     * 再次拉起支付（F-7 会员订单中心 / 待支付单续付）
     * 权限：登录会员 uid 匹配，或游客凭 cancel_token（与取消订单同凭据）
     * 状态：仅待支付单真正拉起收银台，其余状态一律指向结果页（N-1 同口径）
     * @return array [code, msg, data=[pay_url, order_sn]]
     */
    public function repay($orderSn, $uid = 0, $token = '', $username = '') {

        $orderM = \Phpcmf\Service::M('order', 'zybiz');
        $order = $orderM->find_by_sn(dr_safe_replace((string)$orderSn));
        if (!$order) {
            return [0, '订单不存在', []];
        }

        // 归属校验：uid 匹配（会员单）或 cancel_token 匹配（游客单）
        $uid = (int)$uid;
        $owned = ((int)$order['uid'] > 0 && (int)$order['uid'] === $uid)
            || ($token !== '' && (string)$order['cancel_token'] !== '' && hash_equals((string)$order['cancel_token'], (string)$token));
        if (!$owned) {
            return [0, '无权操作该订单', []];
        }

        return $this->_launch_pay($order, $username);
    }

    /**
     * 查询页拉起支付（订单查询单框路径，能力 URL）
     * 安全口径：订单号含随机段不可枚举；拉起收银台只允许「付正确的钱给这笔单」，
     * 不泄露任何超出结果页（按单号公开）的信息；取消/退款仍需 token，不受影响
     */
    public function payq($orderSn) {

        $order = \Phpcmf\Service::M('order', 'zybiz')->find_by_sn(dr_safe_replace((string)$orderSn));
        if (!$order) {
            return [0, '订单不存在', []];
        }
        return $this->_launch_pay($order);
    }

    /**
     * 拉起支付公共尾部：仅待支付单拉收银台，其余状态指向结果页（N-1 同口径）
     */
    protected function _launch_pay($order, $username = '') {

        $orderM = \Phpcmf\Service::M('order', 'zybiz');
        $resultUrl = dr_url('zybiz/order/result', ['sn' => $order['order_sn']]);
        $statusCls = '\Phpcmf\Model\Zybiz\Order';

        // 非待支付：不重复拉起，指向结果页（与 create_and_pay 的 N-1 分流同口径）
        if ((int)$order['status'] !== $statusCls::WAIT_PAY) {
            return [1, '订单非待支付状态', ['order_sn' => $order['order_sn'], 'pay_url' => $resultUrl, 'no_pay' => 1]];
        }

        // 已有官方流水：复用收银台地址
        if ((int)$order['pay_id'] > 0) {
            return [1, '重新拉起收银台', [
                'order_sn' => $order['order_sn'],
                'pay_url' => PAY_URL.'index.php?s=pay&id='.(int)$order['pay_id'],
            ]];
        }

        // 无流水（Pay::post 曾失败）：重新发起官方支付
        $rt = \Phpcmf\Service::M('Pay', 'pay')->post([
            'mark' => \Phpcmf\Service::M('pay_order', 'zybiz')->mid($order['id']),
            'uid' => (int)$order['uid'],
            'username' => (string)$username,
            'type' => self::PAY_TYPE,
            'url' => $resultUrl,
            'money' => (float)$order['amount'],
            'title' => $order['title'],
        ]);
        if (!$rt['code']) {
            return [0, $rt['msg'] ?: '支付下单失败', []];
        }
        $orderM->set_pay_id($order['id'], (int)$rt['code']);
        return [1, '已重新发起支付', [
            'order_sn' => $order['order_sn'],
            'pay_url' => PAY_URL.'index.php?s=pay&id='.(int)$rt['code'],
        ]];
    }

    /**
     * 日终对账（文档：日终订单金额合计与微信账单一致；测试期用官方流水核对）
     * 口径：订单（zy_order 有效收款）+ 寄样邮费（zy_lead 已付）vs 官方流水（订单+邮费前缀）
     * @return array [order_total, fee_total, notify_total, paylog_total, diff]
     */
    public function reconcile($day = null) {

        $day = $day ?: date('Y-m-d', SYS_TIME - 3600 * 24); // 默认昨日
        $start = strtotime($day.' 00:00:00');
        $end = strtotime($day.' 23:59:59');

        $orderM = \Phpcmf\Service::M('order', 'zybiz');
        $db = $this->db;

        // 已支付订单合计（paytime 口径）
        $orderTotal = (float)($db->table('zy_order')
            ->select('SUM(amount) AS t', false)
            ->where('status >=', 1)->where('status <=', 3)
            ->where('paytime >=', $start)->where('paytime <=', $end)
            ->get()->getRowArray()['t'] ?? 0);

        // 已付寄样邮费合计（paid_time 口径）
        $feeTotal = (float)($db->table('zy_lead')
            ->select('SUM(fee_amount) AS t', false)
            ->where('pay_status', 2)
            ->where('paid_time >=', $start)->where('paid_time <=', $end)
            ->get()->getRowArray()['t'] ?? 0);

        // 我方回调幂等日志合计（对账源，仅订单回调）
        $notifyTotal = (float)($db->table('my_pay_notify_log')
            ->select('SUM(amount) AS t', false)
            ->where('inputtime >=', $start)->where('inputtime <=', $end)
            ->get()->getRowArray()['t'] ?? 0);

        // 官方流水合计（status=1 且 mid 前缀为我方订单+邮费）
        $paylogTotal = (float)($db->table('member_paylog')
            ->select('SUM(ABS(value)) AS t', false)
            ->where('status', 1)
            ->groupStart()
                ->like('mid', 'my-zybiz_pay_order-', 'after')
                ->orLike('mid', 'my-zybiz_lead_fee-', 'after')
            ->groupEnd()
            ->where('paytime >=', $start)->where('paytime <=', $end)
            ->get()->getRowArray()['t'] ?? 0);

        return [
            'day' => $day,
            'order_total' => round($orderTotal, 2),
            'fee_total' => round($feeTotal, 2),
            'notify_total' => round($notifyTotal, 2),
            'paylog_total' => round($paylogTotal, 2),
            'diff' => round($orderTotal + $feeTotal - $paylogTotal, 2),
        ];
    }
}
