<?php

declare(strict_types=1);

namespace App\Modules\ExcelTools\Providers;

use Illuminate\Support\ServiceProvider;

final class ExcelToolsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(
            __DIR__.'/../Routes/web.php'
        );
    }
}
