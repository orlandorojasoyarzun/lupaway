<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\PendingCommand;
use Symfony\Component\Console\Exception\InvalidOptionException;

const STRONG_PASSWORD = 'a-brand-new-long-password-7';

/**
 * @param  array<string, string>  $answers
 */
function createAdmin(array $answers = []): PendingCommand
{
    // The breach service answers with the hash suffixes known to be leaked; none by default.
    Http::fake(['api.pwnedpasswords.com/range/*' => Http::response($answers['breaches'] ?? '')]);

    $answers = array_merge([
        'name' => 'Ana Pérez',
        'email' => 'ana@example.com',
        'password' => STRONG_PASSWORD,
        'confirmation' => STRONG_PASSWORD,
    ], $answers);

    return test()->artisan('lupaway:create-admin')
        ->expectsQuestion('Name', $answers['name'])
        ->expectsQuestion('Email', $answers['email'])
        ->expectsQuestion('Password', $answers['password'])
        ->expectsQuestion('Confirm password', $answers['confirmation']);
}

it('creates an admin with a verified email', function () {
    createAdmin()->assertSuccessful();

    $admin = User::firstWhere('email', 'ana@example.com');

    expect($admin)->not->toBeNull()
        ->and($admin->name)->toBe('Ana Pérez')
        ->and($admin->role->value)->toBe('admin')
        ->and($admin->hasVerifiedEmail())->toBeTrue();
});

it('stores the password hashed so the admin can log in', function () {
    createAdmin()->assertSuccessful();

    $admin = User::firstWhere('email', 'ana@example.com');

    expect($admin->password)->not->toBe(STRONG_PASSWORD)
        ->and(Hash::check(STRONG_PASSWORD, $admin->password))->toBeTrue();

    $this->post('/login', ['email' => 'ana@example.com', 'password' => STRONG_PASSWORD]);
    $this->assertAuthenticatedAs($admin);
});

it('stores the email in lowercase', function () {
    createAdmin(['email' => 'ANA@Example.com'])->assertSuccessful();

    expect(User::where('email', 'ana@example.com')->exists())->toBeTrue()
        ->and(User::where('email', 'ANA@Example.com')->exists())->toBeFalse();
});

it('refuses an email that is already registered, whatever its letter case', function (string $email) {
    $existing = User::factory()->create(['email' => 'ana@example.com', 'name' => 'Original']);

    createAdmin(['email' => $email])->assertFailed();

    expect(User::count())->toBe(1)
        ->and($existing->fresh()->name)->toBe('Original');
})->with([
    'same case' => 'ana@example.com',
    'different case' => 'ANA@Example.com',
]);

it('never promotes an existing user to admin', function () {
    $existing = User::factory()->create(['email' => 'ana@example.com']);

    createAdmin()->assertFailed();

    expect($existing->fresh()->role->value)->toBe('user');
});

it('refuses an invalid email', function () {
    createAdmin(['email' => 'not-an-email'])->assertFailed();

    expect(User::count())->toBe(0);
});

it('refuses a password that is too short', function () {
    createAdmin(['password' => 'Abcdef1!ghi', 'confirmation' => 'Abcdef1!ghi'])->assertFailed();

    expect(User::count())->toBe(0);
});

it('refuses a password that appears in known data breaches', function () {
    $hash = strtoupper(sha1('passwordpassword1'));
    createAdmin([
        'breaches' => substr($hash, 5).':3861493',
        'password' => 'passwordpassword1',
        'confirmation' => 'passwordpassword1',
    ])->assertFailed();

    expect(User::count())->toBe(0);
});

it('refuses a password confirmation that does not match', function () {
    createAdmin(['confirmation' => 'something-else-entirely-9'])->assertFailed();

    expect(User::count())->toBe(0);
});

it('does not accept the password as a command line option', function () {
    // Arguments end up in the shell history, so the password is only asked interactively.
    $this->artisan('lupaway:create-admin', ['--password' => STRONG_PASSWORD]);
})->throws(InvalidOptionException::class);

it('is the way to the first administrator: on the web only an administrator can change a role, through one route', function () {
    $writes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']))
        ->filter(fn ($route) => str_contains($route->uri(), 'admin') || str_contains($route->uri(), 'role'));

    expect($writes->map->uri()->values()->all())->toBe(['admin/users/{user}/role'])
        ->and($writes->first()->gatherMiddleware())->toContain('auth', 'verified', 'can:administer', 'can:changeRole,user');
});
