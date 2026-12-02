<?php

use App\Models\User;

test('home redirects to dashboard', function () {
    $this->get(route('home'))
        ->assertRedirect(route('dashboard'));
});

test('guests are redirected from home to login', function () {
    $this->followingRedirects()
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('auth/login')
        );

    $this->assertGuest();
});

test('authenticated users can access dashboard from home', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->followingRedirects()
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('dashboard')
        );
});
