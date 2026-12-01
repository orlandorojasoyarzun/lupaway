<?php

use App\Models\User;

function registrationData(array $overrides = []): array
{
    return array_merge([
        'name' => 'Ana Pérez',
        'email' => 'ana@example.com',
        'password' => 'correct-horse-battery-staple-9',
        'password_confirmation' => 'correct-horse-battery-staple-9',
    ], $overrides);
}

it('registers a person with name, email and password and gives them the user role', function () {
    $response = $this->post('/register', [
        'name' => 'Ana Pérez',
        'email' => 'ana@example.com',
        'password' => 'correct-horse-battery-staple-9',
        'password_confirmation' => 'correct-horse-battery-staple-9',
    ]);

    $response->assertRedirect(config('fortify.home'));

    $this->assertDatabaseHas('users', [
        'name' => 'Ana Pérez',
        'email' => 'ana@example.com',
        'role' => 'user',
    ]);
});

it('rejects registration when the email is already taken', function () {
    User::factory()->create(['email' => 'ana@example.com']);

    $this->post('/register', registrationData())
        ->assertSessionHasErrors('email');

    expect(User::count())->toBe(1);
});

it('treats emails that only differ in letter case as the same email', function () {
    User::factory()->create(['email' => 'ana@example.com']);

    $this->post('/register', registrationData(['email' => 'ANA@Example.com']))
        ->assertSessionHasErrors('email');

    expect(User::count())->toBe(1);
});

it('rejects registration when the email is not valid', function (string $email) {
    $this->post('/register', registrationData(['email' => $email]))
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(User::count())->toBe(0);
})->with([
    'missing' => '',
    'no at sign' => 'ana.example.com',
    'no domain' => 'ana@',
    'spaces' => 'ana perez@example.com',
]);
