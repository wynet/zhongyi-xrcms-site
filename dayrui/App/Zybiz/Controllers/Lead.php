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

        \Phpcmf\Service::V()->assign([
            'form_type' => $type,
            'form_model' => dr_safe_replace((string)$input->get('model')),
            'form_source' => dr_safe_replace((string)$input->get('from')),
        ]);
        \Phpcmf\Service::V()->display('form.html');
    }
}
