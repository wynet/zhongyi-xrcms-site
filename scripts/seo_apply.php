<?php

/**
 * SEO 配置写入脚本（幂等，可重复执行）
 *
 * 背景：
 *  - 迅睿官方 SEO 按「站点SEO → 模块SEO → 栏目SEO → 内容SEO」生成变量；
 *  - 产品详情页 meta keywords 为空：产品模块「内容页SEO关键字(show_keywords)」未配置；
 *  - 栏目 213/217/218/219/214 SEO 标题为空：标题只剩站点名。
 *
 * 本脚本写入：
 *  1. dr_module(dirname='product') → site[站点][show_keywords]
 *     = {title},{catname},电镀添加剂,表面处理化学品,中亿泰昌
 *  2. dr_1_share_category(id=213/217/218/219/214/215/220/221) → setting.seo.list_title
 *     213: [第{page}页{join}]{name}{join}电镀添加剂{join}表面处理化学品{join}{SITE_NAME}
 *     其余: [第{page}页{join}]{name}{join}{SITE_NAME}
 *    （第1页自动去掉 [第{page}页{join}] 前缀；翻页页保留，避免多页同标题）
 *
 * 用法（在站点根目录执行）：
 *   php scripts/seo_apply.php            # 预览模式：只对比不写入
 *   php scripts/seo_apply.php --write    # 实际写入
 *
 * 写入后必须在后台执行一次「更新缓存」（或 CLI 清理 cache/ 下模块/栏目缓存）。
 * 模板侧无需改动：header 输出的 $meta_title / $meta_keywords / $meta_description
 * 即来自上述配置，前端 $zy_seo_* 兜底在 meta 非空时不会生效。
 */

// 仅允许命令行执行
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

define('WRITE_MODE', in_array('--write', $argv, true));

// ---- 读取数据库配置（config/database.php 不入 git，线上凭据自动生效）----
$db = [];
include __DIR__.'/../config/database.php';
$conf = $db['default'] ?? null;
if (!$conf) {
    exit("读取 config/database.php 失败\n");
}

$mysqli = new mysqli($conf['hostname'], $conf['username'], $conf['password'], $conf['database']);
if ($mysqli->connect_error) {
    exit('数据库连接失败: '.$mysqli->connect_error."\n");
}
$mysqli->set_charset($conf['charset'] ?: 'utf8mb4');
$prefix = $conf['DBPrefix'] ?: 'dr_';

// ---- 目标配置 ----
$siteId = 1;

$moduleShowKeywords = [
    // {catname} 会按产品所在栏目输出（电镀添加剂/电镀前处理/电镀后处理），
    // 静态部分不再重复罗列栏目词，避免任意栏目下关键词出现重复
    'product' => '{title},{catname},表面处理化学品,中亿泰昌',
];

$categoryListTitle = [
    // 顶级栏目 {catpname} 为空，213 直接写完整关键词，第1页输出「产品中心_电镀添加剂_表面处理化学品_中亿泰昌」
    213 => '[第{page}页{join}]{name}{join}电镀添加剂{join}表面处理化学品{join}{SITE_NAME}',
    217 => '[第{page}页{join}]{name}{join}{SITE_NAME}',
    218 => '[第{page}页{join}]{name}{join}{SITE_NAME}',
    219 => '[第{page}页{join}]{name}{join}{SITE_NAME}',
    214 => '[第{page}页{join}]{name}{join}{SITE_NAME}',
    215 => '[第{page}页{join}]{name}{join}{SITE_NAME}',
    220 => '[第{page}页{join}]{name}{join}{SITE_NAME}',
    221 => '[第{page}页{join}]{name}{join}{SITE_NAME}',
];

echo WRITE_MODE ? "== 写入模式 ==\n" : "== 预览模式（加 --write 实际写入）==\n";

$changed = 0;

// ---- 1. 产品模块 show_keywords ----
$res = $mysqli->query("SELECT id, site FROM `{$prefix}module` WHERE dirname='product' LIMIT 1");
$row = $res ? $res->fetch_assoc() : null;
if (!$row) {
    echo "[跳过] 未找到 product 模块\n";
} else {
    $site = json_decode((string)$row['site'], true) ?: [];
    $cur = (string)($site[$siteId]['show_keywords'] ?? '');
    $target = $moduleShowKeywords['product'];
    if ($cur === $target) {
        echo "[一致] product.show_keywords 已是目标值，无需修改\n";
    } else {
        echo "[修改] product.show_keywords\n  旧: {$cur}\n  新: {$target}\n";
        if (WRITE_MODE) {
            $site[$siteId]['show_keywords'] = $target;
            $json = json_encode($site, JSON_UNESCAPED_UNICODE);
            $stmt = $mysqli->prepare("UPDATE `{$prefix}module` SET site=? WHERE id=?");
            $stmt->bind_param('si', $json, $row['id']);
            $stmt->execute();
            $stmt->close();
            $changed++;
            echo "  -> 已写入\n";
        }
    }
}

// ---- 2. 栏目 SEO 标题 ----
foreach ($categoryListTitle as $catid => $title) {
    $res = $mysqli->query("SELECT id, name, setting FROM `{$prefix}1_share_category` WHERE id=".(int)$catid." LIMIT 1");
    $row = $res ? $res->fetch_assoc() : null;
    if (!$row) {
        echo "[跳过] 栏目 {$catid} 不存在\n";
        continue;
    }
    $setting = json_decode((string)$row['setting'], true) ?: [];
    $cur = (string)($setting['seo']['list_title'] ?? '');
    if ($cur === $title) {
        echo "[一致] 栏目 {$catid}({$row['name']}) list_title 已是目标值\n";
        continue;
    }
    echo "[修改] 栏目 {$catid}({$row['name']}) list_title\n  旧: {$cur}\n  新: {$title}\n";
    if (WRITE_MODE) {
        if (!isset($setting['seo']) || !is_array($setting['seo'])) {
            $setting['seo'] = [];
        }
        $setting['seo']['list_title'] = $title;
        $json = json_encode($setting, JSON_UNESCAPED_UNICODE);
        $stmt = $mysqli->prepare("UPDATE `{$prefix}1_share_category` SET setting=? WHERE id=?");
        $stmt->bind_param('si', $json, $catid);
        $stmt->execute();
        $stmt->close();
        $changed++;
        echo "  -> 已写入\n";
    }
}

echo WRITE_MODE
    ? "完成：共写入 {$changed} 处。请到后台执行一次「更新缓存」后生效。\n"
    : "预览结束（未写入）。确认无误后执行：php scripts/seo_apply.php --write\n";
