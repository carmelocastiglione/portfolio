<?php

use App\Models\User;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('users can access protected pages without email verification', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('dashboard'))
        ->assertOk();

    $this->get(route('appearance.edit'))->assertOk();
    $this->get(route('security.edit'))
        ->assertOk()
        ->assertDontSeeText('Passkeys')
        ->assertDontSee('Two-factor authentication');
    $this->get(route('profile.edit'))
        ->assertOk()
        ->assertDontSee('Your email address is unverified.');
});
