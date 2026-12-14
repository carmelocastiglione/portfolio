<?php

use App\Models\User;
use Laravel\Fortify\Features;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk()
        ->assertDontSee('Sign in with a passkey')
        ->assertDontSee('Sign up')
        ->assertDontSee('Forgot your password?');
});

test('disabled authentication endpoints are unavailable', function (string $method, string $uri) {
    $this->call($method, $uri)->assertNotFound();
})->with([
    ['GET', '/register'],
    ['POST', '/register'],
    ['GET', '/forgot-password'],
    ['POST', '/forgot-password'],
    ['POST', '/reset-password'],
    ['GET', '/email/verify'],
    ['POST', '/email/verification-notification'],
    ['GET', '/two-factor-challenge'],
    ['POST', '/two-factor-challenge'],
    ['POST', '/user/two-factor-authentication'],
    ['GET', '/passkeys/login/options'],
    ['POST', '/passkeys/login'],
    ['GET', '/passkeys/confirm/options'],
    ['POST', '/passkeys/confirm'],
    ['GET', '/user/passkeys/options'],
    ['POST', '/user/passkeys'],
    ['DELETE', '/user/passkeys/1'],
    ['GET', '/.well-known/passkey-endpoints'],
]);

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertSessionHasErrorsIn('email');

    $this->assertGuest();
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});
