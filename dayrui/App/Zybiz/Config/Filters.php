<?php

/**
 * CSRF 过滤白名单（框架原生机制，参照 App/Pay/Config/Filters.php）
 *
 * API 走 X-API-Token + Bearer 两级 token 鉴权，不依赖 Cookie/CSRF；
 * 白名单 URI 为 s=zybiz&c=api&m=dispatch。
 *
 * 注意：本文件仅当 App 目录存在 install.lock（应用已安装）时被框架加载，
 * 正式部署需确认 dayrui/App/Zybiz/install.lock 存在。
 */

return [

    'home' => [
        'zybiz/api/dispatch',
    ],

];
