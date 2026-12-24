<?php

/**
 * 菜单配置（Zybiz 后台，T2-09）
 */

return [

    'admin' => [

        'app-zybiz' => [
            'name' => '业务',
            'icon' => 'fa fa-cubes',
            'left' => [
                'app-zybiz-order' => [
                    'name' => '订单',
                    'icon' => 'fa fa-file-text-o',
                    'link' => [
                        [
                            'name' => '订单列表',
                            'icon' => 'fa fa-file-text-o',
                            'uri' => 'zybiz/order/index',
                            'displayorder' => '-1',
                        ],
                        [
                            'name' => '对账日报',
                            'icon' => 'fa fa-line-chart',
                            'uri' => 'zybiz/order/report',
                            'displayorder' => '-2',
                        ],
                    ],
                ],
                'app-zybiz-lead' => [
                    'name' => '客户咨询',
                    'icon' => 'fa fa-handshake-o',
                    'link' => [
                        [
                            'name' => '咨询记录',
                            'icon' => 'fa fa-handshake-o',
                            'uri' => 'zybiz/admin_lead/index',
                            'displayorder' => '-1',
                        ],
                    ],
                ],
                'app-zybiz-api' => [
                    'name' => '接口',
                    'icon' => 'fa fa-plug',
                    'link' => [
                        [
                            'name' => 'API 参数配置',
                            'icon' => 'fa fa-key',
                            'uri' => 'zybiz/zy_api_config/index',
                            'displayorder' => '-1',
                        ],
                    ],
                ],
                'app-zybiz-member' => [
                    'name' => '客户档案',
                    'icon' => 'fa fa-users',
                    'link' => [
                        [
                            'name' => '客户列表',
                            'icon' => 'fa fa-users',
                            'uri' => 'zybiz/admin_member_ext/index',
                            'displayorder' => '-1',
                        ],
                    ],
                ],
            ],
        ],

    ],

];
