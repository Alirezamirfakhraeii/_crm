<?php

declare(strict_types=1);

use App\Modules\Inventory\Presentation\Http\Controllers\InventoryPageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'can:view-inventory'])
    ->get('/inventory', InventoryPageController::class)
    ->name('inventory.index');
