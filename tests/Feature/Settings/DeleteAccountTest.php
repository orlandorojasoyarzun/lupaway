<?php

use App\Models\Place;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * The last section of the settings of the account: delete it, knowing the current password and saying it twice, once with
 * the password and once with a box. The places that the person proposed stay, without an owner, as the privacy policy says.
 */
const DELETE_ACCOUNT_PASSWORD = 'a-long-and-unusual-password';

function deletableUser(array $attributes = []): User
{
    return User::factory()->create(array_merge(['name' => 'Ana Pérez', 'email' => 'ana@example.com', 'password' => DELETE_ACCOUNT_PASSWORD], $attributes));
}

function deleteSettingsHtml(?User $user = null, string $browser = 'es'): string
{
    return test()->actingAs($user ?? deletableUser())->withHeaders(['Accept-Language' => $browser])->get('/settings')->getContent();
}

function deleteForm(?User $user = null, string $browser = 'es'): string
{
    preg_match('#<form\b[^>]*action="'.preg_quote(route('settings.account.destroy'), '#').'".*?</form>#s', deleteSettingsHtml($user, $browser), $form);

    return $form[0] ?? '';
}

/**
 * @return array<string, string>
 */
function deletion(array $overrides = []): array
{
    return array_merge(['delete_password' => DELETE_ACCOUNT_PASSWORD, 'confirm_deletion' => '1'], $overrides);
}

/**
 * Sends the form as the person sees it: from the page of the settings, so a refusal comes back to it.
 */
function deleteAccount(User $user, array $data, string $browser = 'es'): TestResponse
{
    return test()->actingAs($user)->withHeaders(['Accept-Language' => $browser])->from(route('settings'))->delete(route('settings.account.destroy'), $data);
}

describe('where it is', function () {
    it('is sent with a DELETE to /settings/account', function () {
        expect(route('settings.account.destroy', absolute: false))->toBe('/settings/account');
    });

    it('is a form with a token that says DELETE, never a link', function () {
        $form = deleteForm();

        expect($form)->toMatch('/method="POST"/i')
            ->and($form)->toMatch('/name="_method"\s+value="DELETE"/')
            ->and($form)->toContain('name="_token"');
    });

    it('is the last section of the page, after the profile and the password', function () {
        $html = deleteSettingsHtml();

        expect(strpos($html, route('settings.account.destroy')))->toBeInt()
            ->and(strpos($html, route('settings.account.destroy')))->toBeGreaterThan(strpos($html, route('settings.password.update')))
            ->and(strpos($html, route('settings.password.update')))->toBeGreaterThan(strpos($html, route('settings.profile.update')));
    });

    it('has a title and a warning that it can not be undone, in their language', function (string $browser, string $locale) {
        $html = html_entity_decode(deleteSettingsHtml(null, $browser));

        expect($html)->toContain(trans('settings.delete.title', [], $locale))
            ->and($html)->toContain(trans('settings.delete.warning', [], $locale));
    })->with([['es', 'es'], ['en', 'en']]);

    it('asks for the current password and for a box, each with a label that points to it', function (string $browser, string $locale) {
        $form = html_entity_decode(deleteForm(null, $browser));

        expect($form)->toMatch('/<input[^>]*type="password"[^>]*name="delete_password"/')
            ->and($form)->toMatch('/<input[^>]*type="checkbox"[^>]*name="confirm_deletion"/')
            ->and($form)->toContain(trans('settings.delete.current_password', [], $locale))
            ->and($form)->toContain(trans('settings.delete.confirm', [], $locale));

        foreach (['delete_password', 'confirm_deletion'] as $field) {
            preg_match('/<input[^>]*name="'.$field.'"[^>]*id="([^"]+)"|<input[^>]*id="([^"]+)"[^>]*name="'.$field.'"/', $form, $found);
            $id = $found[1] ?: $found[2];

            expect($form)->toMatch('/<label[^>]*for="'.preg_quote($id, '/').'"/');
        }
    })->with([['es', 'es'], ['en', 'en']]);

    it('has the button, in their language', function (string $browser, string $locale) {
        expect(html_entity_decode(deleteForm(null, $browser)))->toContain(trans('settings.delete.submit', [], $locale));
    })->with([['es', 'es'], ['en', 'en']]);

    it('shares no id with the other forms, so each label points to one field only', function () {
        preg_match_all('/\bid="([^"]+)"/', deleteSettingsHtml(), $ids);

        expect($ids[1])->toBe(array_values(array_unique($ids[1])));
    });

    it('never gives the password back to the page, whatever happened', function () {
        $user = deletableUser();

        deleteAccount($user, deletion(['confirm_deletion' => '']));

        expect(deleteSettingsHtml($user))->not->toContain(DELETE_ACCOUNT_PASSWORD);
    });
});

