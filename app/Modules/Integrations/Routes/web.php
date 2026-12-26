<?php

declare(strict_types=1);

use App\Modules\Integrations\Presentation\Http\Controllers\HolooMonitorController;
use Illuminate\Support\Facades\Route;

/**
 * مسیرهای مرکز ارتباط هلو
 *
 * محدودیت مشاهده گزارش و اجرای عملیات از یکدیگر مستقل هستند.
 * فقط کاربران فعال اجازه دسترسی دارند.
 */
Route::prefix('integrations/holoo')
    ->name('integrations.holoo.')
    ->middleware([
        'web',
        'auth',
        'can:view-holoo-monitor',
    ])
    ->group(function (): void {

        // مشاهده و تازه‌سازی گزارش مانیتورینگ
        Route::get('/', [
            HolooMonitorController::class,
            'index',
        ])
            ->middleware('throttle:120,1,holoo-monitor-read')
            ->name('index');

        // اجرای بررسی اتصال و همگام‌سازی موجودی
        Route::post('/operations/{operation}', [
            HolooMonitorController::class,
            'operation',
        ])
            ->whereIn('operation', ['probe', 'sync'])
            ->middleware([
                'can:manage-holoo-monitor',
                'throttle:10,1,holoo-monitor-write',
            ])
            ->name('operation');
    });
