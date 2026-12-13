<?php

use App\Models\User;
use Illuminate\Auth\Events\OtherDeviceLogout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/**
 * The password section of the settings of the account: change it knowing the current one, and close the other sessions.
 */
const KNOWN_PASSWORD = 'a-long-and-unusual-password';
const NEW_PASSWORD = 'a-brand-new-long-password-7';

function passwordUser(array $attributes = []): User
{
    return User::factory()->create(array_merge(['name' => 'Ana Pérez', 'email' => 'ana@example.com', 'password' => KNOWN_PASSWORD], $attributes));
}

/**
 * Nothing is known to be breached, unless the test says a password is: the tests never reach the network.
 */
function breachedPasswords(string ...$breached): void
{
    Http::fake(['api.pwnedpasswords.com/range/*' => function ($request) use ($breached) {
        $prefix = substr($request->url(), -5);

        $lines = collect($breached)
            ->map(fn (string $password) => strtoupper(sha1($password)))
            ->filter(fn (string $hash) => str_starts_with($hash, $prefix))
            ->map(fn (string $hash) => substr($hash, 5).':3000')
            ->implode("\n");

        return Http::response($lines);
    }]);
}

function passwordSettingsHtml(?User $user = null, string $browser = 'es'): string
{
    return test()->actingAs($user ?? passwordUser())->withHeaders(['Accept-Language' => $browser])->get('/settings')->getContent();
}

function passwordForm(?User $user = null, string $browser = 'es'): string
{
    preg_match('#<form\b[^>]*action="'.preg_quote(route('settings.password.update'), '#').'".*?</form>#s', passwordSettingsHtml($user, $browser), $form);

    return $form[0] ?? '';
}

/**
 * @return array<string, string>
 */
function passwordChange(array $overrides = []): array
{
    return array_merge(['old_password' => KNOWN_PASSWORD, 'new_password' => NEW_PASSWORD, 'new_password_confirmation' => NEW_PASSWORD], $overrides);
}

/**
 * Sends the form as the person sees it: from the page of the settings, so a refusal comes back to it.
 */
function updatePassword(User $user, array $data, string $browser = 'es', array $breached = []): TestResponse
{
    breachedPasswords(...$breached);

    return test()->actingAs($user)->withHeaders(['Accept-Language' => $browser])->from(route('settings'))->put(route('settings.password.update'), $data);
}

describe('where it is', function () {
    it('is saved with a PUT to /settings/password', function () {
        expect(route('settings.password.update', absolute: false))->toBe('/settings/password');

        test()->actingAs(passwordUser())->get('/settings/password')->assertStatus(405);
    });
});

