<?php

use App\Models\User;

it('logs a person in with the correct email and password', function () {
    $user = User::factory()->create(['email' => 'ana@example.com']);

    $this->post('/login', [
        'email' => 'ana@example.com',
        'password' => 'password',
    ])->assertRedirect(config('fortify.home'));

    $this->assertAuthenticatedAs($user);
});

it('logs a person in even when they typed the email with different letter case', function () {
    $user = User::factory()->create(['email' => 'ana@example.com']);

    $this->post('/login', [
        'email' => 'ANA@Example.com',
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
});

it('lets a person with an unverified email log in', function () {
    $user = User::factory()->unverified()->create(['email' => 'ana@example.com']);

    $this->post('/login', [
        'email' => 'ana@example.com',
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
});

it('logs a person out', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/logout');

    $this->assertGuest();
});

it('does not log anyone in with a wrong password', function () {
    User::factory()->create(['email' => 'ana@example.com']);

    $this->post('/login', [
        'email' => 'ana@example.com',
        'password' => 'not-the-right-password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('does not log anyone in with an email that is not registered', function () {
    $this->post('/login', [
        'email' => 'nobody@example.com',
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('shows the same error for a wrong password and for an unknown email', function () {
    User::factory()->create(['email' => 'ana@example.com']);

    $this->post('/login', ['email' => 'ana@example.com', 'password' => 'not-the-right-password']);
    $wrongPassword = session('errors.default.messages.email');

    $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'not-the-right-password']);
    $unknownEmail = session('errors.default.messages.email');

    expect($wrongPassword)->not->toBeEmpty()
        ->and($unknownEmail)->toBe($wrongPassword);
});
