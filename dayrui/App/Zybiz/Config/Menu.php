<?php

/**
 * 菜单配置（Zybiz 后台，T2-09）
 */

return [

    'admin' => [

        'app-zybiz' => [
            'name' => '中亿业务',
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
                    'name' => '线索',
                    'icon' => 'fa fa-handshake-o',
                    'link' => [
                        [
                            'name' => '线索列表',
                            'icon' => 'fa fa-handshake-o',
                            'uri' => 'zybiz/admin_lead/index',
                            'displayorder' => '-1',
                        ],
                    ],
                ],
            ],
        ],

    ],

];
