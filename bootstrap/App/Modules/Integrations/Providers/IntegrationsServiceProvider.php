<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Providers;

use Illuminate\Support\ServiceProvider;

final class IntegrationsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(
            __DIR__.'/../Infrastructure/Database/Migrations'
        );
    }
}
