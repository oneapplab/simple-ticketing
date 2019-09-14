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

    'priorities' => [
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

    'admin_email' => env('ST_ADMIN_EMAIL', ''),

    'required_user_info' => [
        'email'
    ],

    'respond_middlewares' => ['auth:admin'],

    'create_middlewares' => [],

    'force_check_fields' => false, //if true it will check category and priority to match config contents

    'store_in_database' => true,

    'respond_email_notify' => true,

    'list_paginate' => 15
];
