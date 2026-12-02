<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(
        Features::twoFactorAuthentication()
    );
});

test('two factor challenge redirects to login when not authenticated', function () {
    $this->get(route('two-factor.login'))
        ->assertRedirect(route('login'));
});

test('two factor challenge can be rendered', function () {
    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()
        ->withTwoFactor()
        ->create();

    $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'password',
    ])
        ->assertRedirect(route('two-factor.login'))
        ->assertSessionHas('login.id', $user->id);

    $this->assertGuest();

    $this->get(route('two-factor.login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/two-factor-challenge')
        );
});

test('users can authenticate using a valid recovery code', function () {
    $user = User::factory()
        ->withTwoFactor()
        ->create();

    $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->assertGuest();

    $response = $this->post(route('two-factor.login'), [
        'recovery_code' => 'recovery-code-1',
    ]);

    $response->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($user);

    $response->assertRedirect(
        route('dashboard', absolute: false)
    );

    expect($user->fresh()->recoveryCodes())
        ->not->toContain('recovery-code-1');
});

test('users can not authenticate using an invalid recovery code', function () {
    $user = User::factory()
        ->withTwoFactor()
        ->create();

    $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->post(route('two-factor.login'), [
        'recovery_code' => 'invalid-recovery-code',
    ])->assertSessionHasErrors('recovery_code');

    $this->assertGuest();
});
