<?php

use App\Enums\PlaceStatus;
use App\Enums\PlaceType;
use App\Models\Place;
use App\Models\Service;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * What a person sends from the form to propose a place: a good proposal is saved as pending and owned by them,
 * a bad one is refused field by field, and nobody can fill the queue of moderators.
 */
const PROPOSAL_FIELDS = ['description', 'type', 'latitude', 'longitude', 'services'];

/**
 * @return array<string, mixed>
 */
function validProposal(array $overrides = []): array
{
    return array_merge([
        'name' => 'Los Coihues',
        'description' => 'Flat gravel pitches next to the river.',
        'type' => 'campsite',
        'latitude' => '-39.2819',
        'longitude' => '-71.9755',
        'services' => ['wifi', 'drinking-water'],
    ], $overrides);
}

/**
 * Sends the form as the person sees it: from its own page, so a refusal comes back to it.
 */
function proposePlace(array $data, ?User $user = null, string $browser = 'es'): TestResponse
{
    foreach (['wifi', 'drinking-water'] as $slug) {
        Service::firstOrCreate(['slug' => $slug]);
    }

    $user ??= User::factory()->create();

    return test()->actingAs($user)->withHeaders(['Accept-Language' => $browser])->from(route('places.create'))->post(route('places.store'), $data);
}

function pendingPlacesOf(User $owner, int $count): void
{
    Place::factory()->count($count)->ownedBy($owner)->create();
}

describe('where it is sent', function () {
    it('is a POST to /places', function () {
        expect(route('places.store', absolute: false))->toBe('/places')
            ->and(test()->get('/places')->status())->toBe(405);
    });

    it('is refused to someone who is not logged in, and nothing is saved', function () {
        test()->post(route('places.store'), validProposal())->assertRedirect(route('login'));

        expect(Place::count())->toBe(0);
    });

    it('is refused to someone who has not verified the email, and nothing is saved', function () {
        proposePlace(validProposal(), User::factory()->unverified()->create())->assertRedirect(route('verification.notice'));

        expect(Place::count())->toBe(0);
    });
});

