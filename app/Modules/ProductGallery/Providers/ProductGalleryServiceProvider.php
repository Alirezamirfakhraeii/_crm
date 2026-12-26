<?php

declare(strict_types=1);

namespace App\Modules\ProductGallery\Providers;

use App\Modules\ProductGallery\Console\ExportGalleryCatalogCommand;
use App\Modules\ProductGallery\Console\SyncGalleryCommand;
use Illuminate\Support\ServiceProvider;

/** ثبت فرمان‌های گالری در چرخه عادی اجرای Laravel؛ هیچ اتصال شبکه‌ای در boot انجام نمی‌شود. */
final class ProductGalleryServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                SyncGalleryCommand::class,
                ExportGalleryCatalogCommand::class,
            ]);
        }
    }
}