describe('what happens when it is confirmed', function () {
    it('deletes the account, and the password stops opening it', function () {
        $user = deletableUser();

        deleteAccount($user, deletion())->assertSessionHasNoErrors();

        expect(User::find($user->id))->toBeNull()
            ->and(User::where('email', 'ana@example.com')->exists())->toBeFalse();
    });

    it('deletes only the account of the person who asked', function () {
        $other = deletableUser(['email' => 'other@example.com']);
        $user = deletableUser();

        deleteAccount($user, deletion(['id' => $other->id, 'email' => 'other@example.com']));

        expect(User::find($other->id))->not->toBeNull()
            ->and(User::find($user->id))->toBeNull();
    });

    it('leaves the places that the person proposed, published and without an owner', function () {
        $user = deletableUser();
        $approved = Place::factory()->approved()->ownedBy($user)->create(['name' => 'Los Coihues']);
        $pending = Place::factory()->ownedBy($user)->create(['name' => 'El Bosque']);

        deleteAccount($user, deletion());

        expect($approved->fresh())->not->toBeNull()
            ->and($approved->fresh()->user_id)->toBeNull()
            ->and($approved->fresh()->status->value)->toBe('approved')
            ->and($pending->fresh()->user_id)->toBeNull()
            ->and(Place::count())->toBe(2);
    });

    it('does not touch the places of other people', function () {
        $other = deletableUser(['email' => 'other@example.com']);
        $theirs = Place::factory()->approved()->ownedBy($other)->create();

        deleteAccount(deletableUser(), deletion());

        expect($theirs->fresh()->user_id)->toBe($other->id);
    });

    it('leaves the places that the person reviewed, without a reviewer', function () {
        $moderator = deletableUser(['role' => 'moderator']);
        $place = Place::factory()->approved()->create();
        $place->forceFill(['reviewed_by' => $moderator->id])->save();

        deleteAccount($moderator, deletion());

        expect($place->fresh())->not->toBeNull()
            ->and($place->fresh()->reviewed_by)->toBeNull();
    });

    it('deletes its sessions, which hold the address of the person', function () {
        $user = deletableUser();
        $other = deletableUser(['email' => 'other@example.com']);

        foreach ([[$user->id, 'mine-1'], [$user->id, 'mine-2'], [$other->id, 'theirs']] as [$owner, $id]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner, 'ip_address' => '203.0.113.9', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);
        }

        deleteAccount($user, deletion());

        expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
            ->and(DB::table('sessions')->where('id', 'theirs')->count())->toBe(1);
    });

    it('deletes the request for a new password that was waiting for its email, and no other', function () {
        $user = deletableUser();
        DB::table('password_reset_tokens')->insert([['email' => 'ana@example.com', 'token' => 'x', 'created_at' => now()], ['email' => 'other@example.com', 'token' => 'y', 'created_at' => now()]]);

        deleteAccount($user, deletion());

        expect(DB::table('password_reset_tokens')->where('email', 'ana@example.com')->count())->toBe(0)
            ->and(DB::table('password_reset_tokens')->where('email', 'other@example.com')->count())->toBe(1);
    });

    it('closes the session of the person, and a new request is a stranger', function () {
        $user = deletableUser();

        deleteAccount($user, deletion());

        test()->assertGuest();
        test()->get('/settings')->assertRedirect(route('login'));
    });

    it('forgets what the session held, so nothing of the person stays for whoever uses the browser next', function () {
        $user = deletableUser();

        test()->withSession(['something_of_theirs' => 'kept'])->actingAs($user)->from(route('settings'))
            ->delete(route('settings.account.destroy'), deletion())
            ->assertSessionMissing('something_of_theirs');
    });

    it('goes to the home page and says, in their language, that the account was deleted', function (string $browser, string $locale) {
        $response = deleteAccount(deletableUser(), deletion(), $browser);

        $response->assertRedirect('/');

        expect(html_entity_decode(test()->followRedirects($response)->getContent()))->toContain(trans('settings.delete.deleted', [], $locale));
    })->with([['es', 'es'], ['en', 'en']]);

    it('does not say it on the next visit', function () {
        $response = deleteAccount(deletableUser(), deletion());
        test()->followRedirects($response);

        expect(html_entity_decode(test()->get('/')->getContent()))->not->toContain(trans('settings.delete.deleted', [], 'es'));
    });

    it('is open to someone who has not verified the email, who may have written it wrong', function () {
        $user = User::factory()->unverified()->create(['password' => DELETE_ACCOUNT_PASSWORD]);

        deleteAccount($user, deletion())->assertSessionHasNoErrors();

        expect(User::find($user->id))->toBeNull();
    });
});

