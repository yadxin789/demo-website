<?php

declare(strict_types=1);

return [
    'code' => 'ec',
    'name' => '多平台电商统一管理',
    'short' => 'EC',
    'company' => '连锁多店铺电商（演示）',
    'currency' => 'CNY',
    'money_decimals' => 2,
    'inventory' => [
        'safety_min_default' => 10,
        'safety_max_default' => 100,
        'warning_below_min' => true,
    ],
    'sequences' => [
        'order' => 'SO',
        'aftersale' => 'AS',
        'inventory_document' => 'IV',
        'settlement' => 'ST',
    ],
    'assets' => [
        'css' => 'assets/ec/ec.css',
        'js' => 'assets/ec/ec.js',
        'favicon' => 'assets/ec/favicon.svg',
    ],
    'demo' => [
        'local_sync_only' => true,
        'real_oauth_enabled' => false,
        'real_webhook_enabled' => false,
    ],
];
