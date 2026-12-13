<?php

declare(strict_types=1);

use App\Modules\ExcelTools\Presentation\Http\Controllers\ExcelUploadController;
use App\Modules\ExcelTools\Presentation\Http\Middleware\EnsureAdminAccess;
use Illuminate\Support\Facades\Route;

Route::middleware([
    'web',
    'auth',
    EnsureAdminAccess::class,
])
    ->prefix('tools/excel-prices')
    ->name('excel-tools.')
    ->group(function (): void {

        Route::get(
            '/',
            [ExcelUploadController::class, 'index']
        )->name('index');

        Route::post(
            '/process',
            [ExcelUploadController::class, 'process']
        )
            ->middleware('throttle:5,1')
            ->name('process');

    });
