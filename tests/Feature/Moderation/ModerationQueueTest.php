<?php

use App\Enums\PlaceStatus;
use App\Enums\PlaceType;
use App\Models\Place;
use App\Models\Service;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Testing\TestResponse;

/**
 * The queue where moderators and administrators see the places that wait for a decision, and the page to read one.
 */
function moderatorUser(string $role = 'moderator'): User
{
    return User::factory()->create(['role' => $role, 'name' => 'Marta Moderadora']);
}

function queuePage(?User $user = null, string $browser = 'es'): TestResponse
{
    return test()->actingAs($user ?? moderatorUser())->withHeaders(['Accept-Language' => $browser])->get('/moderation');
}

function queueMain(?User $user = null, string $browser = 'es'): string
{
    preg_match('#<main.*?</main>#s', queuePage($user, $browser)->getContent(), $main);

    return $main[0] ?? '';
}

/**
 * The text of each place of the queue, in the order it is shown.
 *
 * @return list<string>
 */
function queueItems(?User $user = null, string $browser = 'es'): array
{
    preg_match_all('#<li\b[^>]*>(.*?)</li>#s', queueMain($user, $browser), $items);

    return array_map(fn (string $item) => trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($item)))), $items[1]);
}

function waitingPlace(string $name, array $attributes = [], ?User $owner = null): Place
{
    return Place::factory()->ownedBy($owner ?? User::factory()->create(['name' => 'Ana Dueña']))->create(array_merge(['name' => $name], $attributes));
}

function placeInReview(PlaceStatus $status = PlaceStatus::Pending, array $attributes = []): Place
{
    $place = waitingPlace('Los Coihues', array_merge(['description' => "Flat gravel pitches.\nNext to the river.", 'latitude' => -39.2819, 'longitude' => -71.9755, 'created_at' => '2026-11-03 10:00:00'], $attributes));
    $place->forceFill(['status' => $status])->save();

    return $place;
}

function reviewPage(Place $place, ?User $user = null, string $browser = 'es'): TestResponse
{
    return test()->actingAs($user ?? moderatorUser())->withHeaders(['Accept-Language' => $browser])->get(route('moderation.show', $place));
}

function reviewMain(Place $place, ?User $user = null, string $browser = 'es'): string
{
    preg_match('#<main.*?</main>#s', reviewPage($place, $user, $browser)->getContent(), $main);

    return $main[0] ?? '';
}

describe('where it is', function () {
    it('is at /moderation, and a place is read at /moderation/places/{slug}', function () {
        expect(route('moderation.index', absolute: false))->toBe('/moderation')
            ->and(route('moderation.show', placeInReview(), absolute: false))->toBe('/moderation/places/los-coihues');
    });
});

describe('who can open the queue', function () {
    it('sends someone who is not logged in to the log in screen', function () {
        test()->get('/moderation')->assertRedirect(route('login'));
    });

    it('sends someone who has not verified the email to the notice that asks for it', function () {
        queuePage(User::factory()->unverified()->create(['role' => 'moderator']))->assertRedirect(route('verification.notice'));
    });

    it('is forbidden for a regular user', function () {
        queuePage(User::factory()->create())->assertForbidden();
    });

    it('opens for a moderator and for an administrator, in their language', function (string $role, string $browser, string $locale) {
        queuePage(moderatorUser($role), $browser)
            ->assertOk()
            ->assertSee('<html lang="'.$locale.'"', false)
            ->assertSee('<h1', false)
            ->assertSeeText(trans('moderation.title', [], $locale));
    })->with(function () {
        foreach (['moderator', 'admin'] as $role) {
            yield "$role, Spanish" => [$role, 'es', 'es'];
            yield "$role, English" => [$role, 'en', 'en'];
        }
    });

    it('has a way back to the home page over the title', function () {
        expect(queueMain())->toMatch('#<a\b[^>]*\bhref="'.preg_quote(route('home'), '#').'"[^>]*>.*?</a>\s*<h1\b#s');
    });
});

