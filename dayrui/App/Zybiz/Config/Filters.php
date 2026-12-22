<?php

/**
 * CSRF 过滤白名单（安全加固 P1-1 配套）
 *
 * 仅放行 IS_DEV 专用 mock 端点（生产 IS_DEV=0 时该端点直接返回拒绝，
 * 白名单不会带来生产风险）。业务 POST 接口（create/submit/repay/cancel）
 * 一律走前台模板注入的 csrf token，不放行。
 */

return [

    'home' => [
        'zybiz/order/mock_notify',
    ],

];
