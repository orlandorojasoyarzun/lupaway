<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/**
 * The form of the register page, as the HTML of its main area.
 */
function registerForm(string $browser = 'es'): string
{
    $html = test()->withHeaders(['Accept-Language' => $browser])->get('/register')->getContent();

    preg_match('#<main.*?</main>#s', $html, $main);

    return $main[0] ?? '';
}

/**
 * Fill in the form and send it from the register page. The breach service answers that nothing is known, so
 * no test reaches the network.
 *
 * @param  array<string, string>  $overrides
 */
function submitRegisterForm(array $overrides = [], string $browser = 'es', bool $followRedirects = true): TestResponse
{
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('0018A45C4D1DEF81644B54AB7F969B88D65:1')]);

    $client = test()->withHeaders(['Accept-Language' => $browser])->from('/register');

    if ($followRedirects) {
        $client = $client->followingRedirects();
    }

    return $client->post('/register', array_merge([
        'name' => 'Ana Pérez',
        'email' => 'ana@example.com',
        'password' => 'correct-horse-battery-staple-9',
        'password_confirmation' => 'correct-horse-battery-staple-9',
    ], $overrides));
}

describe('the screen', function () {
    it('opens for anybody who is not logged in, in the language of the person', function (string $browser, string $locale) {
        test()->withHeaders(['Accept-Language' => $browser])->get('/register')
            ->assertOk()
            ->assertSee('<html lang="'.$locale.'"', false)
            ->assertSee('<h1', false)
            ->assertSeeText(trans('account.register.title', [], $locale));
    })->with([
        'Spanish browser' => ['es-CL,es;q=0.9', 'es'],
        'English browser' => ['en-US,en;q=0.9', 'en'],
    ]);

    it('is where the sign up button of the header leads', function () {
        $html = test()->withHeaders(['Accept-Language' => 'es'])->get('/')->getContent();

        preg_match('#<a href="([^"]+)"[^>]*>\s*'.preg_quote(trans('layout.register', [], 'es'), '#').'\s*</a>#', $html, $link);

        test()->get($link[1])->assertOk();
    });

    it('sends someone who is already logged in to the home page', function () {
        test()->actingAs(User::factory()->create())->get('/register')->assertRedirect('/');
    });
});

describe('the form', function () {
    it('sends a POST with a token to the place that registers, never a GET that would put the password in the address', function () {
        expect(registerForm())->toMatch('#<form method="POST" action="'.preg_quote(route('register'), '#').'"[^>]*>(?:(?!</form>).)*name="_token"#s');
    });

    it('has the name, the email, the password and its confirmation, each with a label that points to it', function (string $field, string $type, string $autocomplete) {
        $form = registerForm();

        expect($form)->toMatch('#<input\b(?=[^>]*\btype="'.$type.'")(?=[^>]*\bname="'.$field.'")(?=[^>]*\bid="([^"]+)")(?=[^>]*\bautocomplete="'.$autocomplete.'")(?=[^>]*\brequired\b)[^>]*>#');

        preg_match('#<input\b(?=[^>]*\bname="'.$field.'")[^>]*\bid="([^"]+)"#', $form, $input);

        expect($form)->toMatch('#<label\b[^>]*\bfor="'.preg_quote($input[1], '#').'"[^>]*>\s*'.preg_quote(trans("account.register.$field", [], 'es'), '#').'\s*</label>#');
    })->with([
        'name' => ['name', 'text', 'name'],
        'email' => ['email', 'email', 'username'],
        'password' => ['password', 'password', 'new-password'],
        'confirmation' => ['password_confirmation', 'password', 'new-password'],
    ]);

    it('tells how long the password has to be before the person gets it wrong', function () {
        expect(registerForm())->toContain(trans('account.register.password_hint', ['min' => 12], 'es'));
    });

    it('has the button and a way back to log in, in the language of the person', function (string $browser, string $locale) {
        expect(registerForm($browser))
            ->toMatch('#<button\b[^>]*type="submit"[^>]*>\s*'.preg_quote(trans('account.register.submit', [], $locale), '#').'\s*</button>#')
            ->toContain('href="'.route('login').'"');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);
});

describe('registering from it', function () {
    it('creates the account and leaves the person in the notice that asks them to verify the email', function () {
        submitRegisterForm()
            ->assertOk()
            ->assertSeeText('Ana Pérez')
            ->assertSeeText(trans('account.verify.title', [], 'es'))
            ->assertSeeText('ana@example.com');

        expect(User::where('email', 'ana@example.com')->exists())->toBeTrue();
        test()->assertAuthenticated();
    });

    it('does not impose a language on the new account, so the browser keeps deciding', function () {
        submitRegisterForm(browser: 'en');

        expect(User::first()->locale)->toBeNull();
    });

    it('shows each failure next to its field, in the language of the person', function (string $browser) {
        $response = submitRegisterForm(['email' => 'not-an-email', 'password' => 'short', 'password_confirmation' => 'other'], $browser);

        $html = $response->getContent();

        foreach (['email', 'password'] as $field) {
            expect($html)->toMatch('#<p id="'.$field.'-error"[^>]*role="alert"[^>]*>\s*\S#')
                ->and($html)->toMatch('#<input\b(?=[^>]*\bname="'.$field.'")(?=[^>]*\baria-invalid="true")(?=[^>]*\baria-describedby="[^"]*\b'.$field.'-error\b)[^>]*>#');
        }

        test()->assertGuest();
    })->with(['es', 'en']);

    it('writes the failures in the language being used and not in the other one', function () {
        $message = fn (string $browser) => test()->withHeaders(['Accept-Language' => $browser])->from('/register')
            ->post('/register', ['name' => 'Ana', 'email' => 'not-an-email', 'password' => 'a-long-password-9', 'password_confirmation' => 'a-long-password-9'])
            ->assertSessionHasErrors('email')
            ->baseResponse->getSession()->get('errors')->first('email');

        expect($message('es'))->not->toBe($message('en'));
    });

    it('keeps the name and the email that were typed, and never the passwords', function () {
        $html = submitRegisterForm(['email' => 'not-an-email', 'password' => 'secret-password-9', 'password_confirmation' => 'other-password-9'])->getContent();

        expect($html)->toContain('value="Ana Pérez"')
            ->and($html)->toContain('value="not-an-email"')
            ->and($html)->not->toContain('secret-password-9')
            ->and($html)->not->toContain('other-password-9');
    });

    it('says when the email is already taken, which is the decision of Phase 1, and creates nothing', function () {
        User::factory()->create(['email' => 'ana@example.com']);

        submitRegisterForm(followRedirects: false)->assertSessionHasErrors('email');

        expect(User::count())->toBe(1);
    });
});