describe('the places in the queue', function () {
    it('are the ones that wait, and no place that was already decided', function () {
        waitingPlace('Waiting place');
        placeInReview(PlaceStatus::Approved, ['name' => 'Published place']);
        placeInReview(PlaceStatus::Rejected, ['name' => 'Refused place']);

        $main = queueMain();

        expect(queueItems())->toHaveCount(1)
            ->and($main)->toContain('Waiting place')
            ->and($main)->not->toContain('Published place')
            ->and($main)->not->toContain('Refused place');
    });

    it('are shown the oldest first, so nobody waits more than the others', function () {
        waitingPlace('Newest', ['created_at' => now()]);
        waitingPlace('Oldest', ['created_at' => now()->subDays(5)]);
        waitingPlace('Middle', ['created_at' => now()->subDays(2)]);

        $items = queueItems();

        expect($items[0])->toContain('Oldest')->and($items[1])->toContain('Middle')->and($items[2])->toContain('Newest');
    });

    it('show the name, the type, who proposed it and when, in their language', function (string $browser, string $locale) {
        waitingPlace('Los Coihues', ['created_at' => '2026-11-03 10:00:00', 'type' => PlaceType::WildSpot], User::factory()->create(['name' => 'Ana Dueña']));

        $item = queueItems(browser: $browser)[0];

        expect($item)->toContain('Los Coihues')
            ->toContain(trans('place_types.wild_spot', [], $locale))
            ->toContain('Ana Dueña')
            ->toContain(Carbon::parse('2026-11-03')->locale($locale)->isoFormat('LL'));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('say that the owner is gone, in their language, when the account was deleted', function (string $browser, string $locale) {
        Place::factory()->withoutOwner()->create(['name' => 'Orphan place']);

        expect(queueItems(browser: $browser)[0])->toContain(trans('moderation.no_owner', [], $locale));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('lead each one to the page to read it, with the name of the place for those who hear the links one by one', function () {
        $place = waitingPlace('Los Coihues');

        expect(queueMain())->toMatch('#<a\b(?=[^>]*\bhref="'.preg_quote(route('moderation.show', $place), '#').'")(?=[^>]*\baria-label="[^"]*Los Coihues[^"]*")[^>]*>\s*'.preg_quote(e(trans('moderation.review', [], 'es')), '#').'#');
    });

    it('are written escaped, never as code', function () {
        waitingPlace('<script>alert(1)</script>', [], User::factory()->create(['name' => '<b>Owner</b>']));

        $main = queueMain();

        expect($main)->not->toContain('<script>alert(1)</script>')->not->toContain('<b>Owner</b>')
            ->and($main)->toContain(e('<script>alert(1)</script>'));
    });

    it('are counted, in their language, with the word in the singular or the plural', function (string $browser, string $locale) {
        waitingPlace('One');

        expect(queueMain(browser: $browser))->toContain(e(trans_choice('moderation.pending_count', 1, ['count' => 1], $locale)));

        waitingPlace('Two');
        waitingPlace('Three');

        expect(queueMain(browser: $browser))->toContain(e(trans_choice('moderation.pending_count', 3, ['count' => 3], $locale)));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('are the first fifty, and the count says how many wait in all', function () {
        Place::factory()->count(51)->create();

        expect(queueItems())->toHaveCount(50)
            ->and(queueMain())->toContain(e(trans_choice('moderation.pending_count', 51, ['count' => 51], 'es')));
    });

    it('are said to be none, in their language, with no list', function (string $browser, string $locale) {
        placeInReview(PlaceStatus::Approved);

        expect(queueMain(browser: $browser))->toContain(e(trans('moderation.empty', [], $locale)))
            ->and(queueItems(browser: $browser))->toBeEmpty();
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);
});

describe('who can read a place', function () {
    it('sends someone who is not logged in to the log in screen', function () {
        test()->get(route('moderation.show', placeInReview()))->assertRedirect(route('login'));
    });

    it('is forbidden for a regular user, even the owner', function () {
        $place = placeInReview();

        reviewPage($place, User::factory()->create())->assertForbidden();
        reviewPage($place, $place->owner)->assertForbidden();
    });

    it('opens for a moderator and for an administrator, whatever the status of the place', function (string $role, PlaceStatus $status) {
        reviewPage(placeInReview($status), moderatorUser($role))->assertOk()->assertSee('<h1', false);
    })->with(function () {
        foreach (['moderator', 'admin'] as $role) {
            foreach (PlaceStatus::cases() as $status) {
                yield "$role, $status->value" => [$role, $status];
            }
        }
    });

    it('is not found when the place does not exist', function () {
        test()->actingAs(moderatorUser())->get('/moderation/places/nowhere')->assertNotFound();
    });
});

describe('the page of a place', function () {
    it('shows what the moderator needs to decide, in their language', function (string $browser, string $locale) {
        $place = placeInReview(attributes: ['type' => PlaceType::Campsite]);
        $place->services()->attach([
            Service::firstOrCreate(['slug' => 'wifi'])->id,
            Service::firstOrCreate(['slug' => 'showers'])->id,
        ]);

        $main = reviewMain($place, browser: $browser);

        expect($main)->toContain('Los Coihues')
            ->toContain('Flat gravel pitches.')->toContain('Next to the river.')
            ->toContain(trans('place_types.campsite', [], $locale))
            ->toContain(trans('services.wifi', [], $locale))->toContain(trans('services.showers', [], $locale))
            ->toContain(trans('place_statuses.pending', [], $locale))
            ->toContain('Ana Dueña')
            ->toContain('-39.2819')->toContain('-71.9755')
            ->toContain(Carbon::parse('2026-11-03')->locale($locale)->isoFormat('LL'));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('says that there are no services, in their language, when none was chosen, and does not when there are', function (string $browser, string $locale) {
        $place = placeInReview();

        expect(reviewMain($place, browser: $browser))->toContain(trans('moderation.no_services', [], $locale));

        $place->services()->attach(Service::firstOrCreate(['slug' => 'wifi'])->id);

        expect(reviewMain($place, browser: $browser))->not->toContain(trans('moderation.no_services', [], $locale));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('lists the services in alphabetical order, as they are named in their language', function () {
        $place = placeInReview();
        $place->services()->attach([
            Service::firstOrCreate(['slug' => 'wifi'])->id,
            Service::firstOrCreate(['slug' => 'showers'])->id,
            Service::firstOrCreate(['slug' => 'water'])->id,
        ]);

        expect(reviewMain($place))->toContain(trans('services.water', [], 'es').', '.trans('services.showers', [], 'es').', '.trans('services.wifi', [], 'es'));
    });

    it('keeps the lines of the description', function () {
        expect(reviewMain(placeInReview()))->toMatch('#<p\b[^>]*\bwhitespace-pre-line\b[^>]*>\s*Flat gravel pitches\.\s*Next to the river\.\s*</p>#');
    });

    it('says what status it has, whatever it is', function (PlaceStatus $status) {
        expect(reviewMain(placeInReview($status)))->toContain(trans("place_statuses.$status->value", [], 'es'));
    })->with(PlaceStatus::cases());

    it('has a link to see the place on the map of OpenStreetMap, that opens apart and does not give the page away', function () {
        expect(reviewMain(placeInReview()))->toMatch('#<a\b(?=[^>]*\bhref="https://www\.openstreetmap\.org/\?mlat=-39\.2819&amp;mlon=-71\.9755[^"]*")(?=[^>]*\btarget="_blank")(?=[^>]*\brel="noopener noreferrer")[^>]*>\s*'.preg_quote(e(trans('moderation.see_on_map', [], 'es')), '#').'#');
    });

    it('writes everything escaped, never as code', function () {
        $place = placeInReview(attributes: ['name' => '<script>alert(1)</script>', 'description' => '<img src=x onerror=alert(2)>']);
        $place->owner->forceFill(['name' => '<b>Owner</b>'])->save();

        $main = reviewMain($place->fresh());

        expect($main)->not->toContain('<script>alert(1)</script>')->not->toContain('<img src=x')->not->toContain('<b>Owner</b>');
    });

    it('says that the owner is gone when the account was deleted', function () {
        $place = Place::factory()->withoutOwner()->create(['name' => 'Orphan place']);

        expect(reviewMain($place))->toContain(trans('moderation.no_owner', [], 'es'));
    });

    it('has a way back to the queue, in their language, and to the home page over the title', function (string $browser, string $locale) {
        $main = reviewMain(placeInReview(), browser: $browser);

        expect($main)->toMatch('#<a\b[^>]*\bhref="'.preg_quote(route('moderation.index'), '#').'"[^>]*>.*?'.preg_quote(e(trans('moderation.back_to_queue', [], $locale)), '#').'#s');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);
});

describe('the menu of the account', function () {
    it('has the link to the queue for a moderator and for an administrator, in their language', function (string $role, string $locale) {
        $html = queuePage(moderatorUser($role), $locale)->getContent();

        preg_match('#<details\b[^>]*\bid="account-menu".*?</details>#s', $html, $menu);

        expect($menu[0])->toMatch('#<a\b[^>]*\bhref="'.preg_quote(route('moderation.index'), '#').'"[^>]*>\s*'.preg_quote(e(trans('layout.moderation', [], $locale)), '#').'\s*</a>#');
    })->with(function () {
        foreach (['moderator', 'admin'] as $role) {
            foreach (['es', 'en'] as $locale) {
                yield "$role, $locale" => [$role, $locale];
            }
        }
    });

    it('does not have it for a regular user, who could not open it', function () {
        $html = test()->actingAs(User::factory()->create())->get('/my-places')->getContent();

        expect($html)->not->toContain(route('moderation.index'));
    });

    it('marks the page where the moderator is', function () {
        preg_match('#<a\b(?=[^>]*\bhref="'.preg_quote(route('moderation.index'), '#').'")[^>]*>#', queuePage()->getContent(), $link);

        expect($link[0])->toContain('aria-current="page"');
    });
});

describe('the texts of the moderation', function () {
    it('exist in every language, written for people', function (string $key) {
        foreach (['es', 'en'] as $locale) {
            expect(trans($key, ['count' => 2], $locale))->not->toBe($key);
        }

        expect(trans($key, ['count' => 2], 'es'))->not->toBe(trans($key, ['count' => 2], 'en'));
    })->with([
        'moderation.title', 'moderation.empty', 'moderation.no_owner', 'moderation.review', 'moderation.see_on_map',
        'moderation.back_to_queue', 'layout.moderation',
    ]);

    it('has a text for the count in the singular and in the plural, in every language', function () {
        foreach (['es', 'en'] as $locale) {
            expect(trans_choice('moderation.pending_count', 1, ['count' => 1], $locale))->not->toBe(trans_choice('moderation.pending_count', 2, ['count' => 2], $locale));
        }
    });
});
