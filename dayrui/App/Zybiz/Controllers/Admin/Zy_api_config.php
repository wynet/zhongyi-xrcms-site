<?php namespace Phpcmf\Controllers\Admin;

/**
 * API 参数配置（后台可视化，替代"上线改文件"）
 *
 * 存储位置：迅睿应用配置 cache/data/app-zybiz.cache（键 api），由框架
 * Service::M('app')->save_config() 管理——后台更新缓存/重启均不丢失，
 * 生产环境无需碰任何 PHP 文件。
 *
 * 覆盖关系（Api.php::_config 读取顺序）：
 *   1) 后台本页配置（优先，非空字段生效）
 *   2) WEBPATH.config/zy_api.php（线下文件，应急覆盖，可选）
 *   3) App 默认 Config/api.php（开发默认值兜底）
 *
 * 密钥泄露处置：本页改值即轮换，保存立即生效（无需更新全站缓存）。
 */

class Zy_api_config extends \Phpcmf\Common
{

    public function index() {

        if (IS_AJAX_POST) {

            $post = \Phpcmf\Service::L('input')->post('data', true);
            if (!is_array($post)) {
                $this->_json(0, '参数错误');
            }

            // 结构收口：只允许写入白名单键，防止乱结构污染缓存
            $cfg = [
                'mp' => [
                    'app_token' => trim((string)($post['mp']['app_token'] ?? '')),
                    'wx_appid' => trim((string)($post['mp']['wx_appid'] ?? '')),
                    'wx_secret' => trim((string)($post['mp']['wx_secret'] ?? '')),
                ],
                'web' => ['app_token' => trim((string)($post['web']['app_token'] ?? ''))],
                'admin' => ['app_token' => trim((string)($post['admin']['app_token'] ?? ''))],
                'pay' => [
                    'mchid' => trim((string)($post['pay']['mchid'] ?? '')),
                    'apiv3_key' => trim((string)($post['pay']['apiv3_key'] ?? '')),
                    'serial_no' => trim((string)($post['pay']['serial_no'] ?? '')),
                    'cert_path' => trim((string)($post['pay']['cert_path'] ?? '')),
                ],
                'user_token_days' => max(1, (int)($post['user_token_days'] ?? 7)),
            ];

            // app_token 必填校验（空 = 接口全部 40001，等于关闭 API）
            foreach (['mp', 'web', 'admin'] as $end) {
                if ($cfg[$end]['app_token'] === '') {
                    $this->_json(0, dr_lang($end.' 端 app_token 不能为空（留空等于关闭该端接口）'));
                }
            }
            if (strlen($cfg['mp']['app_token']) < 12) {
                $this->_json(0, dr_lang('app_token 建议不少于 12 位随机字符'));
            }

            // 合并进应用配置缓存（不动 'api' 之外的既有键）
            $all = \Phpcmf\Service::M('app')->get_config('zybiz');
            if (!is_array($all)) {
                $all = [];
            }
            $all['api'] = $cfg;
            \Phpcmf\Service::M('app')->save_config('zybiz', $all);

            $this->_json(1, dr_lang('保存成功，已立即生效'));
        }

        // 现值：后台配置 → 开发默认
        $all = \Phpcmf\Service::M('app')->get_config('zybiz');
        $saved = is_array($all['api'] ?? null) ? $all['api'] : [];
        $dev = require APPPATH.'Config/api.php';
        $data = array_replace_recursive(is_array($dev) ? $dev : [], $saved);

        \Phpcmf\Service::V()->assign([
            'data' => $data,
            'menu' => \Phpcmf\Service::M('auth')->_admin_menu_top([
                'name' => 'API 参数配置',
                'icon' => 'fa fa-key',
                'tips' => '小程序/官网/管理端接口密钥、微信凭据与 token 有效期，保存立即生效',
            ]),
            'menu_btn' => \Phpcmf\Service::M('auth')->_admin_menu([
                'API 参数配置' => ['zybiz/zy_api_config/index', 'fa fa-key'],
                'help' => [0],
            ]),
        ]);
        \Phpcmf\Service::V()->display('zy_api_config.html');
    }
}
