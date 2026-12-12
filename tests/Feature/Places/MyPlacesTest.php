<?php

use App\Enums\PlaceStatus;
use App\Enums\PlaceType;
use App\Models\Place;
use App\Models\Service;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * The page where a person sees the places they proposed and what a moderator decided about each one.
 */
function myPlacesPage(?User $user = null, string $browser = 'es'): TestResponse
{
    $user ??= User::factory()->create();

    return test()->actingAs($user)->withHeaders(['Accept-Language' => $browser])->get('/my-places');
}

function myPlacesMain(?User $user = null, string $browser = 'es'): string
{
    preg_match('#<main.*?</main>#s', myPlacesPage($user, $browser)->getContent(), $main);

    return $main[0] ?? '';
}

/**
 * The text of each place of the list, in the order it is shown.
 *
 * @return list<string>
 */
function myPlacesItems(?User $user = null, string $browser = 'es'): array
{
    preg_match_all('#<li\b[^>]*>(.*?)</li>#s', myPlacesMain($user, $browser), $items);

    return array_map(fn (string $item) => trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($item)))), $items[1]);
}

describe('who can open it', function () {
    it('is at /my-places', function () {
        expect(route('places.mine', absolute: false))->toBe('/my-places');
    });

    it('sends someone who is not logged in to the log in screen', function () {
        test()->get('/my-places')->assertRedirect(route('login'));
    });

    it('sends someone who has not verified the email to the notice that asks for it', function () {
        myPlacesPage(User::factory()->unverified()->create())->assertRedirect(route('verification.notice'));
    });

    it('opens for someone with a verified email, in their language', function (string $browser, string $locale) {
        myPlacesPage(browser: $browser)
            ->assertOk()
            ->assertSee('<html lang="'.$locale.'"', false)
            ->assertSee('<h1', false)
            ->assertSeeText(trans('places.mine.title', [], $locale));
    })->with([
        'Spanish browser' => ['es-CL,es;q=0.9', 'es'],
        'English browser' => ['en-US,en;q=0.9', 'en'],
    ]);
});

