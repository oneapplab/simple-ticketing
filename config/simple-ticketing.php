<?php

return [
    'route-path' => 'tickets',

    'categories' => [
        [
            'label' => 'گزارش مشکل', //bug report
            'value' => 'bug'
        ],
        [
            'label' => 'درخواست ویژگی', //feature request
            'value' => 'feature'
        ],
    ],

    'priority' => [
        [
            'label' => 'کم', //low
            'value' => 1
        ],
        [
            'label' => 'متوسط', //normal
            'value' => 2
        ],
        [
            'label' => 'زیاد', //high
            'value' => 3
        ],
    ],

    'admin_ids' => env('ST_ADMIN_IDS', ''),

    'admin_emails' => env('ST_ADMIN_EMAILS', ''),

    'send_to_all' => false,

    'required_user_info' => [
        'email'
    ],

    'list_middlewares' => ['auth:admin'],

    'create_middlewares' => [],

    'save_in_database' => true
];