describe('what stops it', function () {
    it('refuses a wrong password, with the error on its field, and deletes nothing', function () {
        $user = deletableUser();

        deleteAccount($user, deletion(['delete_password' => 'not-the-password']))->assertSessionHasErrors('delete_password')->assertRedirect(route('settings'));

        expect(User::find($user->id))->not->toBeNull();
    });

    it('refuses an empty password, or one that is not text', function (mixed $password) {
        $user = deletableUser();

        deleteAccount($user, deletion(['delete_password' => $password]))->assertSessionHasErrors('delete_password');

        expect(User::find($user->id))->not->toBeNull();
    })->with(['empty' => [''], 'array' => [['a']], 'null' => [null]]);

    it('refuses to delete it when the box was not ticked, with the error on the box', function (mixed $box) {
        $user = deletableUser();

        deleteAccount($user, deletion(['confirm_deletion' => $box]))->assertSessionHasErrors('confirm_deletion');

        expect(User::find($user->id))->not->toBeNull();
    })->with(['empty' => [''], 'no' => ['0'], 'off' => ['off'], 'missing' => [null]]);

    it('keeps the session when it was refused', function () {
        $user = deletableUser();

        deleteAccount($user, deletion(['delete_password' => 'not-the-password']));

        test()->assertAuthenticatedAs($user);
    });

    it('does not delete the places when it was refused', function () {
        $user = deletableUser();
        $place = Place::factory()->approved()->ownedBy($user)->create();

        deleteAccount($user, deletion(['delete_password' => 'not-the-password']));

        expect($place->fresh()->user_id)->toBe($user->id);
    });

    it('names the fields as people do, in their language', function (string $browser, string $locale) {
        $user = deletableUser();

        $messages = deleteAccount($user, ['delete_password' => '', 'confirm_deletion' => ''], $browser)
            ->baseResponse->getSession()->get('errors')['default']['messages'];

        expect($messages['delete_password'][0])->toContain(trans('validation.attributes.delete_password', [], $locale))
            ->and($messages['confirm_deletion'][0])->toContain(trans('validation.attributes.confirm_deletion', [], $locale));
    })->with([['es', 'es'], ['en', 'en']]);

    it('shows the error next to its field, and not in the forms of the profile or the password', function () {
        $user = deletableUser();

        $html = test()->followRedirects(deleteAccount($user, deletion(['delete_password' => 'not-the-password'])))->getContent();
        preg_match('#<form\b[^>]*action="'.preg_quote(route('settings.password.update'), '#').'".*?</form>#s', $html, $passwordForm);

        expect($html)->toContain('id="delete_password-error"')
            ->and($passwordForm[0])->not->toContain('delete_password-error')
            ->and($passwordForm[0])->not->toContain(trans('validation.current_password', [], 'es'));
    });
});

