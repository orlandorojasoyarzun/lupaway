<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\App;
use Illuminate\Testing\TestResponse;

/**
 * The page of the administrators with every person that has an account.
 */
function usersAdmin(array $attributes = []): User
{
    return User::factory()->create(array_merge(['role' => 'admin', 'name' => 'Ada Administradora'], $attributes));
}

function usersPage(string $query = '', ?User $as = null, string $browser = 'es'): TestResponse
{
    return test()->actingAs($as ?? usersAdmin())->withHeaders(['Accept-Language' => $browser])->get('/admin'.$query);
}

function usersMain(string $query = '', ?User $as = null, string $browser = 'es'): string
{
    preg_match('#<main.*?</main>#s', usersPage($query, $as, $browser)->getContent(), $main);

    return $main[0] ?? '';
}

/**
 * The names of the people listed, in the order they are shown.
 *
 * @return list<string>
 */
function usersListed(string $query = '', ?User $as = null): array
{
    preg_match_all('#<li\b[^>]*\bdata-user\b[^>]*>.*?<span class="block font-medium">(.*?)</span>#s', usersMain($query, $as), $names);

    return array_map(fn (string $name) => trim(html_entity_decode(strip_tags($name))), $names[1]);
}

describe('where it is', function () {
    it('is the address /admin', function () {
        expect(route('admin.index', absolute: false))->toBe('/admin');
    });
});

describe('what it lists', function () {
    it('has everyone, the newest first', function () {
        $admin = usersAdmin(['name' => 'Ada Administradora', 'created_at' => '2026-10-01 10:00:00']);
        User::factory()->create(['name' => 'Beto', 'created_at' => '2026-11-01 10:00:00']);
        User::factory()->create(['name' => 'Carla', 'created_at' => '2026-12-01 10:00:00']);

        expect(usersListed('', $admin))->toBe(['Carla', 'Beto', 'Ada Administradora']);
    });

    it('says for each person their email, their role and when they joined, and leads to their page', function () {
        $admin = usersAdmin();
        $person = User::factory()->create(['name' => 'Beto Moderador', 'email' => 'beto@example.com', 'role' => 'moderator', 'created_at' => '2026-11-03 10:00:00']);

        preg_match('#<li\b[^>]*\bdata-user\b[^>]*>(?:(?!</li>).)*Beto Moderador.*?</li>#s', usersMain('', $admin), $row);

        expect($row[0])->toContain('beto@example.com')
            ->and($row[0])->toContain('Moderador')
            ->and($row[0])->toContain('3 de noviembre de 2026')
            ->and($row[0])->toContain('href="'.route('admin.users.show', $person).'"');
    });

    it('names the role of each person in the language of the browser', function (string $browser, string $role, string $label) {
        $admin = usersAdmin();
        User::factory()->create(['name' => 'Beto', 'role' => $role]);

        expect(usersMain('', $admin, $browser))->toContain($label);
    })->with([
        ['es', 'user', 'Viajero'], ['es', 'moderator', 'Moderador'], ['es', 'admin', 'Administrador'],
        ['en', 'user', 'Traveler'], ['en', 'moderator', 'Moderator'], ['en', 'admin', 'Administrator'],
    ]);

    it('marks the row of the person who is looking, so they know which one they can not change', function () {
        $admin = usersAdmin();

        preg_match('#<li\b[^>]*\bdata-user\b[^>]*>.*?</li>#s', usersMain('', $admin), $row);

        expect($row[0])->toContain('Tú');
    });

    it('does not mark the rows of the others', function () {
        $admin = usersAdmin();
        User::factory()->create(['name' => 'Beto']);

        preg_match_all('#<li\b[^>]*\bdata-user\b[^>]*>.*?</li>#s', usersMain('', $admin), $rows);

        expect(collect($rows[0])->filter(fn ($row) => str_contains($row, 'Tú'))->count())->toBe(1);
    });

    it('counts the people, in singular and in plural', function () {
        $admin = usersAdmin();

        expect(usersMain('', $admin))->toContain('1 usuario');

        User::factory()->create();

        expect(usersMain('', $admin))->toContain('2 usuarios');
    });

    it('never shows the password, the token to remember or any secret of an account', function () {
        $admin = usersAdmin();
        $person = User::factory()->create(['remember_token' => 'remember-me-token-value']);

        $html = usersPage('', $admin)->getContent();

        expect($html)->not->toContain($person->password)
            ->and($html)->not->toContain('remember-me-token-value')
            ->and($html)->not->toContain($admin->password);
    });

    it('shows twenty at a time and goes to the next page', function () {
        $admin = usersAdmin(['created_at' => '2020-01-01 00:00:00']);
        foreach (range(1, 21) as $number) {
            User::factory()->create(['name' => "Persona $number", 'created_at' => now()->subMinutes($number)]);
        }

        expect(usersListed('', $admin))->toHaveCount(20)
            ->and(usersListed('?page=2', $admin))->toHaveCount(2)
            ->and(usersMain('', $admin))->toContain('href="'.url('/admin').'?page=2"');
    });
});

