<?php namespace Phpcmf\Controllers;

/**
 * 线索前台提交（T2-07 / FR-FORM-01/02）
 * 寄样表单 s=zybiz&c=lead&m=submit&type=sample
 * 报价表单 s=zybiz&c=lead&m=submit&type=quote
 * 页面渲染走 PC 模板 form.html（zhongyi 主题），本控制器只提供 AJAX 提交端点
 */

class Lead extends \Phpcmf\Common {

    /**
     * AJAX 提交（表单字段 ≤3 行：联系方式/需求产品/备注）
     */
    public function submit() {

        if (!IS_POST) {
            $this->_json(0, '请求方式不正确');
        }

        $input = \Phpcmf\Service::L('input');
        $in = [
            'type' => (string)$input->post('type'),
            'name' => (string)$input->post('name'),
            'phone' => (string)$input->post('phone'),
            'product_model' => (string)$input->post('product_model'),
            'source_page' => (string)$input->post('source_page'),
            'note' => (string)$input->post('note'),
            'ship_address' => (string)$input->post('ship_address'),
        ];
        $in['uid'] = (int)($this->uid ?? 0);
        $rt = \Phpcmf\Service::M('lead', 'zybiz')->submit($in);

        // 通知失败不影响提交成功（FR-FORM-03），code 仍为 1
        $this->_json((int)$rt[0], $rt[1], $rt[2]);
    }

    /**
     * 表单页渲染（PC zhongyi 主题 form.html）
     * /index.php?s=zybiz&c=lead&m=index&type=sample|quote&model=产品型号&from=来源页
     */
    public function index() {

        $input = \Phpcmf\Service::L('input');
        $type = $input->get('type') === 'sample' ? 'sample' : 'quote';
        $leadM = \Phpcmf\Service::M('lead', 'zybiz');

        // V-13：邮费支付成功提示按真实记录状态判断（不再仅凭 URL 参数 paid=1 展示）
        $paidId = (int)$input->get('id');
        $paidLead = ($type === 'sample' && $paidId > 0) ? $leadM->find_by_id($paidId) : null;
        $formPaid = $paidLead && (int)$paidLead['pay_status'] === \Phpcmf\Model\Zybiz\Lead::PAY_PAID;

        // SEO meta：Zybiz 不在内容模块 SEO 插件覆盖范围，控制器直接补齐三要素
        $is_sample = ($type === 'sample');
        $model = trim(dr_safe_replace((string)$input->get('model')));

        \Phpcmf\Service::V()->assign([
            'form_type' => $type,
            'form_model' => dr_safe_replace((string)$input->get('model')),
            'form_source' => dr_safe_replace((string)$input->get('from')),
            'form_fee' => $leadM->sample_fee(),
            'form_paid' => (bool)$formPaid,
            'meta_title' => htmlspecialchars(($is_sample ? '申请寄样' : '申请报价').($model !== '' ? '_'.dr_strcut($model, 30) : '').'_'.SITE_NAME, ENT_QUOTES, 'UTF-8'),
            'meta_keywords' => $is_sample
                ? '申请寄样,免费寄样,电镀添加剂寄样,样品申请,电镀添加剂,中亿泰昌'
                : '申请报价,电镀添加剂报价,表面处理化学品报价,电镀添加剂价格,中亿泰昌',
            'meta_description' => $is_sample
                ? '在线申请中亿泰昌电镀添加剂免费寄样，支持多选产品型号、预估邮费，提交后业务员1个工作日内联系安排寄样验证。'
                : '在线提交电镀添加剂/表面处理化学品报价申请，支持多选产品型号，业务员1个工作日内联系提供正式报价与选型建议。',
        ]);
        \Phpcmf\Service::V()->display('form.html');
    }

    /**
     * 邮费 mock 回调（仅 IS_DEV）—— 与真实微信回调走同一函数 Pay::paysuccess
     * 用法：/index.php?s=zybiz&c=lead&m=mock_fee&id={咨询ID}
     */
    public function mock_fee() {

        if (!IS_DEV) {
            $this->_json(0, 'mock 仅限开发环境');
        }

        $id = (int)\Phpcmf\Service::L('input')->get('id');
        $M = \Phpcmf\Service::M('lead', 'zybiz');
        $lead = $M->find_by_id($id);
        if (!$lead) {
            $this->_json(0, '咨询记录不存在');
        }
        if ((int)$lead['pay_status'] !== \Phpcmf\Model\Zybiz\Lead::PAY_WAIT) {
            $this->_json(0, '非待付邮费状态（当前：'.\Phpcmf\Model\Zybiz\Lead::$payStatusName[$lead['pay_status']].'）');
        }

        $paySn = \Phpcmf\Service::M('Pay', 'pay')->get_pay_sn(['id' => (int)$lead['pay_id']]);
        $transId = 'MOCK'.date('YmdHis').str_pad((string)random_int(0, 999), 3, '0', STR_PAD_LEFT);
        $rt = \Phpcmf\Service::M('Pay', 'pay')->paysuccess($paySn, $transId);

        $after = $M->find_by_id($id);
        $this->_json((int)$rt['code'], (string)$rt['msg'], [
            'pay_status' => (int)$after['pay_status'],
            'transaction_id' => $after['transaction_id'],
            'paid_time' => (int)$after['paid_time'],
        ]);
    }
}
