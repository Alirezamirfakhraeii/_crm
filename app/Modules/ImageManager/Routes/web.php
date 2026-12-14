<?php

declare(strict_types=1);

use App\Modules\ImageManager\Presentation\Http\Controllers\ImagePreviewController;
use App\Modules\ImageManager\Presentation\Http\Controllers\ImagePublishController;
use App\Modules\ImageManager\Presentation\Http\Controllers\ImageRecoveryController;
use App\Modules\ImageManager\Presentation\Http\Controllers\ImageUploadBatchController;
use App\Modules\ImageManager\Presentation\Http\Controllers\ImageUploadItemController;
use App\Modules\ImageManager\Presentation\Http\Controllers\ProductImageController;
use App\Modules\ImageManager\Presentation\Http\Middleware\EnsureImageManagerAccess;
use App\Modules\ImageManager\Presentation\Http\Controllers\ImageManagerPageController;
use Illuminate\Support\Facades\Route;

Route::middleware([
    'web',
    'auth',
    EnsureImageManagerAccess::class,
])
    ->prefix('image-manager')
    ->name('image-manager.')
    ->group(function (): void {

        /*
        |--------------------------------------------------------------------------
        | Upload Batches
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/',
            ImageManagerPageController::class
        )->name('index');

        // Add inside the existing authenticated image-manager route group:
        Route::post('/items/{uuid}/retry', [ImageRecoveryController::class, 'retry'])->whereUuid('uuid')->middleware('throttle:30,1,image-retry')->name('items.retry');
        Route::post('/items/{uuid}/cancel', [ImageRecoveryController::class, 'cancel'])->whereUuid('uuid')->middleware('throttle:60,1,image-cancel')->name('items.cancel');


        Route::post(
            '/batches',
            [ImageUploadBatchController::class, 'store']
        )
            ->middleware('throttle:10,1,image-batch-create')
            ->name('batches.store');

        Route::get(
            '/batches/{uuid}',
            [ImageUploadBatchController::class, 'show']
        )
            ->whereUuid('uuid')
            ->middleware('throttle:120,1,image-batch-show')
            ->name('batches.show');

        Route::post(
            '/batches/{uuid}/items',
            [ImageUploadBatchController::class, 'upload']
        )
            ->whereUuid('uuid')
            ->middleware('throttle:60,1,image-upload')
            ->name('batches.items.store');

        Route::post(
            '/batches/{uuid}/publish',
            ImagePublishController::class
        )
            ->whereUuid('uuid')
            ->middleware('throttle:10,1,image-publish')
            ->name('batches.publish');

        /*
        |--------------------------------------------------------------------------
        | Upload Items
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/items/{uuid}/preview',
            ImagePreviewController::class
        )
            ->whereUuid('uuid')
            ->middleware('throttle:120,1,image-preview')
            ->name('items.preview');

        Route::patch(
            '/items/{uuid}/code',
            [ImageUploadItemController::class, 'assignCode']
        )
            ->whereUuid('uuid')
            ->middleware('throttle:120,1,image-assign-code')
            ->name('items.assign-code');

        /*
        |--------------------------------------------------------------------------
        | Image Library
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/library',
            [ProductImageController::class, 'index']
        )
            ->middleware('throttle:120,1,image-library')
            ->name('library.index');

        Route::get(
            '/library/{uuid}',
            [ProductImageController::class, 'show']
        )
            ->whereUuid('uuid')
            ->middleware('throttle:120,1,image-details')
            ->name('library.show');

        Route::patch(
            '/library/{uuid}/code',
            [ProductImageController::class, 'rename']
        )
            ->whereUuid('uuid')
            ->middleware('throttle:30,1,image-rename')
            ->name('library.rename');

        Route::post(
            '/library/{uuid}/replace',
            [ProductImageController::class, 'replace']
        )
            ->whereUuid('uuid')
            ->middleware('throttle:30,1,image-replace')
            ->name('library.replace');

        Route::delete(
            '/library/{uuid}',
            [ProductImageController::class, 'destroy']
        )
            ->whereUuid('uuid')
            ->middleware('throttle:30,1,image-delete')
            ->name('library.destroy');

        Route::post(
            '/library/{uuid}/restore',
            [ProductImageController::class, 'restore']
        )
            ->whereUuid('uuid')
            ->middleware('throttle:30,1,image-restore')
            ->name('library.restore');

        Route::get(
            '/library/{uuid}/activities',
            [ProductImageController::class, 'activities']
        )
            ->whereUuid('uuid')
            ->middleware('throttle:120,1,image-activities')
            ->name('library.activities');

    });
