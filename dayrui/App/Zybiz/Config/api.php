<?php

/**
 * 小程序/官网 API 密钥配置（P0 开发默认值）
 *
 * 生产主配置入口：后台「业务 → 接口 → API 参数配置」（存应用配置缓存，
 * 改值即生效，无需改文件）。本文件仅作开发默认兜底；
 * WEBPATH.config/zy_api.php 可作线下应急覆盖（可选，一般不用）。
 * P1 需补充 mp.wx_appid/wx_secret 与 pay.*（JSAPI 下单凭据）。
 */

return [

    // 小程序端
    'mp' => [
        'app_token' => 'zy-mp-dev-2026',
        'wx_appid' => '',
        'wx_secret' => '',
    ],

    // 官网前端
    'web' => ['app_token' => 'zy-web-dev-2026'],

    // 管理端（P2 导出/画像）
    'admin' => ['app_token' => 'zy-admin-dev-2026'],

    // 微信支付（P1 JSAPI）
    'pay' => [
        'mchid' => '',
        'apiv3_key' => '',
        'serial_no' => '',
        'cert_path' => '',
    ],
];
