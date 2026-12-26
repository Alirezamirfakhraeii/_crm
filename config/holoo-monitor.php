<?php

declare(strict_types=1);

/**
 * تنظیمات مرکز ارتباط هلو (ASA-016).
 * اطلاعات ورود و آدرس همچنان از config/holoo.php گرفته می‌شوند؛
 * این فایل فقط سیاست دسترسی، تازگی وضعیت و مدت نگهداری گزارش را تعیین می‌کند.
 */
return [
    'log_enabled' => (bool) env('HOLOO_MONITOR_LOG_ENABLED', true),
    'auto_probe' => (bool) env('HOLOO_MONITOR_AUTO_PROBE', false),
    'stale_after_minutes' => 15,
    'retention_days' => 30,
    'allow_all_active' => (bool) env('HOLOO_MONITOR_ALLOW_ALL_ACTIVE', true),
    'allowed_usernames' => array_values(array_filter(array_map('trim', explode(',', (string) env('HOLOO_MONITOR_ALLOWED_USERNAMES', 'hemat,alireza'))))),
    // فقط عملیات خواندنی؛ نام‌های جایگزین برای تفاوت نسخه‌های وب‌سرویس.
    'read_endpoints' => ['Login', 'MainGroup', 'SideGroup', 'Product', 'Customer', 'Invoice/Invoice',
        'webhookController/isWebhookRunning', 'Webhook/isWebhookRunning', 'Webhook/subscribe', 'webhook/subscribe'],
];
