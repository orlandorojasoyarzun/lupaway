<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;

/**
 * The address a person opens from the email: the token in the path and the email in the query.
 */
function resetLink(string $token = 'a-token', string $email = 'ana@example.com'): string
{
    return '/reset-password/'.$token.'?email='.urlencode($email);
}

/**
 * The form of the reset page, as the HTML of its main area.
 */
function resetPasswordForm(string $browser = 'es', ?string $link = null): string
{
    $html = test()->withHeaders(['Accept-Language' => $browser])->get($link ?? resetLink())->getContent();

    preg_match('#<main.*?</main>#s', $html, $main);

    return $main[0] ?? '';
}

/**
 * Fill in the form and send it from the page opened with the link, coming back to it if it fails. The breach
 * service answers that nothing is known, so no test reaches the network.
 *
 * @param  array<string, string>  $overrides
 */
function submitResetForm(string $token, array $overrides = [], string $browser = 'es'): TestResponse
{
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('0018A45C4D1DEF81644B54AB7F969B88D65:1')]);

    return test()->withHeaders(['Accept-Language' => $browser])->from(resetLink($token))->followingRedirects()
        ->post('/reset-password', array_merge([
            'token' => $token,
            'email' => 'ana@example.com',
            'password' => 'a-brand-new-long-password-7',
            'password_confirmation' => 'a-brand-new-long-password-7',
        ], $overrides));
}

describe('the screen', function () {
    it('opens from the link of the email, in the language of the person', function (string $browser, string $locale) {
        test()->withHeaders(['Accept-Language' => $browser])->get(resetLink())
            ->assertOk()
            ->assertSee('<html lang="'.$locale.'"', false)
            ->assertSee('<h1', false)
            ->assertSeeText(trans('account.reset.title', [], $locale));
    })->with([
        'Spanish browser' => ['es-CL,es;q=0.9', 'es'],
        'English browser' => ['en-US,en;q=0.9', 'en'],
    ]);

    it('sends someone who is already logged in to the home page, as the other screens of an account do', function () {
        test()->actingAs(User::factory()->create())->get(resetLink())->assertRedirect('/');
    });
});

describe('the form', function () {
    it('sends a POST with a token to the place that changes the password', function () {
        expect(resetPasswordForm())->toMatch('#<form method="POST" action="'.preg_quote(route('password.update'), '#').'"[^>]*>(?:(?!</form>).)*name="_token"#s');
    });

    it('carries the token of the link, so the person does not have to type it', function () {
        expect(resetPasswordForm('es', resetLink('the-token-of-the-link')))
            ->toMatch('#<input\b(?=[^>]*\btype="hidden")(?=[^>]*\bname="token")(?=[^>]*\bvalue="the-token-of-the-link")[^>]*>#');
    });

    it('shows the email of the link so the person knows which account it is, and it can not be edited', function () {
        $form = resetPasswordForm('es', resetLink('a-token', 'ana@example.com'));

        expect($form)->toMatch('#<input\b(?=[^>]*\btype="email")(?=[^>]*\bname="email")(?=[^>]*\bid="email")(?=[^>]*\bvalue="ana@example.com")(?=[^>]*\breadonly\b)(?=[^>]*\bautocomplete="username")[^>]*>#')
            ->and($form)->toMatch('#<label\b[^>]*\bfor="email"[^>]*>\s*'.preg_quote(trans('account.reset.email', [], 'es'), '#').'\s*</label>#');
    });

    // A slash would split the path of the address and end in a 404 before the page is drawn, so the payloads have none.
    it('does not let the token of the link close the tag it is written in', function () {
        $page = test()->get(resetLink('"><img src=x onerror=alert(1)>'));

        $page->assertOk();

        expect($page->getContent())->not->toContain('<img src=x');
    });

    it('does not let the email of the link close the tag it is written in', function () {
        $page = test()->get(resetLink('a-token', '"><svg onload=alert(2)>'));

        $page->assertOk();

        expect($page->getContent())->not->toContain('<svg onload');
    });

    it('has the new password and its confirmation, each with a label that points to it', function (string $field) {
        $form = resetPasswordForm();

        expect($form)->toMatch('#<input\b(?=[^>]*\btype="password")(?=[^>]*\bname="'.$field.'")(?=[^>]*\bid="'.$field.'")(?=[^>]*\bautocomplete="new-password")(?=[^>]*\brequired\b)[^>]*>#')
            ->and($form)->toMatch('#<label\b[^>]*\bfor="'.$field.'"[^>]*>\s*'.preg_quote(trans("account.reset.$field", [], 'es'), '#').'\s*</label>#');
    })->with(['password', 'password_confirmation']);

    it('tells how long the password has to be, as the sign up screen does', function () {
        expect(resetPasswordForm())->toContain(trans('account.register.password_hint', ['min' => 12], 'es'));
    });

    it('has the button in the language of the person', function (string $browser, string $locale) {
        expect(resetPasswordForm($browser))->toMatch('#<button\b[^>]*type="submit"[^>]*>\s*'.preg_quote(trans('account.reset.submit', [], $locale), '#').'\s*</button>#');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);
});

describe('changing the password from it', function () {
    it('takes the person to the log in screen with a notice of success, in their language', function (string $browser, string $locale) {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $html = submitResetForm(Password::createToken($user), browser: $browser)->getContent();

        expect($html)->toContain(trans('account.login.title', [], $locale))
            ->and($html)->toMatch('#<p\b[^>]*role="status"[^>]*>\s*'.preg_quote(e(trans('passwords.reset', [], $locale)), '#').'\s*</p>#');

        expect(Hash::check('a-brand-new-long-password-7', $user->fresh()->password))->toBeTrue();
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('shows a password that is refused next to its field, keeps the link usable and never gives a password back', function () {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $token = Password::createToken($user);

        $html = submitResetForm($token, ['password' => 'too-short-1', 'password_confirmation' => 'too-short-1'])->getContent();

        expect($html)->toMatch('#<p id="password-error"[^>]*role="alert"[^>]*>\s*\S#')
            ->and($html)->toMatch('#<input\b(?=[^>]*\bname="password")(?=[^>]*\baria-invalid="true")[^>]*>#')
            ->and($html)->toMatch('#<input\b(?=[^>]*\bname="token")(?=[^>]*\bvalue="'.preg_quote($token, '#').'")[^>]*>#')
            ->and($html)->toContain('value="ana@example.com"')
            ->and($html)->not->toContain('too-short-1');

        expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
    });

    it('shows a link that is not valid as an error next to the email, in the language of the person', function (string $browser) {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $html = submitResetForm('not-a-real-token', browser: $browser)->getContent();

        expect($html)->toMatch('#<p id="email-error"[^>]*role="alert"[^>]*>\s*\S#');

        expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
    })->with(['es', 'en']);
});
