<?php namespace Phpcmf\Model\Zybiz;

/**
 * 官方支付桥接模型 —— 迅睿 pay 插件协议实现（T2-08，桥接官方而非自建收银）
 *
 * 官方协议（参照 dayrui/App/Pay/Models/Demo_pay.php）：
 * - 调用标记（mid）：my-zybiz_pay_order-{订单ID}
 *   Pay::my_pay_obj() 按第一个 _ 拆分：app=zybiz, class=pay_order
 *   → 自动加载本文件 → Service::M('pay_order', 'zybiz')
 * - 下单：Pay::post(['mark'=>$mid, ...]) 内部回调 get_row 取金额（服务端计价，防篡改）
 * - 成功：官方收银台收到微信/支付宝回调 → Pay::paysuccess($mark, $transaction_id)
 *   → 翻转官方流水 status=1 → 调本模型 success($orderId, $paylog, $num, $sku)
 *   → 我们在 success 里调 Order::mark_paid() 完成订单状态机翻转 + 幂等
 *
 * 本文件零依赖官方插件改动；官方插件升级不受影响。
 *
 * @see \Phpcmf\Model\Zybiz\Order
 */

class Pay_order extends \Phpcmf\Model {

    /**
     * 支付 mid（官方协议要求）
     */
    public function mid($orderId) {
        return 'my-zybiz_pay_order-'.(int)$orderId;
    }

    /**
     * 字段定义（官方协议）
     */
    public function get_myfield() {
        return [
            'fieldtype' => 'Pay',
            'fieldname' => 'price',
            'setting' => [
                'option' => [
                    'payfile' => 'pay.html',
                    'is_finecms' => 1,
                ],
            ],
        ];
    }

    /**
     * 流水类型标签（官方流水列表显示）
     */
    public function paytype() {
        return '<span class="label label-primary"> '.dr_lang('中亿订单').' </span>';
    }

    /**
     * 下单前校验（官方协议）—— 合规双兜底之一（订单创建层拒绝）
     */
    public function pay_before($id, $num, $sku, $siteid) {
        if (!dr_is_app('pay')) {
            return dr_lang('未安装「支付系统」插件');
        }
        $order = \Phpcmf\Service::M('order', 'zybiz')->find_by_id($id);
        if (!$order) {
            return dr_lang('订单不存在');
        }
        if ((int)$order['status'] !== \Phpcmf\Model\Zybiz\Order::WAIT_PAY) {
            return dr_lang('订单状态不可支付（当前：'.(\Phpcmf\Model\Zybiz\Order::$statusName[$order['status']] ?? '未知').'）');
        }
        // 直购单复查产品 payable
        if ($order['type'] === 'product' && $order['product_id']) {
            $p = $this->db->table(SITE_ID.'_product')->where('id', (int)$order['product_id'])->get()->getRowArray();
            if (!$p || (string)$p['payable'] !== '1') {
                return dr_lang('该产品不可在线支付');
            }
        }
        return '';
    }

    /**
     * 金额来源（官方协议；Pay::post 的 my 分支以本方法返回为准）
     */
    public function get_price($id, $num, $sku, $siteid) {
        $order = \Phpcmf\Service::M('order', 'zybiz')->find_by_id($id);
        return $order ? (float)$order['amount'] : 0;
    }

    /**
     * 下单主题信息（官方协议）
     */
    public function get_row($id, $num, $sku, $siteid) {
        $order = \Phpcmf\Service::M('order', 'zybiz')->find_by_id($id);
        if (!$order) {
            return [];
        }
        return [
            'price' => (float)$order['amount'],
            'title' => $order['title'].'（'.$order['order_sn'].'）',
            'sell_uid' => 0,
            'sell_username' => '',
        ];
    }

    /**
     * 支付成功业务回调（官方协议）—— 订单状态机唯一触发点
     * $paylog['result'] 在官方 paysuccess() 中已被写为微信 transaction_id
     */
    public function success($id, $paylog, $num, $sku) {
        $rt = \Phpcmf\Service::M('order', 'zybiz')->mark_paid($id, $paylog);
        if (!$rt[0]) {
            log_message('error', 'Zybiz支付回调处理失败 order_id='.(int)$id.' msg='.(string)$rt[1]);
        }
        return $rt;
    }

    /**
     * 支付后跳转地址（官方协议）
     */
    public function call_url($id, $paylog) {
        return dr_url('zybiz/order/result', ['sn' => \Phpcmf\Service::M('order', 'zybiz')->sn_by_id($id)]);
    }
}
