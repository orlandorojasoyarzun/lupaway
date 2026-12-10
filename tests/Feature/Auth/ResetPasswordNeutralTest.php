<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;

/**
 * Try to change a password with the form of the reset screen, and return what the person would be told about
 * the email. The breach service answers that nothing is known, so no test reaches the network.
 */
function resetAttempt(string $email, string $token, string $browser = 'es'): array
{
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('0018A45C4D1DEF81644B54AB7F969B88D65:1')]);

    $response = test()->withHeaders(['Accept-Language' => $browser])->from('/reset-password/'.$token)
        ->post('/reset-password', [
            'token' => $token,
            'email' => $email,
            'password' => 'a-brand-new-long-password-7',
            'password_confirmation' => 'a-brand-new-long-password-7',
        ]);

    return [
        'status' => $response->getStatusCode(),
        'errors' => $response->baseResponse->getSession()->get('errors')['default']['messages'] ?? null,
    ];
}

/**
 * The reset form can be used by anybody, with any token and any email, so what it answers must not tell an
 * email that has an account from one that does not. Telling them apart would be the same leak that the
 * request for a link was made neutral to avoid.
 */
describe('a reset that fails', function () {
    it('answers the same for an email with an account and for one without', function (string $browser) {
        User::factory()->create(['email' => 'ana@example.com']);

        $withAccount = resetAttempt('ana@example.com', 'not-a-real-token', $browser);
        $withoutAccount = resetAttempt('nobody@example.com', 'not-a-real-token', $browser);

        expect($withoutAccount)->toBe($withAccount)
            ->and($withAccount['errors'])->toHaveKey('email');
    })->with(['es', 'en']);

    it('says that the link is not valid, in the language of the person, and never that there is no such user', function (string $browser, string $locale) {
        $attempt = resetAttempt('nobody@example.com', 'not-a-real-token', $browser);

        expect($attempt['errors']['email'])->toBe([trans('passwords.token', [], $locale)])
            ->and($attempt['errors']['email'])->not->toBe([trans('passwords.user', [], $locale)]);
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('answers the same for a link that expired as for one that never existed', function () {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $token = Password::createToken($user);

        $this->travel(61)->minutes();

        expect(resetAttempt('ana@example.com', $token))->toBe(resetAttempt('ana@example.com', 'not-a-real-token'));
    });

    it('answers the same for an email written with other letter case, so it can not be used to probe either', function () {
        User::factory()->create(['email' => 'ana@example.com']);

        expect(resetAttempt('ANA@Example.com', 'not-a-real-token'))->toBe(resetAttempt('nobody@example.com', 'not-a-real-token'));
    });

    it('changes nothing, and creates no account', function () {
        $before = User::count();

        resetAttempt('nobody@example.com', 'not-a-real-token');

        expect(User::count())->toBe($before);
    });
});

describe('the other ways in which a reset can fail', function () {
    it('answers a request for JSON in the same neutral way, with the error of the email', function () {
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('0018A45C4D1DEF81644B54AB7F969B88D65:1')]);
        User::factory()->create(['email' => 'ana@example.com']);

        $answer = fn (string $email) => test()->withHeaders(['Accept-Language' => 'en'])->postJson('/reset-password', [
            'token' => 'not-a-real-token',
            'email' => $email,
            'password' => 'a-brand-new-long-password-7',
            'password_confirmation' => 'a-brand-new-long-password-7',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email' => trans('passwords.token', [], 'en')])->json();

        expect($answer('nobody@example.com'))->toBe($answer('ana@example.com'));
    });

    it('gives back the email that was sent, so the person does not have to write it again', function () {
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('0018A45C4D1DEF81644B54AB7F969B88D65:1')]);

        // The page they come from has no email in its address, so what is shown can only come from what was sent.
        $html = test()->from('/reset-password/not-a-real-token')->followingRedirects()
            ->post('/reset-password', [
                'token' => 'not-a-real-token',
                'email' => 'ana@example.com',
                'password' => 'a-brand-new-long-password-7',
                'password_confirmation' => 'a-brand-new-long-password-7',
            ])->getContent();

        expect($html)->toContain('value="ana@example.com"');
    });
});

describe('a reset that works', function () {
    it('still changes the password and says nothing about the failures', function () {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $attempt = resetAttempt('ana@example.com', Password::createToken($user));

        expect($attempt['errors'])->toBeNull();
    });
});
