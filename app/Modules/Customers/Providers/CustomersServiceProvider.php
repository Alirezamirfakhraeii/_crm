<?php

declare(strict_types=1);

namespace App\Modules\Customers\Providers;

use App\Models\User;
use App\Modules\Customers\Console\SyncHolooCustomersCommand;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** ثبت مسیرها، Migration قبلی مشتری و مجوزهای سمت سرور. طبق تصمیم آسا همه کاربران فعال دسترسی دارند. */
final class CustomersServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Infrastructure/Database/Migrations');
        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');
        Gate::define('view-customers',static fn(User $user):bool=>$user->isActive());
        Gate::define('manage-customers',static fn(User $user):bool=>$user->isActive());
        Gate::define('view-customer-financial',static fn(User $user):bool=>$user->isActive()
            && (config('customers.financial_all_active') || in_array($user->username,config('customers.financial_usernames',[]),true)));
        if ($this->app->runningInConsole()) $this->commands([SyncHolooCustomersCommand::class]);
    }
}