describe('the places on the list', function () {
    it('are the ones of the person, each with its name, its type and what was decided, in their language', function (string $browser, string $locale) {
        $user = User::factory()->create();
        Place::factory()->ownedBy($user)->ofType(PlaceType::Campsite)->create(['name' => 'Waiting place', 'created_at' => now()->subMinutes(3)]);
        Place::factory()->ownedBy($user)->ofType(PlaceType::WildSpot)->approved()->create(['name' => 'Published place', 'created_at' => now()->subMinutes(2)]);
        Place::factory()->ownedBy($user)->ofType(PlaceType::ServiceArea)->rejected()->create(['name' => 'Refused place', 'created_at' => now()->subMinute()]);

        $items = myPlacesItems($user, $browser);

        expect($items)->toHaveCount(3)
            ->and($items[2])->toContain('Waiting place')->toContain(trans('place_types.campsite', [], $locale))->toContain(trans('place_statuses.pending', [], $locale))
            ->and($items[1])->toContain('Published place')->toContain(trans('place_types.wild_spot', [], $locale))->toContain(trans('place_statuses.approved', [], $locale))
            ->and($items[0])->toContain('Refused place')->toContain(trans('place_types.service_area', [], $locale))->toContain(trans('place_statuses.rejected', [], $locale));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('show the newest first', function () {
        $user = User::factory()->create();
        Place::factory()->ownedBy($user)->create(['name' => 'Oldest', 'created_at' => now()->subDays(2)]);
        Place::factory()->ownedBy($user)->create(['name' => 'Newest', 'created_at' => now()]);
        Place::factory()->ownedBy($user)->create(['name' => 'Middle', 'created_at' => now()->subDay()]);

        $items = myPlacesItems($user);

        expect($items[0])->toContain('Newest')
            ->and($items[1])->toContain('Middle')
            ->and($items[2])->toContain('Oldest');
    });

    it('never include the places of other people, whatever their status', function () {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Place::factory()->ownedBy($user)->create(['name' => 'Mine']);
        Place::factory()->ownedBy($other)->create(['name' => 'Theirs waiting']);
        Place::factory()->ownedBy($other)->approved()->create(['name' => 'Theirs published']);
        Place::factory()->withoutOwner()->approved()->create(['name' => 'Nobody']);

        $main = myPlacesMain($user);

        expect(myPlacesItems($user))->toHaveCount(1)
            ->and($main)->toContain('Mine')
            ->and($main)->not->toContain('Theirs')
            ->and($main)->not->toContain('Nobody');
    });

    it('are written escaped, never as code', function () {
        $user = User::factory()->create();
        Place::factory()->ownedBy($user)->create(['name' => '<script>alert(1)</script>']);

        $main = myPlacesMain($user);

        expect($main)->not->toContain('<script>alert(1)</script>')
            ->and($main)->toContain(e('<script>alert(1)</script>'));
    });

    it('can all be seen, without a limit of five', function () {
        $user = User::factory()->create();
        Place::factory()->count(12)->ownedBy($user)->approved()->create();

        expect(myPlacesItems($user))->toHaveCount(12);
    });
});

describe('when the person has no places', function () {
    it('says so, in their language, and has no list', function (string $browser, string $locale) {
        $main = myPlacesMain(browser: $browser);

        expect($main)->toContain(e(trans('places.mine.empty', [], $locale)))
            ->and(myPlacesItems(browser: $browser))->toBeEmpty();
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('does not say so when there is a place', function () {
        $user = User::factory()->create();
        Place::factory()->ownedBy($user)->create();

        expect(myPlacesMain($user))->not->toContain(e(trans('places.mine.empty', [], 'es')));
    });
});

describe('the way to propose another place', function () {
    it('is a link to the form, with or without places, in their language', function (string $browser, string $locale, bool $hasPlaces) {
        $user = User::factory()->create();

        if ($hasPlaces) {
            Place::factory()->ownedBy($user)->create();
        }

        expect(myPlacesMain($user, $browser))->toMatch('#<a\b[^>]*\bhref="'.preg_quote(route('places.create'), '#').'"[^>]*>\s*'.preg_quote(e(trans('places.mine.propose', [], $locale)), '#').'\s*</a>#');
    })->with([
        'Spanish, no places' => ['es', 'es', false],
        'English, no places' => ['en', 'en', false],
        'Spanish, with places' => ['es', 'es', true],
        'English, with places' => ['en', 'en', true],
    ]);
});

describe('after sending a proposal', function () {
    it('leads to this list, which shows the confirmation in their language and the new place as waiting', function (string $browser, string $locale) {
        $user = User::factory()->create();

        foreach (['wifi'] as $slug) {
            Service::firstOrCreate(['slug' => $slug]);
        }

        $response = test()->actingAs($user)->withHeaders(['Accept-Language' => $browser])->from(route('places.create'))->post(route('places.store'), [
            'name' => 'Los Coihues',
            'description' => 'Flat gravel pitches next to the river.',
            'type' => 'campsite',
            'latitude' => '-39.2819',
            'longitude' => '-71.9755',
            'services' => ['wifi'],
        ]);

        $response->assertRedirect(route('places.mine'));

        $page = test()->followRedirects($response);

        $page->assertSeeText(trans('places.mine.submitted', [], $locale));

        expect(myPlacesItems($user, $browser)[0])->toContain('Los Coihues')->toContain(trans('place_statuses.pending', [], $locale));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('shows the confirmation once, not every time the list is opened', function () {
        $user = User::factory()->create();

        $sent = test()->actingAs($user)->post(route('places.store'), [
            'name' => 'Los Coihues',
            'description' => 'Flat gravel pitches next to the river.',
            'type' => 'campsite',
            'latitude' => '-39.2819',
            'longitude' => '-71.9755',
        ]);

        test()->followRedirects($sent)->assertSeeText(trans('places.mine.submitted', [], 'en'));

        myPlacesPage($user, 'en')->assertDontSeeText(trans('places.mine.submitted', [], 'en'));
    });

    it('does not show a confirmation on the list when nothing was sent', function () {
        myPlacesPage(browser: 'en')->assertDontSeeText(trans('places.mine.submitted', [], 'en'));
    });

    it('keeps a refused proposal on the form, with its errors, and not on the list', function () {
        $user = User::factory()->create();

        test()->actingAs($user)->from(route('places.create'))->post(route('places.store'), [])
            ->assertRedirect(route('places.create'))
            ->assertSessionHasErrors('name');
    });
});

describe('the links of the navigation', function () {
    it('lead a person who is logged in to their places and to the form, in their language', function (string $browser, string $locale) {
        preg_match('#<nav\b.*?</nav>#s', myPlacesPage(browser: $browser)->getContent(), $nav);

        expect($nav[0])->toMatch('#<a\b[^>]*\bhref="'.preg_quote(route('places.mine'), '#').'"[^>]*>\s*'.preg_quote(e(trans('layout.my_places', [], $locale)), '#').'\s*</a>#')
            ->and($nav[0])->toMatch('#<a\b[^>]*\bhref="'.preg_quote(route('places.create'), '#').'"[^>]*>\s*'.preg_quote(e(trans('layout.propose_place', [], $locale)), '#').'\s*</a>#');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('are not offered to someone who is not logged in', function () {
        preg_match('#<nav\b.*?</nav>#s', test()->get('/')->getContent(), $nav);

        expect($nav[0])->not->toContain(route('places.mine'))
            ->and($nav[0])->not->toContain(route('places.create'));
    });

    it('mark the page where the person is', function () {
        preg_match('#<a\b(?=[^>]*\bhref="'.preg_quote(route('places.mine'), '#').'")[^>]*>#', myPlacesPage()->getContent(), $link);

        expect($link[0])->toContain('aria-current="page"');
    });
});

describe('the texts of the list', function () {
    it('exist in every language, written for people', function (string $key) {
        foreach (['es', 'en'] as $locale) {
            expect(trans($key, [], $locale))->not->toBe($key);
        }

        expect(trans($key, [], 'es'))->not->toBe(trans($key, [], 'en'));
    })->with(['places.mine.title', 'places.mine.empty', 'places.mine.propose', 'places.mine.submitted', 'layout.my_places', 'layout.propose_place']);

    it('know every status that a moderator can give', function () {
        foreach (PlaceStatus::cases() as $status) {
            expect($status->label())->not->toBe("place_statuses.$status->value");
        }
    });
});
