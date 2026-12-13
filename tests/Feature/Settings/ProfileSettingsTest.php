<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

/**
 * The profile section of the settings of the account: the name and the email of the person.
 */
function profileUser(array $attributes = []): User
{
    return User::factory()->create(array_merge([
        'name' => 'Ana Pérez',
        'email' => 'ana@example.com',
        'password' => 'a-long-and-unusual-password',
    ], $attributes));
}

function settingsPage(?User $user = null, string $browser = 'es'): TestResponse
{
    return test()->actingAs($user ?? profileUser())->withHeaders(['Accept-Language' => $browser])->get('/settings');
}

function settingsMain(?User $user = null, string $browser = 'es'): string
{
    preg_match('#<main.*?</main>#s', settingsPage($user, $browser)->getContent(), $main);

    return $main[0] ?? '';
}

/**
 * The form of the profile, as the HTML of that form only.
 */
function profileForm(?User $user = null, string $browser = 'es'): string
{
    preg_match('#<form\b[^>]*action="'.preg_quote(route('settings.profile.update'), '#').'".*?</form>#s', settingsMain($user, $browser), $form);

    return $form[0] ?? '';
}

/**
 * @return array<string, string>
 */
function profileChange(array $overrides = []): array
{
    return array_merge(['name' => 'Ana María Pérez', 'email' => 'ana@example.com'], $overrides);
}

/**
 * Sends the form as the person sees it: from the page of the settings, so a refusal comes back to it.
 */
function updateProfile(User $user, array $data, string $browser = 'es'): TestResponse
{
    return test()->actingAs($user)->withHeaders(['Accept-Language' => $browser])->from(route('settings'))->put(route('settings.profile.update'), $data);
}

describe('where it is', function () {
    it('is at /settings, and the profile is saved with a PUT to /settings/profile', function () {
        expect(route('settings', absolute: false))->toBe('/settings')
            ->and(route('settings.profile.update', absolute: false))->toBe('/settings/profile');

        test()->actingAs(profileUser())->get('/settings/profile')->assertStatus(405);
    });

    it('is the only way to change the profile: the generic ones of the package are not there', function (string $uri) {
        test()->actingAs(profileUser())->put($uri, profileChange())->assertNotFound();
    })->with(['/user/profile-information', '/user/password']);
});

describe('who can open it', function () {
    it('sends someone who is not logged in to the log in screen', function () {
        test()->get('/settings')->assertRedirect(route('login'));
    });

    it('opens for someone who has not verified the email, so a mistake in it can be mended', function () {
        settingsPage(profileUser(['email_verified_at' => null]))->assertOk();
    });

    it('opens for someone with a verified email, in their language', function (string $browser, string $locale) {
        settingsPage(browser: $browser)
            ->assertOk()
            ->assertSee('<html lang="'.$locale.'"', false)
            ->assertSee('<h1', false)
            ->assertSeeText(trans('settings.title', [], $locale));
    })->with([
        'Spanish browser' => ['es-CL,es;q=0.9', 'es'],
        'English browser' => ['en-US,en;q=0.9', 'en'],
    ]);
});

describe('the menu of the account', function () {
    it('has the link to the settings, after the other pages, in their language', function (string $locale) {
        $this_ = test()->actingAs(profileUser())->withHeaders(['Accept-Language' => $locale])->get('/my-places');

        preg_match('#<details\b[^>]*\bid="account-menu".*?</details>#s', $this_->getContent(), $menu);

        expect($menu[0])->toMatch('#href="'.preg_quote(route('places.create'), '#').'".*<a\b[^>]*\bhref="'.preg_quote(route('settings'), '#').'"[^>]*>\s*'.preg_quote(e(trans('layout.settings', [], $locale)), '#').'\s*</a>#s');
    })->with(['es', 'en']);

    it('marks the page where the person is', function () {
        preg_match('#<a\b(?=[^>]*\bhref="'.preg_quote(route('settings'), '#').'")[^>]*>#', settingsPage()->getContent(), $link);

        expect($link[0])->toContain('aria-current="page"');
    });
});

