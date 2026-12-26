<?php

/** داده مشترک صفحات Inertia؛ قابلیت دیدن مرکز هلو از Gate سمت سرور دریافت می‌شود. */

namespace App\Http\Middleware;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),

            'name' => config('app.name'),

            'auth' => [
                'user' => $user,
            ],

            'capabilities' => [
                // ASA-017: نمایش ماژول مشتریان فقط برای کاربر فعال.
                'customers' => $user instanceof User && $user->can('view-customers'),
                'holooMonitor' => $user instanceof User && $user->can('view-holoo-monitor'),
                'inventory' => $user instanceof User && $user->can('view-inventory'),
                'excelPriceUpdater' =>
                    $user instanceof User
                    && $user->username === 'hemat'
                    && $user->is_active === true,
            ],

            'sidebarOpen' =>
                ! $request->hasCookie('sidebar_state')
                || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
