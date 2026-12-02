<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

test('login screen can be rendered', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->has('accounts')
        );
});

test('only active users are displayed on login screen', function () {
    $active = User::factory()->create([
        'is_active' => true,
    ]);

    User::factory()->create([
        'is_active' => false,
    ]);

    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->has('accounts', 1)
            ->where('accounts.0.username', $active->username)
            ->where('accounts.0.name', $active->name)
        );
});

test('login screen does not expose sensitive user information', function () {
    User::factory()->create([
        'is_active' => true,
    ]);

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('accounts', 1)
            ->has('accounts.0', fn (Assert $account) => $account
                ->has('username')
                ->has('name')
                ->missing('password')
                ->missing('email')
                ->missing('remember_token')
                ->missing('two_factor_secret')
                ->missing('two_factor_recovery_codes')
            )
        );
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $response = $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'password',
    ]);

    $response->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($user);

    $response->assertRedirect(
        route('dashboard', absolute: false)
    );
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    $this->skipUnlessFortifyHas(
        Features::twoFactorAuthentication()
    );

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()
        ->withTwoFactor()
        ->create([
            'is_active' => true,
        ]);

    $response = $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));

    $response->assertSessionHas('login.id', $user->id);

    $this->assertGuest();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $response = $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'wrong-password',
    ]);

    $response->assertSessionHasErrors('username');

    $this->assertGuest();
});

test('inactive users can not authenticate', function () {
    $user = User::factory()->create([
        'is_active' => false,
    ]);

    $response = $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'password',
    ]);

    $response->assertSessionHasErrors('username');

    $this->assertGuest();
});

test('unknown users can not authenticate', function () {
    $response = $this->post(route('login.store'), [
        'username' => 'unknown-user',
        'password' => 'password',
    ]);

    $response->assertSessionHasErrors('username');

    $this->assertGuest();
});

test('username is required for authentication', function () {
    $response = $this->post(route('login.store'), [
        'password' => 'password',
    ]);

    $response->assertSessionHasErrors('username');

    $this->assertGuest();
});

test('password is required for authentication', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $response = $this->post(route('login.store'), [
        'username' => $user->username,
    ]);

    $response->assertSessionHasErrors('password');

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $response = $this->actingAs($user)
        ->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});

test('users are rate limited', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $key = md5('login'.implode('|', [
        $user->username,
        '127.0.0.1',
    ]));

    RateLimiter::increment($key, amount: 5);

    $response = $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'wrong-password',
    ]);

    $response->assertTooManyRequests();
});