describe('the last administrator', function () {
    it('can not delete the account when no other administrator is left, and is told why', function (string $browser, string $locale) {
        $admin = deletableUser(['role' => 'admin']);
        deletableUser(['email' => 'mod@example.com', 'role' => 'moderator']);

        $response = deleteAccount($admin, deletion(), $browser);

        expect($response->baseResponse->getSession()->get('errors')['default']['messages'])->toHaveKey('account')
            ->and(User::find($admin->id))->not->toBeNull()
            ->and(html_entity_decode(test()->followRedirects($response)->getContent()))->toContain(trans('settings.delete.last_admin', [], $locale));
    })->with([['es', 'es'], ['en', 'en']]);

    it('is not told that it is the last one when the password was wrong: that is for whoever knows it', function () {
        $admin = deletableUser(['role' => 'admin']);

        $messages = deleteAccount($admin, deletion(['delete_password' => 'not-the-password']))->baseResponse->getSession()->get('errors')['default']['messages'];

        expect($messages)->toHaveKey('delete_password')->and($messages)->not->toHaveKey('account');
    });

    it('can delete it when there is another administrator', function () {
        $admin = deletableUser(['role' => 'admin']);
        deletableUser(['email' => 'second@example.com', 'role' => 'admin']);

        deleteAccount($admin, deletion())->assertSessionHasNoErrors();

        expect(User::find($admin->id))->toBeNull();
    });

    it('lets a moderator or a person go, whoever else is left', function (string $role) {
        $user = deletableUser(['role' => $role]);

        deleteAccount($user, deletion())->assertSessionHasNoErrors();

        expect(User::find($user->id))->toBeNull();
    })->with(['moderator', 'user']);

    it('says nothing about it to the one who is not an administrator', function () {
        expect(html_entity_decode(deleteForm(deletableUser())))->not->toContain(trans('settings.delete.last_admin', [], 'es'));
    });
});

describe('who can send it', function () {
    it('is refused to someone who is not logged in', function () {
        test()->delete(route('settings.account.destroy'), deletion())->assertRedirect(route('login'));
    });

    it('is not answered to a GET', function () {
        test()->actingAs(deletableUser())->get('/settings/account')->assertStatus(405);
    });
});

describe('the limit of sends in a minute', function () {
    it('stops the sixth send of the same person, even when the earlier ones failed, so the password can not be guessed', function () {
        $user = deletableUser();

        foreach (range(1, 5) as $attempt) {
            deleteAccount($user, deletion(['delete_password' => "wrong-$attempt"]))->assertStatus(302);
        }

        deleteAccount($user, deletion())->assertStatus(429);

        expect(User::find($user->id))->not->toBeNull();
    });

    it('is shared with the profile and the password, so the three forms together can not be used to guess', function () {
        $user = deletableUser();

        foreach (range(1, 3) as $attempt) {
            deleteAccount($user, deletion(['delete_password' => "wrong-$attempt"]));
            test()->actingAs($user)->put(route('settings.profile.update'), ['name' => '', 'email' => 'ana@example.com']);
        }

        deleteAccount($user, deletion())->assertStatus(429);
    });

    it('does not stop other people', function () {
        $busy = deletableUser();

        foreach (range(1, 6) as $attempt) {
            deleteAccount($busy, deletion(['delete_password' => "wrong-$attempt"]));
        }

        deleteAccount(deletableUser(['email' => 'other@example.com']), deletion())->assertSessionHasNoErrors();
    });
});

describe('the texts of the deletion', function () {
    it('exist in every language, written for people', function (string $key) {
        foreach (['es', 'en'] as $locale) {
            expect(trans($key, [], $locale))->not->toBe($key);
        }

        expect(trans($key, [], 'es'))->not->toBe(trans($key, [], 'en'));
    })->with([
        'settings.delete.title', 'settings.delete.warning', 'settings.delete.current_password', 'settings.delete.confirm',
        'settings.delete.submit', 'settings.delete.deleted', 'settings.delete.last_admin',
        'validation.attributes.delete_password', 'validation.attributes.confirm_deletion',
    ]);

    it('say what stays: the places, without an owner', function (string $locale, string $pattern) {
        expect(trans('settings.delete.warning', [], $locale))->toMatch($pattern);
    })->with([['es', '/lugares/u'], ['en', '/places/']]);
});

describe('what the privacy policy says about it', function () {
    it('tells that the account is deleted in the settings, not that there is no button yet', function (string $locale, string $deletes) {
        $text = html_entity_decode(strip_tags(test()->withHeaders(['Accept-Language' => $locale])->get('/privacy')->getContent()));

        expect($text)->not->toMatch('/(todavía no hay un botón|no button in your account yet)/u')
            ->and($text)->toMatch($deletes);
    })->with([
        'Spanish' => ['es', '/(borrar|eliminar) tu cuenta[^.]*Ajustes|Ajustes[^.]*(borrar|eliminar) tu cuenta/u'],
        'English' => ['en', '/delete your account[^.]*Settings|Settings[^.]*delete your account/'],
    ]);
});
