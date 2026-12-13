<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;

/**
 * An administrator looks at a person and changes what they can do.
 */
function roleBoss(string $name = 'Ada Administradora'): User
{
    return User::factory()->create(['role' => 'admin', 'name' => $name]);
}

function rolePerson(string $role = 'user', array $attributes = []): User
{
    return User::factory()->create(array_merge(['role' => $role, 'name' => 'Ana Pérez', 'email' => 'ana@example.com'], $attributes));
}

function changeRole(User $person, mixed $role, ?User $by = null, string $browser = 'es', array $extra = []): TestResponse
{
    return test()->actingAs($by ?? roleBoss())->withHeaders(['Accept-Language' => $browser])
        ->from(route('admin.users.show', $person))->put(route('admin.users.role', $person), ['role' => $role] + $extra);
}

function personMain(User $person, ?User $by = null, string $browser = 'es'): string
{
    $html = test()->actingAs($by ?? roleBoss())->withHeaders(['Accept-Language' => $browser])->get(route('admin.users.show', $person))->getContent();
    preg_match('#<main.*?</main>#s', $html, $main);

    return $main[0] ?? '';
}

describe('where they are', function () {
    it('are /admin/users/{id} to look and a PUT to /admin/users/{id}/role to change, never a GET', function () {
        $person = rolePerson();

        expect(route('admin.users.show', $person, absolute: false))->toBe("/admin/users/{$person->id}")
            ->and(route('admin.users.role', $person, absolute: false))->toBe("/admin/users/{$person->id}/role");

        test()->actingAs(roleBoss())->get("/admin/users/{$person->id}/role")->assertStatus(405);
    });

    it('are not found when the person does not exist', function () {
        test()->actingAs(roleBoss());

        test()->get('/admin/users/999999')->assertNotFound();
        test()->put('/admin/users/999999/role', ['role' => 'moderator'])->assertNotFound();
    });
});

describe('who can use them', function () {
    it('are refused to someone who is not logged in, and nothing changes', function () {
        $person = rolePerson();

        test()->get(route('admin.users.show', $person))->assertRedirect(route('login'));
        test()->put(route('admin.users.role', $person), ['role' => 'admin'])->assertRedirect(route('login'));

        expect($person->fresh()->role)->toBe(UserRole::User);
    });

    it('are refused to an administrator who has not verified the email, and nothing changes', function () {
        $person = rolePerson();
        $unverified = User::factory()->unverified()->create(['role' => 'admin']);

        test()->actingAs($unverified)->get(route('admin.users.show', $person))->assertRedirect(route('verification.notice'));
        test()->actingAs($unverified)->put(route('admin.users.role', $person), ['role' => 'admin'])->assertRedirect(route('verification.notice'));

        expect($person->fresh()->role)->toBe(UserRole::User);
    });

    it('are forbidden for a moderator and for a regular user, even about themselves, and nothing changes', function (string $role) {
        $actor = rolePerson($role, ['email' => 'actor@example.com']);
        $person = rolePerson('user', ['email' => 'other@example.com']);

        foreach ([$person, $actor] as $target) {
            test()->actingAs($actor)->get(route('admin.users.show', $target))->assertForbidden();
            test()->actingAs($actor)->put(route('admin.users.role', $target), ['role' => 'admin'])->assertForbidden();
        }

        expect($actor->fresh()->role->value)->toBe($role)->and($person->fresh()->role)->toBe(UserRole::User);
    })->with(['moderator', 'user']);
});

