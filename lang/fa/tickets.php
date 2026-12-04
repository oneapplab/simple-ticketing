<?php

return [
    'model' => 'تیکت',
    'plural_model' => 'تیکت‌ها',
    'upload_image' => 'بارگذاری تصویر',
    'upload_file' => 'بارگذاری فایل',
    'image_help' => 'تصویر JPG، PNG یا WebP تا :size مگابایت.',
    'file_help' => 'فایل PDF، متنی، Word یا Excel تا :size مگابایت.',
    'fields' => [
        'title' => 'عنوان',
        'status' => 'وضعیت',
        'category' => 'دسته‌بندی',
        'priority' => 'اولویت',
        'name' => 'نام',
        'email' => 'ایمیل',
        'phone' => 'شماره تلفن',
        'type' => 'نوع پیام',
        'body' => 'پیام',
        'tenant' => 'فضای کاری',
        'updated_at' => 'آخرین فعالیت',
        'created_at' => 'زمان ارسال',
    ],
    'sections' => [
        'contact' => 'اطلاعات تماس',
        'details' => 'جزئیات تیکت',
        'requester' => 'اطلاعات تماس درخواست‌دهنده',
        'conversation' => 'گفت‌وگو',
    ],
    'actions' => [
        'new' => 'تیکت جدید',
        'submit' => 'ارسال تیکت',
        'reply' => 'پاسخ',
        'send_reply' => 'ارسال پاسخ',
        'change_status' => 'تغییر وضعیت',
    ],
    'notifications' => [
        'submitted' => 'تیکت ارسال شد',
        'replied' => 'پاسخ ارسال شد',
        'not_open' => 'این تیکت دیگر باز نیست',
        'status_updated' => 'وضعیت به‌روزرسانی شد',
    ],
    'statuses' => [
        'open' => 'باز',
        'in_progress' => 'در حال بررسی',
        'resolved' => 'حل‌شده',
        'closed' => 'بسته',
    ],
    'message_types' => [
        'text' => 'متن',
        'image' => 'تصویر',
        'file' => 'فایل',
    ],
    'roles' => [
        'staff' => 'پشتیبانی',
        'customer' => 'مشتری',
    ],
    'catalog' => [
        'categories' => [
            'Bug report' => 'گزارش خطا',
            'Feature request' => 'درخواست قابلیت جدید',
            'Payment' => 'پرداخت',
        ],
        'priorities' => [
            'Low' => 'کم',
            'Normal' => 'عادی',
            'High' => 'زیاد',
        ],
    ],
    'no_tenant' => 'بدون فضای کاری',
    'errors' => [
        'author_cannot_access' => 'فرستنده به این تیکت دسترسی ندارد.',
        'reopen_before_reply' => 'برای افزودن پیام، ابتدا تیکت را دوباره باز کنید.',
    ],
];
