<?php

/**
 * 小程序/官网 API 密钥配置（P0 开发默认值）
 *
 * 读取优先级：WEBPATH.config/api.php（生产环境线下配置，不入库）→ 本文件（开发默认，可入库）。
 * 生产部署时在站点根目录 config/api.php 放正式密钥覆盖本文件；密钥泄露即轮换。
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