describe('the page of a person', function () {
    it('says who they are: name, email, role and when they joined', function () {
        $person = rolePerson('moderator', ['created_at' => '2026-11-03 10:00:00']);

        $main = personMain($person);

        expect($main)->toContain('Ana Pérez')->and($main)->toContain('ana@example.com')
            ->and($main)->toContain('Moderador')->and($main)->toContain('3 de noviembre de 2026');
    });

    it('has a form with the token, to PUT, with a dropdown of the three roles and the current one chosen', function () {
        $person = rolePerson('moderator');

        preg_match('#<form\b[^>]*action="'.preg_quote(route('admin.users.role', $person), '#').'".*?</form>#s', personMain($person), $form);

        expect($form[0] ?? '')->toContain('name="_token"')
            ->and($form[0])->toMatch('#name="_method"\s+value="PUT"#')
            ->and($form[0])->toMatch('#<option value="user"\s*>\s*Viajero#')
            ->and($form[0])->toMatch('#<option value="moderator"\s+selected\s*>\s*Moderador#')
            ->and($form[0])->toMatch('#<option value="admin"\s*>\s*Administrador#');
    });

    it('has exactly the three roles in the dropdown, with no empty option to choose, because the person always has one', function () {
        $person = rolePerson('moderator');

        preg_match('#<select\b[^>]*name="role".*?</select>#s', personMain($person), $select);
        preg_match_all('#<option\b([^>]*)>#', $select[0], $options);

        expect($options[1])->toHaveCount(3)
            ->and($select[0])->not->toContain('value=""')
            ->and($select[0])->not->toContain('Elige un rol');
    });

    it('explains under the dropdown what each role can do, with its name, in the language of the browser', function (string $browser, array $lines) {
        $main = personMain(rolePerson('moderator'), null, $browser);

        foreach ($lines as $name => $text) {
            expect($main)->toMatch('#<dt\b[^>]*>\s*'.preg_quote($name, '#').'\s*</dt>\s*<dd\b[^>]*>\s*'.preg_quote($text, '#').'\s*</dd>#');
        }
    })->with([
        'es' => ['es', ['Viajero' => 'Propone y edita sus propios lugares.', 'Moderador' => 'Además, revisa los lugares de las demás personas: los aprueba, los rechaza y los devuelve a la cola.', 'Administrador' => 'Además, decide sobre sus propios lugares y gestiona a los usuarios y sus roles.']],
        'en' => ['en', ['Traveler' => 'Proposes and edits their own places.', 'Moderator' => 'Also reviews the places of other people: approves them, rejects them and sends them back to the queue.', 'Administrator' => 'Also decides on their own places and manages the users and their roles.']],
    ]);

    it('has no explanation of the roles on the own page, where there is nothing to choose', function () {
        $boss = roleBoss();

        expect(personMain($boss, $boss))->not->toContain('Propone y edita sus propios lugares.');
    });

    it('is written in the language of the browser', function () {
        expect(personMain(rolePerson('moderator'), null, 'en'))->toContain('Moderator')->and(personMain(rolePerson('moderator', ['email' => 'b@example.com']), null, 'en'))->not->toContain('Moderador');
    });

    it('has no form for the own page, but a note that says why', function () {
        $boss = roleBoss();

        $main = personMain($boss, $boss);

        expect($main)->not->toContain(route('admin.users.role', $boss))
            ->and($main)->toContain('No puedes cambiar tu propio rol.');
    });

    it('has a way back to the list', function () {
        expect(personMain(rolePerson()))->toContain('href="'.route('admin.index').'"');
    });

    it('never shows the password or the token to remember', function () {
        $person = rolePerson('user', ['remember_token' => 'remember-me-token-value']);

        expect(personMain($person))->not->toContain($person->password)->and(personMain($person))->not->toContain('remember-me-token-value');
    });
});

describe('changing the role', function () {
    it('is saved, whichever way it goes', function (string $from, string $to) {
        $person = rolePerson($from);

        changeRole($person, $to)->assertSessionHasNoErrors();

        expect($person->fresh()->role->value)->toBe($to);
    })->with([
        'user to moderator' => ['user', 'moderator'],
        'user to administrator' => ['user', 'admin'],
        'moderator to user' => ['moderator', 'user'],
        'moderator to administrator' => ['moderator', 'admin'],
        'administrator to moderator' => ['admin', 'moderator'],
        'administrator to user' => ['admin', 'user'],
    ]);

    it('is a success that changes nothing when the person already has that role', function () {
        $person = rolePerson('moderator');

        changeRole($person, 'moderator')->assertSessionHasNoErrors()->assertRedirect(route('admin.index'));

        expect($person->fresh()->role)->toBe(UserRole::Moderator);
    });

    it('goes back to the list with a message that names the person and the role', function () {
        $person = rolePerson();

        changeRole($person, 'moderator')->assertRedirect(route('admin.index'))->assertSessionHas('admin_role_changed', ['name' => 'Ana Pérez', 'role' => 'moderator']);
    });

    it('shows that message once, in the language of the browser', function (string $browser, string $text) {
        $person = rolePerson();
        $boss = roleBoss();

        changeRole($person, 'moderator', $boss, $browser);

        $page = test()->actingAs($boss)->withHeaders(['Accept-Language' => $browser])->get(route('admin.index'));

        $page->assertSee($text, false);
        test()->actingAs($boss)->withHeaders(['Accept-Language' => $browser])->get(route('admin.index'))->assertDontSee($text, false);
    })->with([
        ['es', 'El rol de «Ana Pérez» ahora es Moderador.'],
        ['en', 'The role of “Ana Pérez” is now Moderator.'],
    ]);

    it('changes only the role, and no other person', function () {
        $person = rolePerson('user', ['password' => Hash::make('a-long-enough-password-12')]);
        $other = rolePerson('user', ['name' => 'Otra', 'email' => 'otra@example.com']);
        $before = $person->only(['name', 'email', 'password', 'email_verified_at']);

        changeRole($person, 'moderator');

        expect($person->fresh()->only(['name', 'email', 'password', 'email_verified_at']))->toEqual($before)
            ->and($other->fresh()->role)->toBe(UserRole::User);
    });

    it('does not read anything else from the request, so nobody is renamed or given a password from here', function () {
        $person = rolePerson();

        changeRole($person, 'moderator', extra: ['name' => 'Hacked', 'email' => 'hacked@example.com', 'password' => 'hacked-password-123', 'email_verified_at' => null]);

        $saved = $person->fresh();

        expect($saved->name)->toBe('Ana Pérez')->and($saved->email)->toBe('ana@example.com')
            ->and(Hash::check('hacked-password-123', $saved->password))->toBeFalse()
            ->and($saved->email_verified_at)->not->toBeNull();
    });
});