describe('the form of the password', function () {
    it('is saved with a PUT and a token, never with a GET', function () {
        expect(passwordForm())
            ->toMatch('#^<form method="POST"[^>]*>(?:(?!</form>).)*name="_token"#s')
            ->toMatch('#<input\b(?=[^>]*\btype="hidden")(?=[^>]*\bname="_method")(?=[^>]*\bvalue="PUT")[^>]*>#');
    });

    it('has a title, in their language, after the profile', function (string $browser, string $locale) {
        expect(passwordSettingsHtml(browser: $browser))->toMatch('#<h2\b[^>]*>\s*'.preg_quote(e(trans('settings.profile.title', [], $locale)), '#').'\s*</h2>.*<h2\b[^>]*>\s*'.preg_quote(e(trans('settings.password.title', [], $locale)), '#').'\s*</h2>#s');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('asks for the current password, the new one and the new one again, each with a label that points to it', function (string $browser, string $locale) {
        $form = passwordForm(browser: $browser);

        foreach (['old_password' => 'current-password', 'new_password' => 'new-password', 'new_password_confirmation' => 'new-password'] as $field => $autocomplete) {
            expect($form)
                ->toMatch('#<input\b(?=[^>]*\btype="password")(?=[^>]*\bname="'.$field.'")(?=[^>]*\bid="'.$field.'")(?=[^>]*\bautocomplete="'.$autocomplete.'")(?=[^>]*\brequired\b)[^>]*>#')
                ->toMatch('#<label\b[^>]*\bfor="'.$field.'"[^>]*>\s*'.preg_quote(e(trans("settings.password.$field", [], $locale)), '#').'\s*</label>#');
        }
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('says how long the new password has to be, with the same text as the sign up', function (string $browser, string $locale) {
        expect(passwordForm(browser: $browser))
            ->toMatch('#<input\b(?=[^>]*\bname="new_password")(?=[^>]*\baria-describedby="new_password-hint")[^>]*>#')
            ->toMatch('#<p\b[^>]*\bid="new_password-hint"[^>]*>\s*'.preg_quote(e(trans('account.register.password_hint', ['min' => 12], $locale)), '#').'\s*</p>#');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('has the button, in their language', function (string $browser, string $locale) {
        expect(passwordForm(browser: $browser))->toMatch('#<button\b[^>]*type="submit"[^>]*>\s*'.preg_quote(e(trans('settings.password.submit', [], $locale)), '#').'\s*</button>#');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('shares no id with the form of the profile, so each label points to one field only', function () {
        preg_match_all('#\sid="([^"]+)"#', passwordSettingsHtml(), $ids);

        expect($ids[1])->toBe(array_values(array_unique($ids[1])));
    });

    it('never gives a password back to the page, whatever happened', function () {
        $html = test()->followRedirects(updatePassword(passwordUser(), passwordChange(['new_password' => 'secret-short', 'new_password_confirmation' => 'secret-other', 'old_password' => 'secret-old-1'])))->getContent();

        expect($html)->not->toContain('secret-short')->not->toContain('secret-other')->not->toContain('secret-old-1');
    });

    it('shows the error next to its field, and not in the form of the profile', function () {
        $html = test()->followRedirects(updatePassword(passwordUser(), passwordChange(['old_password' => 'not-the-password'])))->getContent();

        expect($html)->toContain('id="old_password-error"')->not->toContain('id="current_password-error"')->not->toContain('id="email-error"');
    });
});

describe('a good change', function () {
    it('saves the new password, and the old one stops working', function () {
        $user = passwordUser();

        updatePassword($user, passwordChange())->assertSessionHasNoErrors()->assertRedirect(route('settings'));

        $saved = $user->fresh();

        expect(Hash::check(NEW_PASSWORD, $saved->password))->toBeTrue()
            ->and(Hash::check(KNOWN_PASSWORD, $saved->password))->toBeFalse();
    });

    it('lets the person log in with the new password', function () {
        $user = passwordUser();

        updatePassword($user, passwordChange());

        test()->post('/logout');

        test()->post('/login', ['email' => 'ana@example.com', 'password' => NEW_PASSWORD])->assertRedirect()->assertSessionHasNoErrors();

        expect(auth()->check())->toBeTrue();
    });

    it('changes nothing else of the account', function () {
        $user = passwordUser();

        updatePassword($user, passwordChange(['name' => 'Hacked', 'email' => 'hacked@example.com', 'role' => 'admin']));

        $saved = $user->fresh();

        expect($saved->name)->toBe('Ana Pérez')
            ->and($saved->email)->toBe('ana@example.com')
            ->and($saved->email_verified_at)->not->toBeNull()
            ->and($saved->role->value)->toBe('user');
    });

    it('says that it was saved, in their language, once', function (string $browser, string $locale) {
        $user = passwordUser();

        test()->followRedirects(updatePassword($user, passwordChange(), $browser))->assertSeeText(trans('settings.password.saved', [], $locale));

        test()->actingAs($user->fresh())->withHeaders(['Accept-Language' => $browser])->get('/settings')->assertDontSeeText(trans('settings.password.saved', [], $locale));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('says it in the section of the password and not in the one of the profile', function () {
        $page = test()->followRedirects(updatePassword(passwordUser(), passwordChange(), 'en'));

        $page->assertSeeText(trans('settings.password.saved', [], 'en'))
            ->assertDontSeeText(trans('settings.profile.saved', [], 'en'));
    });

    it('does not say that it was saved when nothing was sent', function () {
        test()->actingAs(passwordUser())->withHeaders(['Accept-Language' => 'en'])->get('/settings')->assertDontSeeText(trans('settings.password.saved', [], 'en'));
    });

    it('accepts a password of exactly 12 characters', function () {
        $user = passwordUser();

        updatePassword($user, passwordChange(['new_password' => 'twelve-chars', 'new_password_confirmation' => 'twelve-chars']))->assertSessionHasNoErrors();

        expect(Hash::check('twelve-chars', $user->fresh()->password))->toBeTrue();
    });

    it('is open to someone who has not verified the email', function () {
        $user = passwordUser(['email_verified_at' => null]);

        updatePassword($user, passwordChange())->assertSessionHasNoErrors();

        expect(Hash::check(NEW_PASSWORD, $user->fresh()->password))->toBeTrue();
    });
});

describe('the other sessions', function () {
    it('keeps the session where the password was changed', function () {
        $user = passwordUser();
        $oldHash = $user->getAuthPassword();

        test()->withSession(['password_hash_web' => $oldHash]);

        updatePassword($user, passwordChange())->assertSessionHasNoErrors();

        test()->get('/my-places')->assertOk();
    });

    it('closes the ones that were open with the old password', function () {
        $user = passwordUser();
        $oldHash = $user->getAuthPassword();

        updatePassword($user, passwordChange())->assertSessionHasNoErrors();

        // Another device: its session carries what the password was when it logged in.
        test()->flushSession();

        test()->withSession(['password_hash_web' => $oldHash])->actingAs($user->fresh())->get('/my-places')->assertRedirect(route('login'));
    });

    it('tells the framework that the other devices were closed, which also renews the cookie of a person who asked to be remembered', function () {
        Event::fake([OtherDeviceLogout::class]);

        updatePassword(passwordUser(), passwordChange())->assertSessionHasNoErrors();

        Event::assertDispatched(OtherDeviceLogout::class);
    });

    it('does not tell it when the change was refused', function () {
        Event::fake([OtherDeviceLogout::class]);

        updatePassword(passwordUser(), passwordChange(['old_password' => 'not-the-password']));

        Event::assertNotDispatched(OtherDeviceLogout::class);
    });

    it('does not close the other sessions when the change was refused', function () {
        $user = passwordUser();
        $hash = $user->getAuthPassword();

        updatePassword($user, passwordChange(['old_password' => 'not-the-password']))->assertSessionHasErrors('old_password');

        test()->flushSession();

        test()->withSession(['password_hash_web' => $hash])->actingAs($user->fresh())->get('/my-places')->assertOk();
    });
});

describe('a bad change', function () {
    it('is refused with the error on the field that failed, and nothing is saved', function (string $field, array $changes) {
        $user = passwordUser();

        updatePassword($user, passwordChange($changes))->assertSessionHasErrors($field)->assertRedirect(route('settings'));

        expect(Hash::check(KNOWN_PASSWORD, $user->fresh()->password))->toBeTrue();
    })->with([
        'no current password' => ['old_password', ['old_password' => '']],
        'a wrong current password' => ['old_password', ['old_password' => 'not-the-password']],
        'no new password' => ['new_password', ['new_password' => '', 'new_password_confirmation' => '']],
        'a new password of 11 characters' => ['new_password', ['new_password' => 'eleven-char', 'new_password_confirmation' => 'eleven-char']],
        'a new password that is not repeated the same' => ['new_password', ['new_password_confirmation' => 'something-else-entirely']],
        'a new password without the repetition' => ['new_password', ['new_password_confirmation' => '']],
        'the same password as the current one' => ['new_password', ['new_password' => KNOWN_PASSWORD, 'new_password_confirmation' => KNOWN_PASSWORD]],
    ]);

    it('is refused when the fields come as something else than text', function (string $field) {
        $user = passwordUser();

        updatePassword($user, passwordChange([$field => ['x']]))->assertSessionHasErrors();

        expect(Hash::check(KNOWN_PASSWORD, $user->fresh()->password))->toBeTrue();
    })->with(['old_password', 'new_password', 'new_password_confirmation']);

    it('is refused when the new password is not sent at all', function () {
        $user = passwordUser();

        updatePassword($user, ['old_password' => KNOWN_PASSWORD])->assertSessionHasErrors('new_password');

        expect(Hash::check(KNOWN_PASSWORD, $user->fresh()->password))->toBeTrue();
    });

    it('is refused when the new password is known to be in a data leak', function () {
        $user = passwordUser();

        updatePassword($user, passwordChange(['new_password' => 'password1234', 'new_password_confirmation' => 'password1234']), breached: ['password1234'])
            ->assertSessionHasErrors('new_password');

        expect(Hash::check(KNOWN_PASSWORD, $user->fresh()->password))->toBeTrue();
    });

    it('names the fields as people do, in their language', function (string $browser, string $locale) {
        $messages = updatePassword(passwordUser(), ['old_password' => '', 'new_password' => '', 'new_password_confirmation' => ''], $browser)
            ->baseResponse->getSession()->get('errors')['default']['messages'];

        expect($messages['old_password'][0])->toContain(trans('validation.attributes.old_password', [], $locale))
            ->and($messages['new_password'][0])->toContain(trans('validation.attributes.new_password', [], $locale));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('says that the repetition does not match, in their language', function (string $browser, string $locale) {
        updatePassword(passwordUser(), passwordChange(['new_password_confirmation' => 'something-else-entirely']), $browser)
            ->assertSessionHasErrors(['new_password' => trans('validation.confirmed', ['attribute' => trans('validation.attributes.new_password', [], $locale)], $locale)]);
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);
});

describe('who can save', function () {
    it('is refused to someone who is not logged in', function () {
        test()->put(route('settings.password.update'), passwordChange())->assertRedirect(route('login'));
    });

    it('only changes the account of the person who is logged in', function () {
        $other = passwordUser(['email' => 'other@example.com']);
        $user = passwordUser();

        updatePassword($user, passwordChange(['id' => $other->id, 'email' => 'other@example.com']));

        expect(Hash::check(KNOWN_PASSWORD, $other->fresh()->password))->toBeTrue()
            ->and(Hash::check(NEW_PASSWORD, $user->fresh()->password))->toBeTrue();
    });
});

describe('the limit of sends in a minute', function () {
    it('stops the sixth send of the same person, even when the earlier ones failed, so the password can not be guessed', function () {
        $user = passwordUser();

        foreach (range(1, 5) as $attempt) {
            updatePassword($user, passwordChange(['old_password' => "wrong-$attempt"]))->assertStatus(302);
        }

        updatePassword($user, passwordChange())->assertStatus(429);

        expect(Hash::check(KNOWN_PASSWORD, $user->fresh()->password))->toBeTrue();
    });

    it('is shared with the profile, so the two forms together can not be used to guess', function () {
        $user = passwordUser();

        foreach (range(1, 3) as $attempt) {
            updatePassword($user, passwordChange(['old_password' => "wrong-$attempt"]));
            test()->actingAs($user)->put(route('settings.profile.update'), ['name' => '', 'email' => 'ana@example.com']);
        }

        updatePassword($user, passwordChange())->assertStatus(429);
    });

    it('does not stop other people', function () {
        $busy = passwordUser();

        foreach (range(1, 6) as $attempt) {
            updatePassword($busy, passwordChange(['old_password' => "wrong-$attempt"]));
        }

        updatePassword(passwordUser(['email' => 'other@example.com']), passwordChange())->assertSessionHasNoErrors();
    });
});

describe('the texts of the password', function () {
    it('exist in every language, written for people', function (string $key) {
        foreach (['es', 'en'] as $locale) {
            expect(trans($key, [], $locale))->not->toBe($key);
        }

        expect(trans($key, [], 'es'))->not->toBe(trans($key, [], 'en'));
    })->with([
        'settings.password.title', 'settings.password.old_password', 'settings.password.new_password',
        'settings.password.new_password_confirmation', 'settings.password.submit', 'settings.password.saved',
        'validation.attributes.old_password', 'validation.attributes.new_password', 'validation.attributes.new_password_confirmation',
    ]);
});
