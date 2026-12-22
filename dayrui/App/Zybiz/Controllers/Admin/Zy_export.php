<?php namespace Phpcmf\Controllers\Admin;

/**
 * F-11/F-12：后台 CSV 导出公共逻辑（订单/线索/画像共用 trait）
 *
 * 鉴权：Admin 路由自带管理员会话校验（迅睿 admin.php 入口，无独立匿名访问面）
 * 限频：每管理员 10 分钟 5 次，文件计数（与前台 _rate_limit 同风格，cache/zy_rate/）
 * 脱敏：手机号中间四位掩码——导出文件不落完整号码，完整号码只在线上详情页可见
 * 上限：单次最多 5000 行（当前数据量级远低于此，防内存滥用兜底）
 *
 * 用法：class Xxx extends \Phpcmf\Common { use Zy_export; ... }
 */

trait Zy_export {

    /** 导出限频（文件计数，key 按管理员隔离） */
    protected function _export_limit($key) {

        $dir = ROOTPATH.'cache/zy_rate/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $admin = (int)($this->member['id'] ?? 0);
        $f = $dir.md5('export|'.$key.'|'.$admin).'.json';
        $now = SYS_TIME;
        $data = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
        if (!is_array($data) || ($now - (int)($data['start'] ?? 0)) >= 600) {
            $data = ['start' => $now, 'n' => 0];
        }
        $data['n']++;
        @file_put_contents($f, json_encode($data), LOCK_EX);
        if ($data['n'] > 5) {
            exit('导出请求过于频繁，请 10 分钟后再试');
        }
    }

    /**
     * 手机号脱敏：保留前3后4（如 138****5678）
     * 不足 8 位或含非常规字符的，只给 *** 不完整展示
     */
    protected function _mask_phone($p) {

        $p = trim((string)$p);
        if ($p === '') {
            return '';
        }
        if (strlen($p) >= 8 && preg_match('/^[0-9+\-]+$/', $p)) {
            return substr($p, 0, 3) . '****' . substr($p, -4);
        }
        return '***';
    }

    /**
     * CSV 公式注入中和（安全加固 P0-2）：用户可控字段以 = + - @ 或制表符/回车开头时，
     * Excel/WPS 打开会按公式解析（DDE/HYPERLINK 钓鱼）。统一前置单引号强制按文本展示。
     * 仅对字符串生效，数字列（金额/数量）不受影响。
     */
    protected function _csv_neutralize($v) {

        if (is_string($v) && $v !== '' && preg_match('/^[=+\-@\t\r]/', $v)) {
            return "'".$v;
        }
        return $v;
    }

    /**
     * CSV 流式输出：UTF-8 BOM 头（Excel 直接打开不乱码），fputcsv 逐行写
     * @param string $filename ASCII 文件名（Content-Disposition 不放中文，兼容各浏览器）
     * @param array $headers 列名
     * @param array $rows 行数据（每行为一维数组）
     */
    protected function _csv_download($filename, $headers, $rows) {

        if (headers_sent()) {
            exit('headers already sent');
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="'.$filename.'"');
        header('Cache-Control: max-age=0');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_map([$this, '_csv_neutralize'], $headers));
        $cap = 5000;
        $n = 0;
        foreach ($rows as $r) {
            if ($n >= $cap) {
                fputcsv($out, ['-- 达到单次导出上限 5000 行，结果已截断 --']);
                break;
            }
            fputcsv($out, array_map([$this, '_csv_neutralize'], $r));
            $n++;
        }
        fclose($out);
        exit;
    }
}
