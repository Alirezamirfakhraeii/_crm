<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Providers;

use App\Models\User;
use App\Modules\Integrations\Console\HolooHealthCheckCommand;
use App\Modules\Integrations\Console\PruneHolooTelemetryCommand;
use App\Modules\Integrations\Infrastructure\Holoo\HolooRequestTelemetry;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;

/**
 * نقطه ثبت قابلیت‌های ماژول Integrations در Laravel.
 * Provider موجود حفظ شده؛ فقط مسیرها، دسترسی‌ها، ابزارهای CLI و ثبت گزارش اضافه شده‌اند.
 */
final class IntegrationsServiceProvider extends ServiceProvider
{
    /** یک middleware مشترک؛ بدون تغییر HolooClient و بدون ثبت اطلاعات شبکه دیگر ماژول‌ها. */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Infrastructure/Database/Migrations');
        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');

        Gate::define('view-holoo-monitor', static fn (User $user): bool => $user->isActive());
        Gate::define('manage-holoo-monitor', static fn (User $user): bool => $user->isActive()
            && (config('holoo-monitor.allow_all_active') || in_array($user->username, config('holoo-monitor.allowed_usernames', []), true)));

        Http::globalMiddleware($this->app->make(HolooRequestTelemetry::class));
        if ($this->app->runningInConsole()) {
            $this->commands([HolooHealthCheckCommand::class, PruneHolooTelemetryCommand::class]);
        }
    }
}
