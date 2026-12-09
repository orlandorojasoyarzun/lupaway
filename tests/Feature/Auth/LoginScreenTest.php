<?php

use App\Models\User;

/**
 * The login form of the page, as its tag and its inner HTML.
 */
function loginForm(string $browser = 'es'): string
{
    $html = test()->withHeaders(['Accept-Language' => $browser])->get('/login')->getContent();

    preg_match('#<main.*?</main>#s', $html, $main);

    return $main[0] ?? '';
}

describe('the screen', function () {
    it('opens for anybody who is not logged in, in the language of the person', function (string $browser, string $locale) {
        $response = test()->withHeaders(['Accept-Language' => $browser])->get('/login');

        $response->assertOk()
            ->assertSee('<html lang="'.$locale.'"', false)
            ->assertSee('<h1', false)
            ->assertSeeText(trans('account.login.title', [], $locale));
    })->with([
        'Spanish browser' => ['es-CL,es;q=0.9', 'es'],
        'English browser' => ['en-US,en;q=0.9', 'en'],
    ]);

    it('is where the log in button of the header leads', function () {
        preg_match('#<a href="([^"]+)"[^>]*>\s*'.preg_quote(trans('layout.log_in', [], 'es'), '#').'\s*</a>#', test()->withHeaders(['Accept-Language' => 'es'])->get('/')->getContent(), $link);

        test()->get($link[1])->assertOk();
    });

    it('sends someone who is already logged in to the home page', function () {
        test()->actingAs(User::factory()->create())->get('/login')->assertRedirect('/');
    });
});

describe('the form', function () {
    it('sends a POST with a token to the place that logs in, never a GET that would put the password in the address', function () {
        expect(loginForm())->toMatch('#<form method="POST" action="'.preg_quote(route('login'), '#').'"[^>]*>(?:(?!</form>).)*name="_token"#s');
    });

    it('has an email and a password, each with a label that points to it', function (string $field, string $type, string $autocomplete) {
        $form = loginForm();

        expect($form)->toMatch('#<input\b(?=[^>]*\btype="'.$type.'")(?=[^>]*\bname="'.$field.'")(?=[^>]*\bid="([^"]+)")(?=[^>]*\bautocomplete="'.$autocomplete.'")(?=[^>]*\brequired\b)[^>]*>#');

        preg_match('#<input\b(?=[^>]*\bname="'.$field.'")[^>]*\bid="([^"]+)"#', $form, $input);

        expect($form)->toMatch('#<label\b[^>]*\bfor="'.preg_quote($input[1], '#').'"[^>]*>\s*'.preg_quote(trans("account.login.$field", [], 'es'), '#').'\s*</label>#');
    })->with([
        'email' => ['email', 'email', 'username'],
        'password' => ['password', 'password', 'current-password'],
    ]);

    it('has the button, in the language of the person', function (string $browser, string $locale) {
        expect(loginForm($browser))->toMatch('#<button\b[^>]*type="submit"[^>]*>\s*'.preg_quote(trans('account.login.submit', [], $locale), '#').'\s*</button>#');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('leads to the screens for someone who has no account or forgot the password', function () {
        expect(loginForm())->toContain('href="'.route('register').'"')
            ->and(loginForm())->toContain('href="'.route('password.request').'"');
    });
});

describe('logging in from it', function () {
    it('leaves the person in the home page, with their name in the header', function () {
        User::factory()->create(['name' => 'Ana Pérez', 'email' => 'ana@example.com']);

        test()->withHeaders(['Accept-Language' => 'es'])->from('/login')->followingRedirects()
            ->post('/login', ['email' => 'ana@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertSeeText('Ana Pérez')
            ->assertSeeText(trans('home.headline', [], 'es'));
    });

    it('answers with the same message for an unknown email and for a wrong password, so it does not say which one is wrong', function () {
        User::factory()->create(['email' => 'ana@example.com']);

        $attempt = fn (string $email) => test()->withHeaders(['Accept-Language' => 'es'])->from('/login')
            ->post('/login', ['email' => $email, 'password' => 'wrong-password-1'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => trans('auth.failed', [], 'es')]);

        $attempt('ana@example.com');
        $attempt('nobody@example.com');
    });

    it('shows the failure next to the email, in the language of the person, and keeps what was typed but never the password', function (string $browser, string $locale) {
        $html = test()->withHeaders(['Accept-Language' => $browser])->from('/login')->followingRedirects()
            ->post('/login', ['email' => 'ana@example.com', 'password' => 'secret-password-9'])
            ->getContent();

        expect($html)->toContain(e(trans('auth.failed', [], $locale)))
            ->and($html)->toMatch('#role="alert"#')
            ->and($html)->toContain('value="ana@example.com"')
            ->and($html)->not->toContain('secret-password-9');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('marks the email as invalid for screen readers when it failed', function () {
        $html = test()->from('/login')->followingRedirects()
            ->post('/login', ['email' => 'ana@example.com', 'password' => 'secret-password-9'])
            ->getContent();

        expect($html)->toMatch('#<input\b(?=[^>]*\bname="email")(?=[^>]*\baria-invalid="true")[^>]*>#');
    });

    it('keeps the limit of attempts, so the form can not be used to guess passwords', function () {
        User::factory()->create(['email' => 'ana@example.com']);

        foreach (range(1, 5) as $_) {
            test()->from('/login')->post('/login', ['email' => 'ana@example.com', 'password' => 'wrong-password-1']);
        }

        test()->from('/login')->post('/login', ['email' => 'ana@example.com', 'password' => 'password'])
            ->assertStatus(429);

        test()->assertGuest();
    });
});
