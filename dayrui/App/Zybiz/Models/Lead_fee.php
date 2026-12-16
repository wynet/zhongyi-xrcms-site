<?php namespace Phpcmf\Model\Zybiz;

/**
 * 官方支付桥接模型 —— 寄样邮费（T2-07 补充，协议同 Pay_order / T2-08）
 *
 * 调用标记（mid）：my-zybiz_lead_fee-{咨询ID}
 *   官方 my_pay_obj 解析规则：my-zybiz_lead_fee → app=zybiz, class=lead_fee
 *   → 强制加载 Models/Lead_fee.php（文件名必须与 class 对应，勿改回 Pay_lead_fee）
 *   Pay::paysuccess → 官方翻转流水 → 调本模型 success()
 *   → Lead::mark_fee_paid()（pay_status 1→2 条件翻转，幂等）
 *
 * 本文件零依赖官方插件改动；官方插件升级不受影响。
 */

class Lead_fee extends \Phpcmf\Model {

    /** 支付 mid（官方协议要求） */
    public function mid($leadId) {
        return 'my-zybiz_lead_fee-'.(int)$leadId;
    }

    /** 字段定义（官方协议） */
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

    /** 流水类型标签（官方流水列表显示） */
    public function paytype() {
        return '<span class="label label-success"> '.dr_lang('中亿寄样邮费').' </span>';
    }

    /** 下单前校验（官方协议） */
    public function pay_before($id, $num, $sku, $siteid) {
        if (!dr_is_app('pay')) {
            return dr_lang('未安装「支付系统」插件');
        }
        $lead = \Phpcmf\Service::M('lead', 'zybiz')->find_by_id($id);
        if (!$lead) {
            return dr_lang('寄样记录不存在');
        }
        if ((int)$lead['pay_status'] !== \Phpcmf\Model\Zybiz\Lead::PAY_WAIT) {
            return dr_lang('邮费状态不可支付（当前：'.(\Phpcmf\Model\Zybiz\Lead::$payStatusName[$lead['pay_status']] ?? '未知').'）');
        }
        if ((float)$lead['fee_amount'] <= 0) {
            return dr_lang('邮费金额异常');
        }
        return '';
    }

    /** 金额来源（官方协议） */
    public function get_price($id, $num, $sku, $siteid) {
        $lead = \Phpcmf\Service::M('lead', 'zybiz')->find_by_id($id);
        return $lead ? (float)$lead['fee_amount'] : 0;
    }

    /** 下单主题信息（官方协议） */
    public function get_row($id, $num, $sku, $siteid) {
        $lead = \Phpcmf\Service::M('lead', 'zybiz')->find_by_id($id);
        if (!$lead) {
            return [];
        }
        return [
            'price' => (float)$lead['fee_amount'],
            'title' => '寄样邮费 - '.$lead['name'].' '.$lead['phone'],
            'sell_uid' => 0,
            'sell_username' => '',
        ];
    }

    /** 支付成功业务回调（官方协议）—— 邮费状态翻转唯一触发点 */
    public function success($id, $paylog, $num, $sku) {
        $rt = \Phpcmf\Service::M('lead', 'zybiz')->mark_fee_paid($id, $paylog);
        if (!$rt[0]) {
            log_message('error', 'Zybiz邮费回调处理失败 lead_id='.(int)$id.' msg='.(string)$rt[1]);
        }
        return $rt;
    }

    /** 支付后跳转地址（官方协议） */
    public function call_url($id, $paylog) {
        return dr_url('zybiz/lead/index', ['type' => 'sample', 'paid' => 1, 'id' => (int)$id]);
    }
}
