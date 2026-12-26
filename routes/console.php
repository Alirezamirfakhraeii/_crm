<?php

/** برنامه زمان‌بندی؛ همگام‌سازی موجودی قبلی حفظ شده و مانیتورینگ اختیاری اضافه شده است. */

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Opt-in only. The command reads inventory from Holoo and commits to CRM.
Schedule::command('inventory:sync-holoo --apply')
    ->hourly()
    ->withoutOverlapping(60)
    ->runInBackground()
    ->when(fn (): bool => (bool) config('holoo.enabled') && (bool) config('inventory.auto_sync'));

// بررسی خودکار تنها بعد از فعال کردن تنظیم مربوطه انجام می‌شود.
Schedule::command('holoo:health-check')
    ->everyFiveMinutes()
    ->withoutOverlapping(15)
    ->runInBackground()
    ->when(fn (): bool => (bool) config('holoo.enabled') && (bool) config('holoo-monitor.auto_probe'));

// پاکسازی سبک گزارش‌های قدیمی؛ بدون دستکاری داده‌های موجودی.
Schedule::command('holoo:prune-telemetry')->dailyAt('02:30')->withoutOverlapping(30);

// ASA-017: واردات خودکار مشتریان فقط با فعال‌سازی صریح تنظیم مربوطه.
Schedule::command('customers:sync-holoo --apply')->hourly()->withoutOverlapping(30)->runInBackground()
    ->when(fn (): bool => (bool) config('holoo.enabled') && (bool) config('customers.auto_sync'));

// گالری عمومی فقط در صورت فعال‌سازی صریح، فهرست تصاویر را تازه می‌کند.
Schedule::command('gallery:sync')
    ->everyThirtyMinutes()
    ->withoutOverlapping(30)
    ->when(fn (): bool => (bool) config('product-gallery.auto_sync'));