describe('what the person can do afterwards', function () {
    it('opens the moderation to someone who was promoted, right away', function () {
        $person = rolePerson();

        test()->actingAs($person)->get('/moderation')->assertForbidden();
        test()->flushSession();

        changeRole($person, 'moderator');
        test()->flushSession();

        test()->actingAs($person->fresh())->get('/moderation')->assertOk();
    });

    it('closes the moderation to someone who was demoted, right away', function () {
        $person = rolePerson('moderator');

        changeRole($person, 'user');
        test()->flushSession();

        test()->actingAs($person->fresh())->get('/moderation')->assertForbidden();
    });

    it('closes the administration to an administrator who was demoted by another', function () {
        $person = rolePerson('admin');

        changeRole($person, 'moderator');
        test()->flushSession();

        test()->actingAs($person->fresh())->get('/admin')->assertForbidden();
    });
});

describe('what can not be asked', function () {
    it('is refused when there is no role, or it is not one of the three, and nothing changes', function (mixed $role) {
        $person = rolePerson();

        changeRole($person, $role)->assertRedirect(route('admin.users.show', $person))->assertSessionHasErrors('role');

        expect($person->fresh()->role)->toBe(UserRole::User);
    })->with([
        'nothing' => [null],
        'empty' => [''],
        'a role that does not exist' => ['superuser'],
        'another way to write one' => ['Admin'],
        'a list' => [['admin']],
        'a number' => [1],
    ]);

    it('is refused when the field is not even sent, and nothing changes', function () {
        $person = rolePerson();

        test()->actingAs(roleBoss())->from(route('admin.users.show', $person))->put(route('admin.users.role', $person), [])
            ->assertRedirect(route('admin.users.show', $person))->assertSessionHasErrors('role');

        expect($person->fresh()->role)->toBe(UserRole::User);
    });

    it('is refused for the own role, whatever it asks for, and nothing changes', function (string $role) {
        $boss = roleBoss();
        roleBoss('Otra Admin');

        test()->actingAs($boss)->put(route('admin.users.role', $boss), ['role' => $role])->assertForbidden();

        expect($boss->fresh()->role)->toBe(UserRole::Admin);
    })->with(['user', 'moderator', 'admin']);

    it('is refused for the only administrator, who could not even ask', function () {
        $boss = roleBoss();

        test()->actingAs($boss)->put(route('admin.users.role', $boss), ['role' => 'user'])->assertForbidden();

        expect(User::where('role', 'admin')->count())->toBe(1);
    });
});

describe('there is always an administrator', function () {
    it('is so after one demotes the other, because the one who is left can not be changed by the one who was not', function () {
        $first = roleBoss('Primera');
        $second = roleBoss('Segunda');

        changeRole($second, 'moderator', $first)->assertSessionHasNoErrors();
        test()->flushSession();

        test()->actingAs($second->fresh())->put(route('admin.users.role', $first), ['role' => 'user'])->assertForbidden();

        expect(User::where('role', 'admin')->pluck('name')->all())->toBe(['Primera']);
    });

    it('is kept by undoing a change that would leave none, even if the other administrator was demoted at the same time', function () {
        $first = roleBoss('Primera');
        $second = roleBoss('Segunda');

        // The other request, which commits in the middle of this one: the first administrator is demoted while the
        // second is being demoted too. What is left would be nobody, so the change must be undone.
        User::updated(function (User $user) use ($first) {
            if ($user->is($first)) {
                return;
            }

            User::query()->whereKey($first->id)->update(['role' => 'user']);
        });

        changeRole($second, 'moderator', $first)->assertSessionHasErrors('role');

        expect(User::query()->whereKey($second->id)->value('role'))->toBe(UserRole::Admin);
    });
});

describe('the rule to change a role, on its own', function () {
    it('lets an administrator change someone else, and nobody else change anyone', function () {
        $policy = new UserPolicy;
        $admin = User::factory()->make(['id' => 1, 'role' => 'admin']);
        $other = User::factory()->make(['id' => 2, 'role' => 'user']);
        $moderator = User::factory()->make(['id' => 3, 'role' => 'moderator']);
        $regular = User::factory()->make(['id' => 4, 'role' => 'user']);

        expect($policy->changeRole($admin, $other))->toBeTrue()
            ->and($policy->changeRole($admin, $admin))->toBeFalse()
            ->and($policy->changeRole($moderator, $other))->toBeFalse()
            ->and($policy->changeRole($regular, $other))->toBeFalse()
            ->and($policy->changeRole($moderator, $moderator))->toBeFalse();
    });
});
