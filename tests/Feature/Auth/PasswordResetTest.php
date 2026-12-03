<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

/**
 * Pretend no password is known to be breached, so tests never reach the network.
 */
function fakeCleanBreachService(): void
{
    Http::fake(['api.pwnedpasswords.com/range/*' => Http::response('')]);
}

/**
 * @param  array<string, string>  $overrides
 */
function resetPassword(string $token, array $overrides = []): Illuminate\Testing\TestResponse
{
    return test()->post('/reset-password', array_merge([
        'token' => $token,
        'email' => 'ana@example.com',
        'password' => 'a-brand-new-long-password-7',
        'password_confirmation' => 'a-brand-new-long-password-7',
    ], $overrides));
}

it('sends a reset link to a registered email', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'ana@example.com']);

    $this->post('/forgot-password', ['email' => 'ana@example.com']);

    Notification::assertSentTo($user, ResetPassword::class);
});

it('sends nothing to an email that is not registered', function () {
    Notification::fake();

    $this->post('/forgot-password', ['email' => 'nobody@example.com']);

    Notification::assertNothingSent();
});

it('answers the same way for a registered and an unregistered email', function () {
    Notification::fake();
    User::factory()->create(['email' => 'ana@example.com']);

    $known = $this->post('/forgot-password', ['email' => 'ana@example.com']);
    $unknown = $this->post('/forgot-password', ['email' => 'nobody@example.com']);

    expect($unknown->getStatusCode())->toBe($known->getStatusCode())
        ->and(session('errors'))->toBeNull()
        ->and($unknown->getSession()->get('status'))->toBe($known->getSession()->get('status'));
});

it('changes the password when the reset token is valid', function () {
    fakeCleanBreachService();
    $user = User::factory()->create(['email' => 'ana@example.com']);

    resetPassword(Password::createToken($user))->assertSessionHasNoErrors();

    expect(Hash::check('a-brand-new-long-password-7', $user->fresh()->password))->toBeTrue();
});

it('lets the person log in with the new password and not with the old one', function () {
    fakeCleanBreachService();
    $user = User::factory()->create(['email' => 'ana@example.com']);
    resetPassword(Password::createToken($user));

    $this->post('/login', ['email' => 'ana@example.com', 'password' => 'password']);
    $this->assertGuest();

    $this->post('/login', ['email' => 'ana@example.com', 'password' => 'a-brand-new-long-password-7']);
    $this->assertAuthenticatedAs($user);
});

it('does not accept the same reset link a second time', function () {
    fakeCleanBreachService();
    $user = User::factory()->create(['email' => 'ana@example.com']);
    $token = Password::createToken($user);

    resetPassword($token)->assertSessionHasNoErrors();
    resetPassword($token, [
        'password' => 'another-different-long-password-3',
        'password_confirmation' => 'another-different-long-password-3',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('a-brand-new-long-password-7', $user->fresh()->password))->toBeTrue();
});

it('does not accept an invalid reset token', function () {
    fakeCleanBreachService();
    $user = User::factory()->create(['email' => 'ana@example.com']);

    resetPassword('not-a-real-token')->assertSessionHasErrors('email');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

it('does not accept an expired reset token', function () {
    fakeCleanBreachService();
    $user = User::factory()->create(['email' => 'ana@example.com']);
    $token = Password::createToken($user);

    $this->travel(61)->minutes();

    resetPassword($token)->assertSessionHasErrors('email');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

it('applies the same password rules as registration', function (string $password) {
    fakeCleanBreachService();
    $user = User::factory()->create(['email' => 'ana@example.com']);

    resetPassword(Password::createToken($user), [
        'password' => $password,
        'password_confirmation' => $password,
    ])->assertSessionHasErrors('password');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
})->with([
    'eleven characters' => 'Abcdef1!ghi',
    'eight characters' => 'Abcdef1!',
]);

it('rejects a new password that appears in known data breaches', function () {
    $password = 'passwordpassword1';
    $hash = strtoupper(sha1($password));
    Http::fake([
        'api.pwnedpasswords.com/range/'.substr($hash, 0, 5) => Http::response(substr($hash, 5).':3861493'),
    ]);
    $user = User::factory()->create(['email' => 'ana@example.com']);

    resetPassword(Password::createToken($user), [
        'password' => $password,
        'password_confirmation' => $password,
    ])->assertSessionHasErrors('password');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

it('does not reveal that an email exists when the link is requested twice in a row', function () {
    Notification::fake();
    User::factory()->create(['email' => 'ana@example.com']);

    $this->post('/forgot-password', ['email' => 'ana@example.com']);
    $secondForKnown = $this->post('/forgot-password', ['email' => 'ana@example.com']);

    $this->post('/forgot-password', ['email' => 'nobody@example.com']);
    $secondForUnknown = $this->post('/forgot-password', ['email' => 'nobody@example.com']);

    expect($secondForKnown->getSession()->get('errors'))->toBeNull()
        ->and($secondForUnknown->getSession()->get('errors'))->toBeNull();
});