describe('a good proposal', function () {
    it('is saved as pending and owned by the person, with the data they wrote', function () {
        $user = User::factory()->create();

        proposePlace(validProposal(), $user);

        $place = Place::sole();

        expect($place->status)->toBe(PlaceStatus::Pending)
            ->and($place->user_id)->toBe($user->id)
            ->and($place->name)->toBe('Los Coihues')
            ->and($place->slug)->toBe('los-coihues')
            ->and($place->description)->toBe('Flat gravel pitches next to the river.')
            ->and($place->type)->toBe(PlaceType::Campsite)
            ->and($place->latitude)->toBe(-39.2819)
            ->and($place->longitude)->toBe(-71.9755);
    });

    it('keeps the services that were chosen, and only those', function () {
        proposePlace(validProposal(['services' => ['wifi']]));

        expect(Place::sole()->services->pluck('slug')->all())->toBe(['wifi']);
    });

    it('keeps a service once when it is sent twice', function () {
        proposePlace(validProposal(['services' => ['wifi', 'wifi']]))->assertSessionHasNoErrors();

        expect(Place::sole()->services->pluck('slug')->all())->toBe(['wifi']);
    });

    it('does not need any service', function () {
        proposePlace(validProposal(['services' => []]))->assertSessionHasNoErrors();

        expect(Place::sole()->services)->toBeEmpty();

        Place::query()->delete();

        $withoutTheField = validProposal();
        unset($withoutTheField['services']);

        proposePlace($withoutTheField)->assertSessionHasNoErrors();

        expect(Place::count())->toBe(1);
    });

    it('is not shown to the public until a moderator approves it', function () {
        proposePlace(validProposal());

        expect(Place::approved()->count())->toBe(0);
    });

    it('leads to the list of the places of the person with a confirmation, in their language', function (string $browser, string $locale) {
        $response = proposePlace(validProposal(), browser: $browser);

        $response->assertRedirect(route('places.mine'));

        test()->followRedirects($response)->assertSeeText(trans('places.mine.submitted', [], $locale));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('accepts the longest name and description that the form allows', function () {
        proposePlace(validProposal(['name' => str_repeat('n', 255), 'description' => str_repeat('d', 2000)]))->assertSessionHasNoErrors();

        expect(Place::count())->toBe(1);
    });

    it('ignores the status, the owner and the slug, which the person must never choose', function () {
        $user = User::factory()->create();
        $other = User::factory()->create();

        proposePlace(validProposal(['status' => 'approved', 'user_id' => $other->id, 'slug' => 'chosen-by-me']), $user);

        $place = Place::sole();

        expect($place->status)->toBe(PlaceStatus::Pending)
            ->and($place->user_id)->toBe($user->id)
            ->and($place->slug)->not->toBe('chosen-by-me');
    });
});

describe('a bad proposal', function () {
    it('is refused with the error on the field that failed, and nothing is saved', function (string $field, array $changes) {
        proposePlace(validProposal($changes))->assertSessionHasErrors($field)->assertRedirect(route('places.create'));

        expect(Place::count())->toBe(0);
    })->with([
        'no name' => ['name', ['name' => '']],
        'a name of 256 characters' => ['name', ['name' => str_repeat('n', 256)]],
        'no description' => ['description', ['description' => '']],
        'a description of 2001 characters' => ['description', ['description' => str_repeat('d', 2001)]],
        'no type' => ['type', ['type' => '']],
        'a type that does not exist' => ['type', ['type' => 'castle']],
        'a service that is not in the catalog' => ['services.0', ['services' => ['jacuzzi']]],
        'services that are not a list' => ['services', ['services' => 'wifi']],
        'no latitude' => ['latitude', ['latitude' => '']],
        'a latitude that is not a number' => ['latitude', ['latitude' => 'north']],
        'a latitude beyond the poles' => ['latitude', ['latitude' => '91']],
        'no longitude' => ['longitude', ['longitude' => '']],
        'a longitude that is not a number' => ['longitude', ['longitude' => 'west']],
        'a longitude beyond the antimeridian' => ['longitude', ['longitude' => '181']],
    ]);

    it('is refused when the fields come as something else than text', function (string $field) {
        proposePlace(validProposal([$field => ['x']]))->assertSessionHasErrors($field);

        expect(Place::count())->toBe(0);
    })->with(['name', 'description', 'type', 'latitude', 'longitude']);

    it('calls each field by its name in the language of the person', function (string $browser, string $locale) {
        $messages = proposePlace(['name' => '', 'description' => '', 'type' => '', 'latitude' => '', 'longitude' => ''], browser: $browser)
            ->baseResponse->getSession()->get('errors')['default']['messages'];

        foreach (['name', 'description', 'type', 'latitude', 'longitude'] as $field) {
            expect($messages[$field][0])->toContain(trans("validation.attributes.$field", [], $locale));
        }
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('gives back what the person wrote, with the error next to its field', function () {
        $page = test()->followRedirects(proposePlace(validProposal(['name' => 'Mi lugar', 'description' => '', 'type' => 'wild_spot', 'services' => ['wifi']])));

        $page->assertSee('value="Mi lugar"', false)
            ->assertSee('value="-39.2819"', false)
            ->assertSee('id="description-error"', false);

        expect($page->getContent())
            ->toMatch('#<option\b[^>]*value="wild_spot"[^>]*\bselected\b#')
            ->toMatch('#<input\b(?=[^>]*value="wifi")(?=[^>]*\bchecked\b)[^>]*>#')
            ->not->toMatch('#<input\b(?=[^>]*value="drinking-water")(?=[^>]*\bchecked\b)[^>]*>#');
    });

    it('gives back what the person wrote escaped, never as code', function () {
        $page = test()->followRedirects(proposePlace(validProposal(['name' => '"><script>alert(1)</script>', 'description' => ''])));

        $page->assertDontSee('<script>alert(1)</script>', false)->assertSee(e('"><script>alert(1)</script>'), false);
    });
});

describe('the names of the fields of the form', function () {
    it('exist in every language, written for people and not as the name used in the code', function (string $locale, string $field) {
        $name = trans("validation.attributes.$field", [], $locale);

        expect($name)->not->toBe("validation.attributes.$field")
            ->and($name)->not->toContain('_');

        // In English some names are the same word as the field ("type", "services"), which is fine.
        if ($locale === 'es') {
            expect($name)->not->toBe($field);
        }
    })->with(function () {
        foreach (['es', 'en'] as $locale) {
            foreach (PROPOSAL_FIELDS as $field) {
                yield "$locale: $field" => [$locale, $field];
            }
        }
    });
});

describe('the limit of proposals waiting for a moderator', function () {
    it('lets a person have up to five waiting, so the fifth is accepted', function () {
        $user = User::factory()->create();
        pendingPlacesOf($user, 4);

        proposePlace(validProposal(), $user)->assertSessionHasNoErrors();

        expect($user->places()->count())->toBe(5);
    });

    it('refuses the sixth, with a message in the language of the person, and saves nothing', function (string $browser, string $locale) {
        $user = User::factory()->create();
        pendingPlacesOf($user, 5);

        proposePlace(validProposal(), $user, $browser)
            ->assertSessionHasErrors(['limit' => trans('places.create.limit_reached', ['max' => 5], $locale)]);

        expect($user->places()->count())->toBe(5);
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('shows that message on the form', function (string $browser, string $locale) {
        $user = User::factory()->create();
        pendingPlacesOf($user, 5);

        test()->followRedirects(proposePlace(validProposal(), $user, $browser))
            ->assertSeeText(trans('places.create.limit_reached', ['max' => 5], $locale));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('does not count the places that a moderator already decided', function () {
        $user = User::factory()->create();
        Place::factory()->count(3)->ownedBy($user)->approved()->create();
        Place::factory()->count(3)->ownedBy($user)->rejected()->create();

        proposePlace(validProposal(), $user)->assertSessionHasNoErrors();

        expect($user->places()->count())->toBe(7);
    });

    it('does not count the places of other people', function () {
        pendingPlacesOf(User::factory()->create(), 5);

        proposePlace(validProposal())->assertSessionHasNoErrors();

        expect(Place::count())->toBe(6);
    });
});

describe('the limit of sends in a minute', function () {
    it('stops the sixth send of the same person, even when the earlier ones failed', function () {
        $user = User::factory()->create();

        foreach (range(1, 5) as $attempt) {
            proposePlace([], $user)->assertStatus(302);
        }

        proposePlace(validProposal(), $user)->assertStatus(429);

        expect(Place::count())->toBe(0);
    });

    it('does not stop other people', function () {
        $busy = User::factory()->create();

        foreach (range(1, 6) as $attempt) {
            proposePlace([], $busy);
        }

        proposePlace(validProposal())->assertSessionHasNoErrors();

        expect(Place::count())->toBe(1);
    });

    it('lets the person try again after a minute', function () {
        $user = User::factory()->create();

        foreach (range(1, 6) as $attempt) {
            proposePlace([], $user);
        }

        test()->travel(61)->seconds();

        proposePlace(validProposal(), $user)->assertSessionHasNoErrors();

        expect(Place::count())->toBe(1);
    });
});
