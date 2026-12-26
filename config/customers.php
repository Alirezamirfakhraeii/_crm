<?php

declare(strict_types=1);

/**
 * سیاست ماژول مشتریان؛ اطلاعات اتصال از Integrations تأمین می‌شود.
 * واحد مبالغ فقط برچسب نمایشی است و تا تأیید اپراتور تبدیل انجام نمی‌دهیم.
 */
return [
    'money_unit' => env('HOLOO_CUSTOMER_MONEY_UNIT', 'ریال'),
    'financial_all_active' => (bool) env('CUSTOMERS_FINANCIAL_ALL_ACTIVE', true),
    'financial_usernames' => array_values(array_filter(array_map('trim', explode(',', (string) env('CUSTOMERS_FINANCIAL_USERNAMES', 'hemat,alireza'))))),
    'auto_sync' => (bool) env('HOLOO_CUSTOMERS_AUTO_SYNC', false),
];
