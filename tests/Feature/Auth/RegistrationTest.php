<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/**
 * Pretend to be the Have I Been Pwned range API so tests never reach the network.
 * Only the passwords listed in $breached are reported as found in data breaches.
 *
 * @param  array<int, string>  $breached
 */
function fakePwnedPasswords(array $breached = []): void
{
    Http::fake([
        'api.pwnedpasswords.com/range/*' => function ($request) use ($breached) {
            $prefix = basename($request->url());

            $lines = collect($breached)
                ->map(fn (string $password) => strtoupper(sha1($password)))
                ->filter(fn (string $hash) => str_starts_with($hash, $prefix))
                ->map(fn (string $hash) => substr($hash, 5).':3861493')
                ->push('0018A45C4D1DEF81644B54AB7F969B88D65:1');

            return Http::response($lines->implode("\r\n"));
        },
    ]);
}

/**
 * @param  array<string, string>  $overrides
 * @param  array<int, string>  $breached  Passwords the fake breach service knows about.
 */
function register(array $overrides = [], array $breached = []): Illuminate\Testing\TestResponse
{
    fakePwnedPasswords($breached);

    return test()->post('/register', array_merge([
        'name' => 'Ana Pérez',
        'email' => 'ana@example.com',
        'password' => 'correct-horse-battery-staple-9',
        'password_confirmation' => 'correct-horse-battery-staple-9',
    ], $overrides));
}

function withPassword(string $password): array
{
    return ['password' => $password, 'password_confirmation' => $password];
}

it('registers a person with name, email and password and gives them the user role', function () {
    register()->assertRedirect(route('verification.notice'));

    $this->assertDatabaseHas('users', [
        'name' => 'Ana Pérez',
        'email' => 'ana@example.com',
        'role' => 'user',
    ]);
});

it('rejects registration when the email is already taken', function () {
    User::factory()->create(['email' => 'ana@example.com']);

    register()->assertSessionHasErrors('email');

    expect(User::count())->toBe(1);
});

it('treats emails that only differ in letter case as the same email', function () {
    User::factory()->create(['email' => 'ana@example.com']);

    register(['email' => 'ANA@Example.com'])->assertSessionHasErrors('email');

    expect(User::count())->toBe(1);
});

it('rejects registration when the email is not valid', function (string $email) {
    register(['email' => $email])->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(User::count())->toBe(0);
})->with([
    'missing' => '',
    'no at sign' => 'ana.example.com',
    'no domain' => 'ana@',
    'spaces' => 'ana perez@example.com',
]);

it('rejects registration when the password is too short', function (string $password) {
    register(withPassword($password))->assertSessionHasErrors('password');

    $this->assertGuest();
    expect(User::count())->toBe(0);
})->with([
    'eight characters' => 'Abcdef1!',
    'eleven characters' => 'Abcdef1!ghi',
]);

it('accepts a password with exactly twelve characters', function () {
    register(withPassword('Abcdef1!ghij'))->assertSessionHasNoErrors();

    expect(User::count())->toBe(1);
});

it('rejects registration when the password appears in known data breaches', function () {
    $password = 'passwordpassword1';

    register(withPassword($password), breached: [$password])->assertSessionHasErrors('password');

    $this->assertGuest();
    expect(User::count())->toBe(0);
});

it('still lets people register when the breach service is down', function () {
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 503)]);

    test()->post('/register', [
        'name' => 'Ana Pérez',
        'email' => 'ana@example.com',
        'password' => 'correct-horse-battery-staple-9',
        'password_confirmation' => 'correct-horse-battery-staple-9',
    ])->assertSessionHasNoErrors();

    expect(User::count())->toBe(1);
});

it('waits at most three seconds for the breach service', function () {
    $verifier = app(UncompromisedVerifier::class);

    $timeout = (new ReflectionProperty($verifier, 'timeout'))->getValue($verifier);

    expect($timeout)->toBe(3);
});

it('ignores a role sent by hand and always registers the person as a user', function (string $role) {
    register(['role' => $role])->assertRedirect(route('verification.notice'));

    $this->assertDatabaseHas('users', [
        'email' => 'ana@example.com',
        'role' => 'user',
    ]);
    $this->assertDatabaseMissing('users', ['role' => $role]);
})->with([
    'admin' => 'admin',
    'moderator' => 'moderator',
]);

it('sends a verification email after registering and leaves the email unverified', function () {
    Notification::fake();

    register()->assertRedirect(route('verification.notice'));

    $user = User::firstWhere('email', 'ana@example.com');

    Notification::assertSentTo($user, VerifyEmail::class);
    expect($user->email_verified_at)->toBeNull();
});
