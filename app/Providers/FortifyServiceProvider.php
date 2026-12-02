<?php

namespace App\Providers;

use App\Actions\Fortify\AuthenticateUser;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    private function configureActions(): void
    {
        Fortify::authenticateUsing(
            app(AuthenticateUser::class)
        );
    }

    private function configureViews(): void
    {
        Fortify::loginView(fn () => Inertia::render('auth/login', [
            'accounts' => User::query()
                ->where('is_active', true)
                ->whereNotNull('username')
                ->orderBy('username')
                ->get(['username', 'name']),

            'status' => session('status'),
        ]));

        Fortify::confirmPasswordView(
            fn () => Inertia::render('auth/confirm-password')
        );

        Fortify::twoFactorChallengeView(
            fn () => Inertia::render('auth/two-factor-challenge')
        );
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $username = Str::lower(
                trim(
                    $request->string(Fortify::username())->toString()
                )
            );

            $throttleKey = Str::transliterate(
                $username.'|'.$request->ip()
            );

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by(
                $request->session()->get('login.id')
            );
        });
    }
}