describe('the form of the profile', function () {
    it('is saved with a PUT and a token, never with a GET', function () {
        expect(profileForm())
            ->toMatch('#^<form method="POST"[^>]*>(?:(?!</form>).)*name="_token"#s')
            ->toMatch('#<input\b(?=[^>]*\btype="hidden")(?=[^>]*\bname="_method")(?=[^>]*\bvalue="PUT")[^>]*>#');
    });

    it('has a title, in their language', function (string $browser, string $locale) {
        expect(settingsMain(browser: $browser))->toMatch('#<h2\b[^>]*>\s*'.preg_quote(e(trans('settings.profile.title', [], $locale)), '#').'\s*</h2>#');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('comes with the name and the email of the person, each with a label that points to it', function (string $browser, string $locale) {
        $form = profileForm(browser: $browser);

        expect($form)
            ->toMatch('#<input\b(?=[^>]*\btype="text")(?=[^>]*\bname="name")(?=[^>]*\bid="name")(?=[^>]*\bvalue="Ana Pérez")(?=[^>]*\bmaxlength="255")(?=[^>]*\bautocomplete="name")(?=[^>]*\brequired\b)[^>]*>#')
            ->toMatch('#<input\b(?=[^>]*\btype="email")(?=[^>]*\bname="email")(?=[^>]*\bid="email")(?=[^>]*\bvalue="ana@example.com")(?=[^>]*\bmaxlength="255")(?=[^>]*\bautocomplete="email")(?=[^>]*\brequired\b)[^>]*>#')
            ->toMatch('#<label\b[^>]*\bfor="name"[^>]*>\s*'.preg_quote(e(trans('settings.profile.name', [], $locale)), '#').'\s*</label>#')
            ->toMatch('#<label\b[^>]*\bfor="email"[^>]*>\s*'.preg_quote(e(trans('settings.profile.email', [], $locale)), '#').'\s*</label>#');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('writes the name and the email escaped, never as code', function () {
        $form = profileForm(profileUser(['name' => '"><script>alert(1)</script>']));

        expect($form)->not->toContain('<script>alert(1)</script>')->toContain(e('"><script>alert(1)</script>'));
    });

    it('asks for the current password, which is needed to change the email, and says so', function (string $browser, string $locale) {
        $form = profileForm(browser: $browser);

        expect($form)
            ->toMatch('#<input\b(?=[^>]*\btype="password")(?=[^>]*\bname="current_password")(?=[^>]*\bid="current_password")(?=[^>]*\bautocomplete="current-password")(?=[^>]*\baria-describedby="current_password-hint")[^>]*>#')
            ->toMatch('#<label\b[^>]*\bfor="current_password"[^>]*>\s*'.preg_quote(e(trans('settings.profile.current_password', [], $locale)), '#').'\s*</label>#')
            ->toMatch('#<p\b[^>]*\bid="current_password-hint"[^>]*>\s*'.preg_quote(e(trans('settings.profile.current_password_hint', [], $locale)), '#').'\s*</p>#');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('does not make the current password required, because the name can be changed without it', function () {
        expect(profileForm())->not->toMatch('#<input\b(?=[^>]*\bname="current_password")(?=[^>]*\brequired\b)[^>]*>#');
    });

    it('has the button, in their language', function (string $browser, string $locale) {
        expect(profileForm(browser: $browser))->toMatch('#<button\b[^>]*type="submit"[^>]*>\s*'.preg_quote(e(trans('settings.profile.submit', [], $locale)), '#').'\s*</button>#');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('does not offer a role, a verification or a password to set, which the person must not choose here', function () {
        expect(profileForm())->not->toMatch('#name="(?:role|email_verified_at|password|locale|theme)"#');
    });

    it('gives back what the person wrote, with the error next to its field, and never the password', function () {
        $user = profileUser();

        $page = test()->followRedirects(updateProfile($user, profileChange(['name' => 'Nuevo nombre', 'email' => 'not-an-email', 'current_password' => 'secret-value-123'])));

        $page->assertSee('value="Nuevo nombre"', false)->assertSee('value="not-an-email"', false)->assertSee('id="email-error"', false)->assertDontSee('secret-value-123', false);
    });
});

describe('the notice of an email that is not verified', function () {
    it('is shown to someone who has not verified it, with the address and a button to send the link again', function (string $browser, string $locale) {
        $user = profileUser(['email_verified_at' => null]);
        $main = settingsMain($user, $browser);

        expect($main)->toContain(e(trans('settings.profile.unverified', ['email' => 'ana@example.com'], $locale)))
            ->and($main)->toMatch('#<form\b[^>]*action="'.preg_quote(route('verification.send'), '#').'"[^>]*>(?:(?!</form>).)*name="_token"(?:(?!</form>).)*<button\b[^>]*type="submit"[^>]*>\s*'.preg_quote(e(trans('settings.profile.resend', [], $locale)), '#').'\s*</button>#s');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('says that the link was sent again, in their language, after pressing the button', function (string $browser, string $locale) {
        Notification::fake();
        $user = profileUser(['email_verified_at' => null]);

        $page = test()->actingAs($user)->withHeaders(['Accept-Language' => $browser])->from(route('settings'))->followingRedirects()->post(route('verification.send'));

        $page->assertSeeText(trans('account.verify.sent', [], $locale));

        Notification::assertSentTo($user, VerifyEmail::class);
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('does not say so when nothing was sent', function () {
        settingsPage(profileUser(['email_verified_at' => null]))->assertDontSeeText(trans('account.verify.sent', [], 'es'));
    });

    it('is not shown to someone who has verified it', function () {
        $main = settingsMain();

        expect($main)->not->toContain(e(trans('settings.profile.unverified', ['email' => 'ana@example.com'], 'es')))->not->toContain(route('verification.send'));
    });
});

describe('a good change of the name', function () {
    it('is saved without the password, and the email stays verified without any email being sent', function () {
        Notification::fake();
        $user = profileUser();

        updateProfile($user, profileChange(['name' => 'Ana María Pérez']))->assertSessionHasNoErrors()->assertRedirect(route('settings'));

        $saved = $user->fresh();

        expect($saved->name)->toBe('Ana María Pérez')
            ->and($saved->email)->toBe('ana@example.com')
            ->and($saved->email_verified_at)->not->toBeNull();

        Notification::assertNothingSent();
    });

    it('says that it was saved, in their language, once', function (string $browser, string $locale) {
        $user = profileUser();

        test()->followRedirects(updateProfile($user, profileChange(), $browser))->assertSeeText(trans('settings.profile.saved', [], $locale));

        settingsPage($user, $browser)->assertDontSeeText(trans('settings.profile.saved', [], $locale));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('says it in the section of the profile and not in the one of the password', function () {
        test()->followRedirects(updateProfile(profileUser(), profileChange(), 'en'))->assertDontSeeText(trans('settings.password.saved', [], 'en'));
    });

    it('does not say that it was saved when nothing was sent', function () {
        settingsPage(browser: 'en')->assertDontSeeText(trans('settings.profile.saved', [], 'en'));
    });

    it('ignores the role, the verification and the password that could come with the request', function () {
        $user = profileUser();
        $hash = $user->password;

        updateProfile($user, profileChange(['role' => 'admin', 'email_verified_at' => null, 'password' => 'another-long-password', 'locale' => 'en']));

        $saved = $user->fresh();

        expect($saved->role->value)->toBe('user')
            ->and($saved->email_verified_at)->not->toBeNull()
            ->and($saved->password)->toBe($hash)
            ->and($saved->locale)->toBeNull();
    });
});

describe('a good change of the email', function () {
    it('is saved with the current password, goes back to unverified and sends the link to the new address', function () {
        Notification::fake();
        $user = profileUser();

        updateProfile($user, profileChange(['email' => 'ana.nueva@example.com', 'current_password' => 'a-long-and-unusual-password']))->assertSessionHasNoErrors();

        $saved = $user->fresh();

        expect($saved->email)->toBe('ana.nueva@example.com')
            ->and($saved->email_verified_at)->toBeNull();

        Notification::assertSentTo($saved, VerifyEmail::class);
        Notification::assertCount(1);
    });

    it('says to look in the new email, in their language', function (string $browser, string $locale) {
        $user = profileUser();

        test()->followRedirects(updateProfile($user, profileChange(['email' => 'ana.nueva@example.com', 'current_password' => 'a-long-and-unusual-password']), $browser))
            ->assertSeeText(trans('settings.profile.saved_email', ['email' => 'ana.nueva@example.com'], $locale));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('takes away what needs a verified email until the new one is confirmed, but keeps the settings', function () {
        $user = profileUser();

        updateProfile($user, profileChange(['email' => 'ana.nueva@example.com', 'current_password' => 'a-long-and-unusual-password']));

        test()->actingAs($user->fresh())->get('/places/create')->assertRedirect(route('verification.notice'));
        test()->actingAs($user->fresh())->get('/settings')->assertOk();
    });

    it('is refused without the current password, and nothing is saved, not even the name', function (array $extra) {
        Notification::fake();
        $user = profileUser();

        updateProfile($user, profileChange(['name' => 'Another name', 'email' => 'ana.nueva@example.com', ...$extra]))->assertSessionHasErrors('current_password');

        $saved = $user->fresh();

        expect($saved->email)->toBe('ana@example.com')
            ->and($saved->name)->toBe('Ana Pérez')
            ->and($saved->email_verified_at)->not->toBeNull();

        Notification::assertNothingSent();
    })->with([
        'no password' => [[]],
        'an empty password' => [['current_password' => '']],
        'a wrong password' => [['current_password' => 'not-the-password']],
    ]);

    it('says what is wrong with the password, in their language', function (string $browser, string $locale) {
        updateProfile(profileUser(), profileChange(['email' => 'ana.nueva@example.com', 'current_password' => 'not-the-password']), $browser)
            ->assertSessionHasErrors(['current_password' => trans('validation.current_password', [], $locale)]);

        // Another person is another session: one session keeps the password of the person who opened it.
        test()->flushSession();

        updateProfile(profileUser(['email' => 'other@example.com']), profileChange(['email' => 'ana.nueva@example.com']), $browser)
            ->assertSessionHasErrors(['current_password' => trans('validation.required', ['attribute' => trans('validation.attributes.current_password', [], $locale)], $locale)]);
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('does not take the same email as another account', function () {
        Notification::fake();
        profileUser(['email' => 'taken@example.com', 'name' => 'Someone else']);
        $user = profileUser();

        updateProfile($user, profileChange(['email' => 'taken@example.com', 'current_password' => 'a-long-and-unusual-password']))->assertSessionHasErrors('email');

        expect($user->fresh()->email)->toBe('ana@example.com');

        Notification::assertNothingSent();
    });

    it('keeps the password hashed and the same after changing the email', function () {
        $user = profileUser();

        updateProfile($user, profileChange(['email' => 'ana.nueva@example.com', 'current_password' => 'a-long-and-unusual-password']));

        expect(Hash::check('a-long-and-unusual-password', $user->fresh()->password))->toBeTrue();
    });
});

describe('a bad change', function () {
    it('is refused with the error on the field that failed, and nothing is saved', function (string $field, array $changes) {
        $user = profileUser();

        updateProfile($user, profileChange($changes))->assertSessionHasErrors($field)->assertRedirect(route('settings'));

        expect($user->fresh()->name)->toBe('Ana Pérez')->and($user->fresh()->email)->toBe('ana@example.com');
    })->with([
        'no name' => ['name', ['name' => '']],
        'a name of 256 characters' => ['name', ['name' => str_repeat('n', 256)]],
        'no email' => ['email', ['email' => '']],
        'an email that is not one' => ['email', ['email' => 'ana-at-example']],
        'an email of 256 characters' => ['email', ['email' => str_repeat('a', 244).'@example.com']],
    ]);

    // 254 is the longest address that can be valid, so the rule "email" already keeps it inside the column of 255.
    it('is refused with an email of 256 characters that is well formed, and accepts one of 254', function () {
        $address = fn (int $last) => str_repeat('a', 64).'@'.implode('.', [str_repeat('b', 50), str_repeat('b', 50), str_repeat('b', 50), str_repeat('b', $last), 'com']);
        $tooLong = $address(34);
        $longest = $address(32);

        expect(strlen($tooLong))->toBe(256)->and(strlen($longest))->toBe(254);

        $user = profileUser();

        updateProfile($user, profileChange(['email' => $tooLong, 'current_password' => 'a-long-and-unusual-password']))->assertSessionHasErrors('email');

        expect($user->fresh()->email)->toBe('ana@example.com');

        updateProfile($user, profileChange(['email' => $longest, 'current_password' => 'a-long-and-unusual-password']))->assertSessionHasNoErrors();

        expect($user->fresh()->email)->toBe($longest);
    });

    it('is refused when the fields come as something else than text', function (string $field) {
        updateProfile(profileUser(), profileChange([$field => ['x']]))->assertSessionHasErrors($field);
    })->with(['name', 'email']);

    it('is refused, and does not break, when the current password comes as something else than text', function () {
        $user = profileUser();

        updateProfile($user, profileChange(['email' => 'ana.nueva@example.com', 'current_password' => ['x']]))->assertSessionHasErrors('current_password');

        expect($user->fresh()->email)->toBe('ana@example.com');
    });

    it('accepts the longest name that the form allows', function () {
        $user = profileUser();

        updateProfile($user, profileChange(['name' => str_repeat('n', 255)]))->assertSessionHasNoErrors();

        expect($user->fresh()->name)->toBe(str_repeat('n', 255));
    });

    it('does not count the own email as taken', function () {
        updateProfile(profileUser(), profileChange(['email' => 'ana@example.com']))->assertSessionHasNoErrors();
    });
});

describe('who can save', function () {
    it('is refused to someone who is not logged in', function () {
        test()->put(route('settings.profile.update'), profileChange())->assertRedirect(route('login'));
    });

    it('is open to someone who has not verified the email', function () {
        $user = profileUser(['email_verified_at' => null]);

        updateProfile($user, profileChange(['name' => 'Ana María']))->assertSessionHasNoErrors();

        expect($user->fresh()->name)->toBe('Ana María');
    });

    it('only changes the account of the person who is logged in', function () {
        $other = profileUser(['email' => 'other@example.com', 'name' => 'Other person']);
        $user = profileUser();

        updateProfile($user, profileChange(['name' => 'Ana María', 'id' => $other->id, 'user_id' => $other->id]));

        expect($other->fresh()->name)->toBe('Other person');
    });
});

describe('the limit of sends in a minute', function () {
    it('stops the sixth send of the same person, even when the earlier ones failed, so the password can not be guessed', function () {
        $user = profileUser();

        foreach (range(1, 5) as $attempt) {
            updateProfile($user, profileChange(['email' => 'ana.nueva@example.com', 'current_password' => "wrong-$attempt"]))->assertStatus(302);
        }

        updateProfile($user, profileChange(['email' => 'ana.nueva@example.com', 'current_password' => 'a-long-and-unusual-password']))->assertStatus(429);

        expect($user->fresh()->email)->toBe('ana@example.com');
    });

    it('does not stop other people', function () {
        $busy = profileUser();

        foreach (range(1, 6) as $attempt) {
            updateProfile($busy, profileChange(['name' => '']));
        }

        updateProfile(profileUser(['email' => 'other@example.com']), profileChange(['email' => 'other@example.com', 'name' => 'Ana María']))->assertSessionHasNoErrors();
    });
});

describe('the texts of the settings', function () {
    it('exist in every language, written for people', function (string $key) {
        foreach (['es', 'en'] as $locale) {
            expect(trans($key, [], $locale))->not->toBe($key);
        }

        expect(trans($key, ['email' => 'x@example.com'], 'es'))->not->toBe(trans($key, ['email' => 'x@example.com'], 'en'));
    })->with([
        'settings.title',
        'settings.profile.title', 'settings.profile.name', 'settings.profile.email', 'settings.profile.current_password',
        'settings.profile.current_password_hint', 'settings.profile.submit', 'settings.profile.saved', 'settings.profile.saved_email',
        'settings.profile.unverified', 'settings.profile.resend',
        'layout.settings', 'validation.attributes.current_password',
    ]);
});
