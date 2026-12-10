<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

/**
 * The notice that asks for the verification of the email, as seen by a person who has not verified it.
 */
function verifyNotice(?User $user = null, string $browser = 'es'): TestResponse
{
    $user ??= User::factory()->unverified()->create(['email' => 'ana@example.com']);

    return test()->actingAs($user)->withHeaders(['Accept-Language' => $browser])->get('/email/verify');
}

/**
 * Press the button that sends the link again, and come back to the notice as the browser would.
 */
function resendVerificationLink(User $user, string $browser = 'es'): TestResponse
{
    return test()->actingAs($user)->withHeaders(['Accept-Language' => $browser])->from('/email/verify')->followingRedirects()
        ->post('/email/verification-notification');
}

describe('the screen', function () {
    it('opens for someone who has not verified the email, in the language of the person', function (string $browser, string $locale) {
        verifyNotice(browser: $browser)
            ->assertOk()
            ->assertSee('<html lang="'.$locale.'"', false)
            ->assertSee('<h1', false)
            ->assertSeeText(trans('account.verify.title', [], $locale));
    })->with([
        'Spanish browser' => ['es-CL,es;q=0.9', 'es'],
        'English browser' => ['en-US,en;q=0.9', 'en'],
    ]);

    it('says to which email the link was sent', function () {
        verifyNotice()->assertSeeText('ana@example.com');
    });

    it('escapes the email it shows', function () {
        $user = User::factory()->unverified()->create(['email' => 'a"b<i>c@example.com']);

        $html = verifyNotice($user)->getContent();

        expect($html)->not->toContain('<i>c@example.com');
    });

    it('sends someone who is not logged in to the log in screen', function () {
        test()->get('/email/verify')->assertRedirect(route('login'));
    });

    it('sends someone who has already verified the email to the home page', function () {
        verifyNotice(User::factory()->create())->assertRedirect('/');
    });

    it('is where a person without a verified email is sent when they try a page that needs it', function () {
        test()->actingAs(User::factory()->unverified()->create())->get('/moderation')
            ->assertRedirect(route('verification.notice'));
    });

    it('lets the person log out from it, in case they signed up with the wrong email', function () {
        expect(verifyNotice()->getContent())->toMatch('#<form method="POST" action="'.preg_quote(route('logout'), '#').'"[^>]*>(?:(?!</form>).)*name="_token"#s');
    });
});

describe('sending the link again', function () {
    it('has a button that sends a POST with a token, in the language of the person', function (string $browser, string $locale) {
        $html = verifyNotice(browser: $browser)->getContent();

        preg_match('#<main.*?</main>#s', $html, $main);

        expect($main[0])
            ->toMatch('#<form method="POST" action="'.preg_quote(route('verification.send'), '#').'"[^>]*>(?:(?!</form>).)*name="_token"#s')
            ->toMatch('#<button\b[^>]*type="submit"[^>]*>\s*'.preg_quote(trans('account.verify.resend', [], $locale), '#').'\s*</button>#');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('shows no notice of success before anything was sent', function () {
        expect(verifyNotice()->getContent())->not->toContain('role="status"');
    });

    it('sends the link and tells it, in the language of the person', function (string $browser, string $locale) {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $html = resendVerificationLink($user, $browser)->getContent();

        Notification::assertSentTo($user, VerifyEmail::class);

        expect($html)->toMatch('#<p\b[^>]*role="status"[^>]*>\s*'.preg_quote(e(trans('account.verify.sent', [], $locale)), '#').'\s*</p>#');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('keeps the limit of the first phase, so the button can not be used to fill an inbox', function () {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        foreach (range(1, 6) as $_) {
            test()->actingAs($user)->from('/email/verify')->post('/email/verification-notification')->assertRedirect();
        }

        test()->actingAs($user)->from('/email/verify')->post('/email/verification-notification')->assertStatus(429);

        Notification::assertSentToTimes($user, VerifyEmail::class, 6);
    });
});
