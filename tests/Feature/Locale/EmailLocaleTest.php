<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\App;
use Symfony\Component\Mime\Email;

/**
 * The messages the "array" mailer kept, which is what tests use instead of sending.
 */
function sentEmails(): array
{
    return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()
        ->map(fn ($sent) => $sent->getOriginalMessage())
        ->all();
}

function lastEmail(): Email
{
    return collect(sentEmails())->last();
}

function askForVerificationEmail(User $user, string $browser): void
{
    test()->actingAs($user)->withHeaders(['Accept-Language' => $browser])->post('/email/verification-notification');
}

function askForResetEmail(User $user, string $browser): void
{
    test()->withHeaders(['Accept-Language' => $browser])->post('/forgot-password', ['email' => $user->email]);
}

// What each language says, taken from the translation files.
const VERIFY_SUBJECT = ['es' => 'Verifique su dirección de correo electrónico', 'en' => 'Verify your email address'];
const RESET_SUBJECT = ['es' => 'Restablezca su contraseña', 'en' => 'Reset your password'];
const SIGN_OFF = ['es' => 'Saludos,', 'en' => 'Regards,'];

describe('the verification email', function () {
    it('is written in the language of the account, whatever language the page being served uses', function (string $account, string $page) {
        // Logged in, the page already uses the account's language; here the two differ, as when
        // someone else triggers the email or a queued job sends it.
        App::setLocale($page);
        $user = User::factory()->unverified()->create(['locale' => $account]);

        $user->notifyNow(new VerifyEmail);

        expect(lastEmail()->getSubject())->toBe(VERIFY_SUBJECT[$account])
            ->and(lastEmail()->getHtmlBody())->toContain(SIGN_OFF[$account]);
    })->with([
        'English account, Spanish page' => ['en', 'es'],
        'Spanish account, English page' => ['es', 'en'],
    ]);

    it('follows the language of the request when the account has not chosen one', function (string $browser, string $expected) {
        $user = User::factory()->unverified()->create(['locale' => null]);

        askForVerificationEmail($user, $browser);

        expect(lastEmail()->getSubject())->toBe(VERIFY_SUBJECT[$expected]);
    })->with([
        'Spanish browser' => ['es-CL,es;q=0.9', 'es'],
        'English browser' => ['en-US,en;q=0.9', 'en'],
    ]);
});

describe('the password reset email', function () {
    it('is written in the language of the account, not of the request', function (string $account, string $browser) {
        $user = User::factory()->create(['locale' => $account]);

        askForResetEmail($user, $browser);

        expect(lastEmail()->getSubject())->toBe(RESET_SUBJECT[$account])
            ->and(lastEmail()->getHtmlBody())->toContain(SIGN_OFF[$account]);
    })->with([
        'English account, Spanish browser' => ['en', 'es-CL,es;q=0.9'],
        'Spanish account, English browser' => ['es', 'en-US,en;q=0.9'],
    ]);

    it('follows the language of the request when the account has not chosen one', function (string $browser, string $expected) {
        $user = User::factory()->create(['locale' => null]);

        askForResetEmail($user, $browser);

        expect(lastEmail()->getSubject())->toBe(RESET_SUBJECT[$expected]);
    })->with([
        'Spanish browser' => ['es-CL,es;q=0.9', 'es'],
        'English browser' => ['en-US,en;q=0.9', 'en'],
    ]);

    it('falls back to the language of the request when the stored value is not one we offer', function () {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['locale' => 'fr']);

        askForResetEmail($user->fresh(), 'es');

        expect(lastEmail()->getSubject())->toBe(RESET_SUBJECT['es']);
    });
});

describe('sending an email', function () {
    it('does not change the language of the page being served', function () {
        App::setLocale('es');
        $user = User::factory()->unverified()->create(['locale' => 'en']);

        $user->notifyNow(new VerifyEmail);

        expect(App::getLocale())->toBe('es');
    });
});
