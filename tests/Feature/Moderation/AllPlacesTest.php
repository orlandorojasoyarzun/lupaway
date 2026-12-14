<?php

use App\Enums\PlaceStatus;
use App\Models\Place;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * The list where moderators and administrators see every place, whatever its status, and can filter it.
 */
function listStaff(string $role = 'moderator'): User
{
    return User::factory()->create(['role' => $role, 'name' => 'Marta Moderadora']);
}

function listedPlace(string $name, PlaceStatus $status, array $attributes = []): Place
{
    $place = Place::factory()->ownedBy(User::factory()->create(['name' => 'Ana Dueña']))->create(array_merge(['name' => $name], $attributes));
    $place->forceFill(['status' => $status])->save();

    return $place;
}

function allPlacesPage(string $query = '', ?User $user = null, string $browser = 'es'): TestResponse
{
    return test()->actingAs($user ?? listStaff())->withHeaders(['Accept-Language' => $browser])->get('/moderation/places'.$query);
}

function allPlacesMain(string $query = '', ?User $user = null, string $browser = 'es'): string
{
    preg_match('#<main.*?</main>#s', allPlacesPage($query, $user, $browser)->getContent(), $main);

    return $main[0] ?? '';
}

/**
 * The names of the places listed, in the order they are shown.
 *
 * @return list<string>
 */
function listedNames(string $query = '', ?User $user = null): array
{
    preg_match_all('#<li\b[^>]*\bdata-place\b[^>]*>.*?<span class="block font-medium">(.*?)</span>#s', allPlacesMain($query, $user), $names);

    return array_map('html_entity_decode', $names[1]);
}

describe('who can see it', function () {
    it('is at /moderation/places', function () {
        expect(route('moderation.places', absolute: false))->toBe('/moderation/places');
    });

    it('sends someone who is not logged in to log in', function () {
        test()->get('/moderation/places')->assertRedirect(route('login'));
    });

    it('is forbidden for a regular user', function () {
        test()->actingAs(User::factory()->create())->get('/moderation/places')->assertForbidden();
    });

    it('is open to a moderator and to an administrator', function (string $role) {
        allPlacesPage('', listStaff($role))->assertOk();
    })->with(['moderator', 'admin']);
});

describe('what it lists', function () {
    it('has the places of every status, the newest first', function () {
        listedPlace('Vieja', PlaceStatus::Approved, ['created_at' => '2026-10-01 10:00:00']);
        listedPlace('Media', PlaceStatus::Rejected, ['created_at' => '2026-11-01 10:00:00']);
        listedPlace('Nueva', PlaceStatus::Pending, ['created_at' => '2026-12-01 10:00:00']);

        expect(listedNames())->toBe(['Nueva', 'Media', 'Vieja']);
    });

    it('says for each place its status, its type, who proposed it and when, and leads to its page', function () {
        $place = listedPlace('Los Coihues', PlaceStatus::Rejected, ['type' => 'campsite', 'created_at' => '2026-11-03 10:00:00']);

        // Only the row of the place: the filter above the list also says "Rechazadas" and "Camping" is no filter.
        preg_match('#<li\b[^>]*\bdata-place\b[^>]*>.*?</li>#s', allPlacesMain(), $row);
        $main = $row[0];

        expect($main)->toMatch('#<span\b[^>]*\btext-status-rejected\b[^>]*>Rechazada</span>#')
            ->and($main)->toContain('Camping')
            ->and($main)->toContain('Ana Dueña')
            ->and($main)->toContain('3 de noviembre de 2026')
            ->and($main)->toContain('href="'.route('moderation.show', $place).'"');
    });

    it('does not break with a place whose owner deleted the account', function () {
        $place = listedPlace('Huérfano', PlaceStatus::Approved);
        $place->owner->delete();

        expect(allPlacesMain())->toContain('Cuenta eliminada');
    });

    it('says when there is nothing', function () {
        expect(allPlacesMain())->toContain('No hay lugares.');
    });

    it('is written in the language of the browser', function () {
        listedPlace('Los Coihues', PlaceStatus::Approved);

        expect(allPlacesMain('', null, 'en'))->toContain('Approved')->and(allPlacesMain('', null, 'en'))->not->toContain('Aprobada');
    });

    it('shows twenty at a time and keeps the filter on the next page', function () {
        foreach (range(1, 21) as $number) {
            listedPlace("Lugar $number", PlaceStatus::Approved, ['created_at' => now()->subMinutes($number)]);
        }
        listedPlace('Otro', PlaceStatus::Pending);

        expect(listedNames('?status=approved'))->toHaveCount(20)
            ->and(listedNames('?status=approved&page=2'))->toBe(['Lugar 21'])
            ->and(allPlacesMain('?status=approved'))->toContain('status=approved&amp;page=2');
    });
});

describe('the filter by status', function () {
    beforeEach(function () {
        listedPlace('Espera', PlaceStatus::Pending);
        listedPlace('Pública', PlaceStatus::Approved);
        listedPlace('Descartada', PlaceStatus::Rejected);
    });

    it('shows only the places of that status', function (string $status, string $name) {
        expect(listedNames("?status=$status"))->toBe([$name]);
    })->with([['pending', 'Espera'], ['approved', 'Pública'], ['rejected', 'Descartada']]);

    it('shows everything when there is no filter or it is not a status', function (string $query) {
        expect(listedNames($query))->toHaveCount(3);
    })->with(['', '?status=', '?status=nonsense', '?status[]=approved']);

    it('offers a link for each status and for all, and marks the one that is on', function () {
        $main = allPlacesMain('?status=approved');

        foreach (['', '?status=pending', '?status=approved', '?status=rejected'] as $query) {
            expect($main)->toContain('href="'.url('/moderation/places').$query.'"');
        }

        expect($main)->toMatch('#<a\b(?=[^>]*aria-current="true")[^>]*>\s*Aprobadas#')
            ->and($main)->not->toMatch('#<a\b[^>]*aria-current="true"[^>]*>\s*(Todos|En revisión|Rechazadas)#');
    });

    it('marks All when there is no filter', function () {
        expect(allPlacesMain())->toMatch('#<a\b(?=[^>]*aria-current="true")[^>]*>\s*Todos#');
    });

    it('says when nothing has that status', function () {
        Place::query()->where('status', PlaceStatus::Rejected)->delete();

        expect(allPlacesMain('?status=rejected'))->toContain('No hay lugares.');
    });
});

describe('the way to it', function () {
    it('is a link in the queue', function () {
        test()->actingAs(listStaff())->get('/moderation')->assertSee('href="'.route('moderation.places').'"', false);
    });

    it('has a way back to the queue', function () {
        expect(allPlacesMain())->toContain('href="'.route('moderation.index').'"');
    });
});
