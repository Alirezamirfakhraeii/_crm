<?php

declare(strict_types=1);

/** مسیرهای ماژول مشتری؛ مجوز کاربران فعال، CSRF و شمارنده جدا برای خواندن/نوشتن. */
use App\Modules\Customers\Presentation\Http\Controllers\CustomerController;
use Illuminate\Support\Facades\Route;

Route::prefix('customers')->name('customers.')->middleware(['web','auth','can:view-customers'])->group(function (): void {
    Route::get('/',[CustomerController::class,'index'])->middleware('throttle:120,1,customers-read')->name('index');
    Route::get('/{uuid}',[CustomerController::class,'show'])->whereUuid('uuid')->middleware('throttle:120,1,customers-read')->name('show');
    Route::middleware(['can:manage-customers','throttle:60,1,customers-write'])->group(function (): void {
        Route::post('/',[CustomerController::class,'store'])->name('store');
        Route::post('/sync',[CustomerController::class,'sync'])->middleware('throttle:10,1,customers-sync')->name('sync');
        Route::post('/classification/{kind}',[CustomerController::class,'classification'])->whereIn('kind',['types','sources','tags'])->name('classification');
        Route::patch('/{uuid}',[CustomerController::class,'update'])->whereUuid('uuid')->name('update');
        Route::post('/{uuid}/notes',[CustomerController::class,'note'])->whereUuid('uuid')->name('notes');
        Route::post('/{uuid}/contacts',[CustomerController::class,'contact'])->whereUuid('uuid')->name('contacts');
        Route::post('/{uuid}/addresses',[CustomerController::class,'address'])->whereUuid('uuid')->name('addresses');
        Route::post('/{uuid}/followups',[CustomerController::class,'followup'])->whereUuid('uuid')->name('followups');
        Route::patch('/{uuid}/followups/{followup}',[CustomerController::class,'complete'])->whereUuid('uuid')->whereNumber('followup')->name('followups.complete');
    });
});
