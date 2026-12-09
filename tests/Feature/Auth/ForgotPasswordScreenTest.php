<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

/**
 * The form of the page that asks for a reset link, as the HTML of its main area.
 */
function forgotPasswordForm(string $browser = 'es'): string
{
    $html = test()->withHeaders(['Accept-Language' => $browser])->get('/forgot-password')->getContent();

    preg_match('#<main.*?</main>#s', $html, $main);

    return $main[0] ?? '';
}

/**
 * Ask for the link from the page, and come back to it as the browser would.
 */
function askForResetLink(string $email, string $browser = 'es'): TestResponse
{
    return test()->withHeaders(['Accept-Language' => $browser])->from('/forgot-password')->followingRedirects()
        ->post('/forgot-password', ['email' => $email]);
}

describe('the screen', function () {
    it('opens for anybody who is not logged in, in the language of the person', function (string $browser, string $locale) {
        test()->withHeaders(['Accept-Language' => $browser])->get('/forgot-password')
            ->assertOk()
            ->assertSee('<html lang="'.$locale.'"', false)
            ->assertSee('<h1', false)
            ->assertSeeText(trans('account.forgot.title', [], $locale));
    })->with([
        'Spanish browser' => ['es-CL,es;q=0.9', 'es'],
        'English browser' => ['en-US,en;q=0.9', 'en'],
    ]);

    it('is where the link of the log in screen leads', function () {
        $html = test()->withHeaders(['Accept-Language' => 'es'])->get('/login')->getContent();

        preg_match('#<a href="([^"]+)"[^>]*>\s*'.preg_quote(trans('account.login.forgot_password', [], 'es'), '#').'\s*</a>#', $html, $link);

        test()->get($link[1])->assertOk();
    });

    it('sends someone who is already logged in to the home page', function () {
        test()->actingAs(User::factory()->create())->get('/forgot-password')->assertRedirect('/');
    });
});

describe('the form', function () {
    it('sends a POST with a token to the place that sends the link', function () {
        expect(forgotPasswordForm())->toMatch('#<form method="POST" action="'.preg_quote(route('password.email'), '#').'"[^>]*>(?:(?!</form>).)*name="_token"#s');
    });

    it('has an email with a label that points to it', function () {
        $form = forgotPasswordForm();

        expect($form)->toMatch('#<input\b(?=[^>]*\btype="email")(?=[^>]*\bname="email")(?=[^>]*\bid="email")(?=[^>]*\bautocomplete="username")(?=[^>]*\brequired\b)[^>]*>#')
            ->and($form)->toMatch('#<label\b[^>]*\bfor="email"[^>]*>\s*'.preg_quote(trans('account.forgot.email', [], 'es'), '#').'\s*</label>#');
    });

    it('has the button and a way back to log in, in the language of the person', function (string $browser, string $locale) {
        expect(forgotPasswordForm($browser))
            ->toMatch('#<button\b[^>]*type="submit"[^>]*>\s*'.preg_quote(trans('account.forgot.submit', [], $locale), '#').'\s*</button>#')
            ->toContain('href="'.route('login').'"');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('shows no notice before anything was asked', function () {
        expect(forgotPasswordForm())->not->toContain('role="status"');
    });
});

describe('asking for the link from it', function () {
    it('shows the same notice for an email with an account and for one without, in the language of the person', function (string $browser, string $locale) {
        Notification::fake();
        User::factory()->create(['email' => 'ana@example.com']);

        $notice = fn (string $email) => (preg_match('#<p\b[^>]*role="status"[^>]*>\s*(.*?)\s*</p>#s', askForResetLink($email, $browser)->getContent(), $found) ? html_entity_decode($found[1]) : null);

        expect($notice('ana@example.com'))->toBe(trans('passwords.sent', [], $locale))
            ->and($notice('nobody@example.com'))->toBe(trans('passwords.sent', [], $locale));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('sends the link only to the email that has an account', function () {
        Notification::fake();
        $user = User::factory()->create(['email' => 'ana@example.com']);

        askForResetLink('nobody@example.com');
        Notification::assertNothingSent();

        askForResetLink('ana@example.com');
        Notification::assertSentTo($user, ResetPassword::class);
    });

    it('shows a mistake in the email next to the field and announces it, keeping what was typed', function () {
        $html = askForResetLink('not-an-email')->getContent();

        expect($html)->toMatch('#<p id="email-error"[^>]*role="alert"[^>]*>\s*\S#')
            ->and($html)->toMatch('#<input\b(?=[^>]*\bname="email")(?=[^>]*\baria-invalid="true")(?=[^>]*\bvalue="not-an-email")[^>]*>#')
            ->and($html)->not->toContain('role="status"');
    });
});
