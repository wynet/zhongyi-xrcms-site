<?php

/**
 * 自定义钩子
 *
 */

/*
\Phpcmf\Hooks::on('cms_init', function() {
    // cms 初始化后的运行
});*/

/**
 * product 模块内容保存后：将 sku_specs（Ftable JSON）同步到 SKU 子表
 *
 * 触发点：dayrui/App/Cms/Models/Content.php:416（新增/编辑保存完成后）
 * 参数：$data（$data[1]['id']=产品ID、$data[1]['sku_specs']=规格JSON）、$old
 * 同步逻辑：Product_sku::sync_from_ftable()（先清后插，事务，规格名查重）
 * 日志：cache/zy_sku_sync.log（每行一条，便于核验与排查）
 */
\Phpcmf\Hooks::on('module_content_after', function($data, $old) {
    // 仅 product 模块（钩子对 news 等模块内容保存同样触发，需过滤）
    $dir = '';
    $ci = \Phpcmf\Service::C();
    if ($ci && isset($ci->module['dirname'])) {
        $dir = $ci->module['dirname'];
    }
    if ($dir !== 'product') {
        return;
    }
    $id = (int) ($data[1]['id'] ?? 0);
    if ($id <= 0) {
        return;
    }
    $rt = \Phpcmf\Service::M('product_sku', 'product')->sync_from_ftable($id, $data[1]['sku_specs'] ?? '');
    $log = date('Y-m-d H:i:s')
        . ' product_id=' . $id
        . ' code=' . $rt['code']
        . ' msg=' . $rt['msg']
        . ' detail=' . json_encode($rt['data'] ?? [], JSON_UNESCAPED_UNICODE)
        . PHP_EOL;
    file_put_contents(ROOTPATH . 'cache/zy_sku_sync.log', $log, FILE_APPEND);
});

/**
 * product 模块内容进回收站时：清空该产品的 SKU 子表
 *
 * 触发点：dayrui/App/Cms/Models/Content.php:1142（delete_to_recycle 完成后）
 * 参数：$row（$row['id']=产品ID）
 * 清空逻辑：Product_sku::delete_by_product()
 * 从回收站还原时走保存流程（Recycle_Edit → _Post），会再触发 module_content_after 重建子表
 */
\Phpcmf\Hooks::on('module_content_recycle', function($row) {
    // 仅 product 模块
    $dir = '';
    $ci = \Phpcmf\Service::C();
    if ($ci && isset($ci->module['dirname'])) {
        $dir = $ci->module['dirname'];
    }
    if ($dir !== 'product') {
        return;
    }
    $id = (int) ($row['id'] ?? 0);
    if ($id <= 0) {
        return;
    }
    $m = \Phpcmf\Service::M('product_sku', 'product');
    $m->delete_by_product($id);
    $log = date('Y-m-d H:i:s')
        . ' product_id=' . $id
        . ' action=recycle'
        . ' msg=sku_subtable_cleared'
        . PHP_EOL;
    file_put_contents(ROOTPATH . 'cache/zy_sku_sync.log', $log, FILE_APPEND);
});
