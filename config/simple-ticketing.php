<?php

return [
    'use_routes' => false,
    'route_base_path' => 'tickets',
    'middleware' => ['web', 'throttle:60,1'],
    'auth_middleware' => ['auth'],
    'allow_guest_submissions' => false,
    'guest_submission_guards' => [],

    'store_in_database' => true,
    'admin_email' => env('ST_ADMIN_EMAIL'),
    'notify_requester_on_reply' => true,

    'categories' => [
        ['label' => 'Bug report', 'value' => 'bug'],
        ['label' => 'Feature request', 'value' => 'feature'],
        ['label' => 'Payment', 'value' => 'payment'],
    ],

    'priorities' => [
        ['label' => 'Low', 'value' => 1],
        ['label' => 'Normal', 'value' => 2],
        ['label' => 'High', 'value' => 3],
    ],

    'attachments_disk' => 'local',

    'filament' => [
        'default_priority' => 2,
        'contact_attributes' => ['name' => 'name', 'email' => 'email', 'phone' => 'phone'],
        'category_help' => [],
    ],

    'required_contact_fields' => [],
    'phone_rules' => [],
];
