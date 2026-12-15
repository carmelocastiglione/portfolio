<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('the default seeder does not create a test user in production', function () {
    $existingUser = User::factory()->create();
    $originalEnvironment = app()->environment();
    app()->instance('env', 'production');

    try {
        $this->artisan('db:seed', ['--force' => true, '--no-interaction' => true])->assertSuccessful();
    } finally {
        app()->instance('env', $originalEnvironment);
    }

    $this->assertModelExists($existingUser);
    expect(User::count())->toBe(1);
});

test('the default seeder creates a test user outside production', function () {
    $this->seed();

    $this->assertDatabaseHas('users', ['email' => 'test@example.com']);
});

test('a user can be created with a normalized email and hashed password', function () {
    $this->artisan('user:create')
        ->expectsQuestion('Name', 'Portfolio Owner')
        ->expectsQuestion('Email', 'Owner@Example.com')
        ->expectsQuestion('Password', 'a-strong-password')
        ->expectsQuestion('Confirm password', 'a-strong-password')
        ->expectsOutput('User created successfully.')
        ->assertSuccessful();

    $user = User::where('email', 'owner@example.com')->sole();

    expect($user->name)->toBe('Portfolio Owner')
        ->and(Hash::check('a-strong-password', $user->password))->toBeTrue();
});

test('a user is not created when confirmation does not match', function () {
    $this->artisan('user:create')
        ->expectsQuestion('Name', 'Portfolio Owner')
        ->expectsQuestion('Email', 'owner@example.com')
        ->expectsQuestion('Password', 'a-strong-password')
        ->expectsQuestion('Confirm password', 'a-different-password')
        ->assertFailed();

    expect(User::count())->toBe(0);
});

test('a user is not created with a duplicate email', function () {
    User::factory()->create(['email' => 'owner@example.com']);

    $this->artisan('user:create')
        ->expectsQuestion('Name', 'Another User')
        ->expectsQuestion('Email', 'Owner@Example.com')
        ->expectsQuestion('Password', 'a-strong-password')
        ->expectsQuestion('Confirm password', 'a-strong-password')
        ->assertFailed();

    expect(User::count())->toBe(1);
});

test('invalid user details are rejected', function (string $email, string $password) {
    $this->artisan('user:create')
        ->expectsQuestion('Name', 'Portfolio Owner')
        ->expectsQuestion('Email', $email)
        ->expectsQuestion('Password', $password)
        ->expectsQuestion('Confirm password', $password)
        ->assertFailed();

    expect(User::count())->toBe(0);
})->with([
    ['not-an-email', 'a-strong-password'],
    ['owner@example.com', 'short'],
]);

test('the command refuses non-interactive execution', function () {
    $this->artisan('user:create', ['--no-interaction' => true])
        ->expectsOutput('This command requires an interactive terminal.')
        ->assertFailed();

    expect(User::count())->toBe(0);
});
