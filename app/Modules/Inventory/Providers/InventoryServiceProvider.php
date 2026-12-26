<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Providers;

use App\Models\User;
use App\Modules\Inventory\Console\ImportInventorySnapshotCommand;
use App\Modules\Inventory\Console\ProbeHolooCommand;
use App\Modules\Inventory\Console\SyncHolooInventoryCommand;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class InventoryServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('view-inventory', static fn (User $user): bool => $user->isActive());

        $this->loadMigrationsFrom(__DIR__.'/../Infrastructure/Database/Migrations');
        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');

        if ($this->app->runningInConsole()) {
            $this->commands([
                ImportInventorySnapshotCommand::class,
                ProbeHolooCommand::class,
                SyncHolooInventoryCommand::class,
            ]);
        }
    }
}
