<?php

declare(strict_types=1);

use App\Modules\Catalog\Presentation\Http\Controllers\ProductCatalogController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'can:view-inventory'])
    ->prefix('products')
    ->name('products.')
    ->group(function (): void {
        Route::get('/', [ProductCatalogController::class, 'index'])->name('index');
        Route::get('/{product}', [ProductCatalogController::class, 'show'])->whereNumber('product')->name('show');
    });
