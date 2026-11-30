<?php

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
