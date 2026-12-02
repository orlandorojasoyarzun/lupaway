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
