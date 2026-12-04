<?php

return [
    'model' => 'ticket',
    'plural_model' => 'tickets',
    'upload_image' => 'Upload image',
    'upload_file' => 'Upload file',
    'image_help' => 'JPG, PNG or WebP up to :size MB.',
    'file_help' => 'PDF, text, Word or Excel files up to :size MB.',
    'fields' => [
        'title' => 'Title',
        'status' => 'Status',
        'category' => 'Category',
        'priority' => 'Priority',
        'name' => 'Name',
        'email' => 'Email',
        'phone' => 'Phone',
        'type' => 'Message type',
        'body' => 'Message',
        'tenant' => 'Tenant',
        'updated_at' => 'Last activity',
        'created_at' => 'Sent',
    ],
    'sections' => [
        'contact' => 'Contact details',
        'details' => 'Ticket details',
        'requester' => 'Requester contact',
        'conversation' => 'Conversation',
    ],
    'actions' => [
        'new' => 'New ticket',
        'submit' => 'Submit ticket',
        'reply' => 'Reply',
        'send_reply' => 'Send reply',
        'change_status' => 'Change status',
    ],
    'notifications' => [
        'submitted' => 'Ticket submitted',
        'replied' => 'Reply sent',
        'not_open' => 'This ticket is no longer open',
        'status_updated' => 'Status updated',
    ],
    'statuses' => [
        'open' => 'Open',
        'in_progress' => 'In progress',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
    ],
    'message_types' => [
        'text' => 'Text',
        'image' => 'Image',
        'file' => 'File',
    ],
    'roles' => [
        'staff' => 'Support',
        'customer' => 'Customer',
    ],
    'catalog' => [
        'categories' => [
            'Bug report' => 'Bug report',
            'Feature request' => 'Feature request',
            'Payment' => 'Payment',
        ],
        'priorities' => [
            'Low' => 'Low',
            'Normal' => 'Normal',
            'High' => 'High',
        ],
    ],
    'no_tenant' => 'No tenant',
    'errors' => [
        'author_cannot_access' => 'This ticket is not available to the author.',
        'reopen_before_reply' => 'Reopen this ticket before adding a message.',
    ],
];