describe('the way to it', function () {
    it('is a link in the menu of the name for an administrator', function () {
        test()->actingAs(usersAdmin());

        preg_match('#<details\b[^>]*\bid="account-menu".*?</details>#s', test()->withHeaders(['Accept-Language' => 'es'])->get('/')->getContent(), $menu);

        expect($menu[0])->toMatch('#<a\b[^>]*\bhref="'.preg_quote(route('admin.index'), '#').'"[^>]*>\s*Administración\s*</a>#');
    });

    it('is in English for someone who reads English', function () {
        test()->actingAs(usersAdmin());

        preg_match('#<details\b[^>]*\bid="account-menu".*?</details>#s', test()->withHeaders(['Accept-Language' => 'en'])->get('/')->getContent(), $menu);

        expect($menu[0])->toMatch('#<a\b[^>]*\bhref="'.preg_quote(route('admin.index'), '#').'"[^>]*>\s*Administration\s*</a>#');
    });

    it('is not offered to a moderator or to a regular user, who could not open it', function (string $role) {
        test()->actingAs(User::factory()->create(['role' => $role]));

        expect(test()->get('/')->getContent())->not->toContain(route('admin.index'));
    })->with(['moderator', 'user']);
});

describe('what a role is called', function () {
    it('is read in the language being used', function (string $locale, UserRole $role, string $label) {
        App::setLocale($locale);

        expect($role->label())->toBe($label);
    })->with([
        ['es', UserRole::User, 'Viajero'], ['es', UserRole::Moderator, 'Moderador'], ['es', UserRole::Admin, 'Administrador'],
        ['en', UserRole::User, 'Traveler'], ['en', UserRole::Moderator, 'Moderator'], ['en', UserRole::Admin, 'Administrator'],
    ]);

    it('says in a line what each role can do, in the language being used', function (string $locale, UserRole $role, string $text) {
        App::setLocale($locale);

        expect($role->description())->toBe($text);
    })->with([
        ['es', UserRole::User, 'Propone y edita sus propios lugares.'],
        ['es', UserRole::Moderator, 'Además, revisa los lugares de las demás personas: los aprueba, los rechaza y los devuelve a la cola.'],
        ['es', UserRole::Admin, 'Además, decide sobre sus propios lugares y gestiona a los usuarios y sus roles.'],
        ['en', UserRole::User, 'Proposes and edits their own places.'],
        ['en', UserRole::Moderator, 'Also reviews the places of other people: approves them, rejects them and sends them back to the queue.'],
        ['en', UserRole::Admin, 'Also decides on their own places and manages the users and their roles.'],
    ]);

    it('offers a list of value => name for a dropdown, with every role', function () {
        App::setLocale('es');

        expect(UserRole::options())->toBe(['user' => 'Viajero', 'moderator' => 'Moderador', 'admin' => 'Administrador']);
    });
});
