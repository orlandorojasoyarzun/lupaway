<?php

use App\Enums\PlaceStatus;
use App\Enums\PlaceType;
use App\Models\Place;
use App\Models\Service;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * Editing a place that the person proposed: only the owner can, a change goes back to the moderators when the place
 * was already decided, and the same rules of the form to propose apply.
 */
function placeToEdit(array $attributes = [], ?User $owner = null): Place
{
    foreach (['wifi', 'drinking-water', 'showers'] as $slug) {
        Service::firstOrCreate(['slug' => $slug]);
    }

    return Place::factory()
        ->ownedBy($owner ?? User::factory()->create())
        ->ofType(PlaceType::Campsite)
        ->at(-39.2819, -71.9755)
        ->offering('wifi', 'drinking-water')
        ->create(array_merge(['name' => 'Los Coihues', 'description' => 'Flat gravel pitches next to the river.'], $attributes));
}

function placeInStatus(PlaceStatus $status, ?User $owner = null): Place
{
    $place = placeToEdit(owner: $owner);
    $place->forceFill(['status' => $status])->save();

    return $place;
}

function editPlacePage(Place $place, ?User $user = null, string $browser = 'es'): TestResponse
{
    return test()->actingAs($user ?? $place->owner)->withHeaders(['Accept-Language' => $browser])->get(route('places.edit', $place));
}

function editPlaceForm(Place $place, string $browser = 'es'): string
{
    preg_match('#<main.*?</main>#s', editPlacePage($place, browser: $browser)->getContent(), $main);

    return $main[0] ?? '';
}

/**
 * @return array<string, mixed>
 */
function editedPlace(array $overrides = []): array
{
    return array_merge([
        'name' => 'Los Coihues del Sur',
        'description' => 'Flat gravel pitches, now with showers.',
        'type' => 'wild_spot',
        'latitude' => '-39.3',
        'longitude' => '-72.0',
        'services' => ['showers'],
    ], $overrides);
}

/**
 * Sends the form as the person sees it: from the page of the place, so a refusal comes back to it.
 */
function updatePlace(Place $place, array $data, ?User $user = null, string $browser = 'es'): TestResponse
{
    return test()->actingAs($user ?? $place->owner)->withHeaders(['Accept-Language' => $browser])
        ->from(route('places.edit', $place))->put(route('places.update', $place), $data);
}

describe('where it is', function () {
    it('is at /places/{slug}/edit and is saved with a PUT to /places/{slug}', function () {
        $place = placeToEdit();

        expect(route('places.edit', $place, absolute: false))->toBe('/places/los-coihues/edit')
            ->and(route('places.update', $place, absolute: false))->toBe('/places/los-coihues');
    });
});

describe('who can open it', function () {
    it('sends someone who is not logged in to the log in screen', function () {
        test()->get(route('places.edit', placeToEdit()))->assertRedirect(route('login'));
    });

    it('sends someone who has not verified the email to the notice that asks for it', function () {
        $owner = User::factory()->unverified()->create();

        editPlacePage(placeToEdit(owner: $owner))->assertRedirect(route('verification.notice'));
    });

    it('opens for the owner, whatever the status of the place, in their language', function (PlaceStatus $status, string $browser, string $locale) {
        editPlacePage(placeInStatus($status), browser: $browser)
            ->assertOk()
            ->assertSee('<html lang="'.$locale.'"', false)
            ->assertSee('<h1', false)
            ->assertSeeText(trans('places.edit.title', [], $locale));
    })->with(function () {
        foreach (PlaceStatus::cases() as $status) {
            yield "$status->value, Spanish" => [$status, 'es', 'es'];
            yield "$status->value, English" => [$status, 'en', 'en'];
        }
    });

    it('opens the place that was asked for, and not another one of the same person', function () {
        $first = placeToEdit(['name' => 'First place']);
        $second = placeToEdit(['name' => 'Second place'], $first->owner);

        expect(editPlaceForm($second))->toContain('value="Second place"')->not->toContain('value="First place"');
    });

    it('is not found by someone else, so a place that is not public is not even known to exist', function () {
        $place = placeInStatus(PlaceStatus::Pending);

        editPlacePage($place, User::factory()->create())->assertNotFound();
    });

    it('is not found by another person even when the place is approved and public', function () {
        $place = placeInStatus(PlaceStatus::Approved);

        editPlacePage($place, User::factory()->create())->assertNotFound();
    });

    it('is not found by an administrator, who is not the owner', function () {
        $place = placeToEdit();

        editPlacePage($place, User::factory()->create(['role' => 'admin']))->assertNotFound();
    });

    it('is not found for a place without owner, nor for one that does not exist', function () {
        $place = Place::factory()->withoutOwner()->create();

        editPlacePage($place, User::factory()->create())->assertNotFound();

        test()->actingAs(User::factory()->create())->get('/places/nowhere/edit')->assertNotFound();
    });
});

describe('the form', function () {
    it('is saved with a PUT and a token, never with a GET', function () {
        $place = placeToEdit();

        expect(editPlaceForm($place))
            ->toMatch('#<form method="POST" action="'.preg_quote(route('places.update', $place), '#').'"[^>]*>(?:(?!</form>).)*name="_token"#s')
            ->toMatch('#<input\b(?=[^>]*\btype="hidden")(?=[^>]*\bname="_method")(?=[^>]*\bvalue="PUT")[^>]*>#');
    });

    it('comes with what is saved: name, description, type, services and place', function () {
        $form = editPlaceForm(placeToEdit());

        expect($form)
            ->toMatch('#<input\b(?=[^>]*\bname="name")(?=[^>]*\bvalue="Los Coihues")[^>]*>#')
            ->toMatch('#<textarea\b[^>]*\bname="description"[^>]*>\s*Flat gravel pitches next to the river\.\s*</textarea>#')
            ->toMatch('#<option\b[^>]*value="campsite"[^>]*\bselected\b#')
            ->not->toMatch('#<option\b[^>]*value="wild_spot"[^>]*\bselected\b#')
            ->toMatch('#<input\b(?=[^>]*\bvalue="wifi")(?=[^>]*\bchecked\b)[^>]*>#')
            ->toMatch('#<input\b(?=[^>]*\bvalue="drinking-water")(?=[^>]*\bchecked\b)[^>]*>#')
            ->not->toMatch('#<input\b(?=[^>]*\bvalue="showers")(?=[^>]*\bchecked\b)[^>]*>#')
            ->toMatch('#<input\b(?=[^>]*\bid="latitude")(?=[^>]*\bvalue="-39.2819")[^>]*>#')
            ->toMatch('#<input\b(?=[^>]*\bid="longitude")(?=[^>]*\bvalue="-71.9755")[^>]*>#');
    });

    it('writes what is saved escaped, never as code', function () {
        $form = editPlaceForm(placeToEdit(['name' => '"><script>alert(1)</script>', 'description' => '</textarea><script>alert(2)</script>']));

        expect($form)->not->toContain('<script>alert(1)</script>')->not->toContain('<script>alert(2)</script>');
    });

    it('has the map and the button of the location, as the form to propose', function () {
        expect(editPlaceForm(placeToEdit()))->toContain('id="map-panel"')->toContain('id="map"')->toContain('id="locate-button"');
    });

    it('has the button in the language of the person, with its own text', function (string $browser, string $locale) {
        expect(editPlaceForm(placeToEdit(), $browser))->toMatch('#<button\b[^>]*type="submit"[^>]*>\s*'.preg_quote(e(trans('places.edit.submit', [], $locale)), '#').'\s*</button>#');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('does not offer a status, an owner or a slug, which the person must never choose', function () {
        expect(editPlaceForm(placeToEdit()))->not->toMatch('#name="(?:status|user_id|slug)"#');
    });

    it('gives back what the person wrote, and not what is saved, when it was refused', function () {
        $place = placeToEdit();

        $page = test()->followRedirects(updatePlace($place, editedPlace(['name' => 'Mi nombre nuevo', 'description' => ''])));

        $page->assertSee('value="Mi nombre nuevo"', false)->assertDontSee('value="Los Coihues"', false)->assertSee('id="description-error"', false);
    });
});

describe('a good change', function () {
    it('saves what the person wrote and keeps the owner, the id and the link of the place', function () {
        $place = placeToEdit();
        $owner = $place->owner;

        updatePlace($place, editedPlace())->assertSessionHasNoErrors();

        $saved = Place::sole();

        expect($saved->id)->toBe($place->id)
            ->and($saved->user_id)->toBe($owner->id)
            ->and($saved->slug)->toBe('los-coihues')
            ->and($saved->name)->toBe('Los Coihues del Sur')
            ->and($saved->description)->toBe('Flat gravel pitches, now with showers.')
            ->and($saved->type)->toBe(PlaceType::WildSpot)
            ->and($saved->latitude)->toBe(-39.3)
            ->and($saved->longitude)->toBe(-72.0);
    });

    it('changes the place that was asked for, and not another one of the same person', function () {
        $first = placeToEdit(['name' => 'First place']);
        $second = placeToEdit(['name' => 'Second place'], $first->owner);

        updatePlace($second, editedPlace());

        expect($second->fresh()->name)->toBe('Los Coihues del Sur')
            ->and($first->fresh()->name)->toBe('First place')
            ->and($first->fresh()->type)->toBe(PlaceType::Campsite);
    });

    it('replaces the services with the ones that were chosen', function () {
        $place = placeToEdit();

        updatePlace($place, editedPlace(['services' => ['showers', 'wifi']]));

        expect($place->fresh()->services->pluck('slug')->sort()->values()->all())->toBe(['showers', 'wifi']);
    });

    it('leaves the place without services when none is chosen', function () {
        $place = placeToEdit();

        updatePlace($place, editedPlace(['services' => []]));

        expect($place->fresh()->services)->toBeEmpty();

        $other = placeToEdit(['name' => 'Another place']);
        $withoutTheField = editedPlace();
        unset($withoutTheField['services']);

        updatePlace($other, $withoutTheField)->assertSessionHasNoErrors();

        expect($other->fresh()->services)->toBeEmpty();
    });

    it('does not touch the places of other people nor the other places of the owner', function () {
        $place = placeToEdit();
        $sibling = placeToEdit(['name' => 'Sibling'], $place->owner);
        $stranger = placeToEdit(['name' => 'Stranger']);

        updatePlace($place, editedPlace());

        expect($sibling->fresh()->name)->toBe('Sibling')
            ->and($sibling->fresh()->services->pluck('slug')->sort()->values()->all())->toBe(['drinking-water', 'wifi'])
            ->and($stranger->fresh()->name)->toBe('Stranger');
    });

    it('ignores the status, the owner and the slug, which the person must never choose', function () {
        $place = placeInStatus(PlaceStatus::Pending);
        $other = User::factory()->create();

        updatePlace($place, editedPlace(['status' => 'approved', 'user_id' => $other->id, 'slug' => 'chosen-by-me']));

        $saved = $place->fresh();

        expect($saved->status)->toBe(PlaceStatus::Pending)
            ->and($saved->user_id)->toBe($place->user_id)
            ->and($saved->slug)->toBe('los-coihues');
    });

    it('accepts the longest name and description that the form allows', function () {
        $place = placeToEdit();

        updatePlace($place, editedPlace(['name' => str_repeat('n', 255), 'description' => str_repeat('d', 2000)]))->assertSessionHasNoErrors();

        expect($place->fresh()->name)->toBe(str_repeat('n', 255));
    });
});

describe('what happens to the status', function () {
    it('sends an approved place back to the moderators, so it stops being public until they see the change', function () {
        $place = placeInStatus(PlaceStatus::Approved);

        updatePlace($place, editedPlace());

        expect($place->fresh()->status)->toBe(PlaceStatus::Pending)
            ->and(Place::approved()->count())->toBe(0);
    });

    it('sends a rejected place back to the moderators, which is the way to answer to the refusal', function () {
        $place = placeInStatus(PlaceStatus::Rejected);

        updatePlace($place, editedPlace());

        expect($place->fresh()->status)->toBe(PlaceStatus::Pending);
    });

    it('keeps a place that is waiting as it is', function () {
        $place = placeInStatus(PlaceStatus::Pending);

        updatePlace($place, editedPlace());

        expect($place->fresh()->status)->toBe(PlaceStatus::Pending);
    });

    it('does not change the status of a change that was refused', function () {
        $place = placeInStatus(PlaceStatus::Approved);

        updatePlace($place, editedPlace(['name' => '']))->assertSessionHasErrors('name');

        expect($place->fresh()->status)->toBe(PlaceStatus::Approved)
            ->and($place->fresh()->name)->toBe('Los Coihues');
    });
});

describe('after saving', function () {
    it('leads to the list of the places, which says that the moderators will see it again, when the place was decided', function (PlaceStatus $status, string $browser, string $locale) {
        $response = updatePlace(placeInStatus($status), editedPlace(), browser: $browser);

        $response->assertRedirect(route('places.mine'));

        test()->followRedirects($response)->assertSeeText(trans('places.mine.updated_for_review', [], $locale));
    })->with([
        'approved, Spanish' => [PlaceStatus::Approved, 'es', 'es'],
        'approved, English' => [PlaceStatus::Approved, 'en', 'en'],
        'rejected, Spanish' => [PlaceStatus::Rejected, 'es', 'es'],
        'rejected, English' => [PlaceStatus::Rejected, 'en', 'en'],
    ]);

    it('only says that the changes were saved when the place was already waiting', function (string $browser, string $locale) {
        $page = test()->followRedirects(updatePlace(placeInStatus(PlaceStatus::Pending), editedPlace(), browser: $browser));

        $page->assertSeeText(trans('places.mine.updated', [], $locale))->assertDontSeeText(trans('places.mine.updated_for_review', [], $locale));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('shows no message on the list when nothing was saved', function () {
        $place = placeToEdit();

        $page = test()->actingAs($place->owner)->withHeaders(['Accept-Language' => 'en'])->get('/my-places');

        $page->assertDontSeeText(trans('places.mine.updated', [], 'en'))->assertDontSeeText(trans('places.mine.updated_for_review', [], 'en'));
    });

    it('shows the message of a place that was waiting once as well', function () {
        $place = placeInStatus(PlaceStatus::Pending);

        test()->followRedirects(updatePlace($place, editedPlace(), browser: 'en'))->assertSeeText(trans('places.mine.updated', [], 'en'));

        test()->actingAs($place->owner)->withHeaders(['Accept-Language' => 'en'])->get('/my-places')->assertDontSeeText(trans('places.mine.updated', [], 'en'));
    });

    it('shows the message once, not every time the list is opened', function () {
        $place = placeInStatus(PlaceStatus::Approved);

        test()->followRedirects(updatePlace($place, editedPlace(), browser: 'en'))->assertSeeText(trans('places.mine.updated_for_review', [], 'en'));

        test()->actingAs($place->owner)->withHeaders(['Accept-Language' => 'en'])->get('/my-places')->assertDontSeeText(trans('places.mine.updated_for_review', [], 'en'));
    });
});

describe('who can save', function () {
    it('is refused to someone who is not logged in, and nothing is saved', function () {
        $place = placeToEdit();

        test()->put(route('places.update', $place), editedPlace())->assertRedirect(route('login'));

        expect($place->fresh()->name)->toBe('Los Coihues');
    });

    it('is refused to someone who has not verified the email, and nothing is saved', function () {
        $place = placeToEdit(owner: User::factory()->unverified()->create());

        updatePlace($place, editedPlace())->assertRedirect(route('verification.notice'));

        expect($place->fresh()->name)->toBe('Los Coihues');
    });

    it('is not found for someone who is not the owner, and nothing is saved', function (PlaceStatus $status) {
        $place = placeInStatus($status);

        updatePlace($place, editedPlace(), User::factory()->create())->assertNotFound();
        updatePlace($place, editedPlace(), User::factory()->create(['role' => 'admin']))->assertNotFound();

        expect($place->fresh()->name)->toBe('Los Coihues')->and($place->fresh()->status)->toBe($status);
    })->with(PlaceStatus::cases());
});

describe('a bad change', function () {
    it('is refused with the error on the field that failed, and nothing is saved', function (string $field, array $changes) {
        $place = placeToEdit();

        updatePlace($place, editedPlace($changes))->assertSessionHasErrors($field)->assertRedirect(route('places.edit', $place));

        $saved = $place->fresh();

        expect($saved->name)->toBe('Los Coihues')
            ->and($saved->latitude)->toBe(-39.2819)
            ->and($saved->services->pluck('slug')->sort()->values()->all())->toBe(['drinking-water', 'wifi']);
    })->with([
        'no name' => ['name', ['name' => '']],
        'a name of 256 characters' => ['name', ['name' => str_repeat('n', 256)]],
        'no description' => ['description', ['description' => '']],
        'a description of 2001 characters' => ['description', ['description' => str_repeat('d', 2001)]],
        'a type that does not exist' => ['type', ['type' => 'castle']],
        'a service that is not in the catalog' => ['services.0', ['services' => ['jacuzzi']]],
        'a latitude that is not a number' => ['latitude', ['latitude' => 'north']],
        'a latitude outside Chile' => ['latitude', ['latitude' => '40']],
        'a longitude outside Chile' => ['longitude', ['longitude' => '-60']],
    ]);

    it('says why the place is outside Chile, in the language of the person', function (string $browser, string $locale) {
        updatePlace(placeToEdit(), editedPlace(['latitude' => '40']), browser: $browser)
            ->assertSessionHasErrors(['latitude' => trans('places.create.latitude_outside', ['min' => config('places.bounds.south'), 'max' => config('places.bounds.north')], $locale)]);
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);
});

describe('the limit of proposals waiting for a moderator', function () {
    function fillQueueOf(User $owner, int $count): void
    {
        Place::factory()->count($count)->ownedBy($owner)->create();
    }

    it('refuses to send back to the moderators a place when the person already has five waiting, and keeps the place as it was', function (PlaceStatus $status) {
        $place = placeInStatus($status);
        fillQueueOf($place->owner, 5);

        updatePlace($place, editedPlace())->assertSessionHasErrors(['limit' => trans('places.create.limit_reached', ['max' => 5], 'es')]);

        expect($place->fresh()->status)->toBe($status)->and($place->fresh()->name)->toBe('Los Coihues');
    })->with([PlaceStatus::Approved, PlaceStatus::Rejected]);

    it('lets send it back when the person has four waiting, so it is the fifth', function () {
        $place = placeInStatus(PlaceStatus::Approved);
        fillQueueOf($place->owner, 4);

        updatePlace($place, editedPlace())->assertSessionHasNoErrors();

        expect($place->fresh()->status)->toBe(PlaceStatus::Pending);
    });

    it('lets edit a place that is already waiting, even with five waiting, because it adds none', function () {
        $place = placeInStatus(PlaceStatus::Pending);
        fillQueueOf($place->owner, 4);

        updatePlace($place, editedPlace())->assertSessionHasNoErrors();

        expect($place->fresh()->name)->toBe('Los Coihues del Sur');
    });

    it('does not count the places of other people', function () {
        $place = placeInStatus(PlaceStatus::Approved);
        fillQueueOf(User::factory()->create(), 5);

        updatePlace($place, editedPlace())->assertSessionHasNoErrors();
    });
});

describe('the limit of sends in a minute', function () {
    it('stops the sixth send of the same person, even when the earlier ones failed', function () {
        $place = placeToEdit();

        foreach (range(1, 5) as $attempt) {
            updatePlace($place, [])->assertStatus(302);
        }

        updatePlace($place, editedPlace())->assertStatus(429);

        expect($place->fresh()->name)->toBe('Los Coihues');
    });
});

describe('the way in from the list of places', function () {
    it('is a link to edit each place, in their language', function (string $browser, string $locale) {
        $first = placeToEdit(['name' => 'First place']);
        $second = placeToEdit(['name' => 'Second place'], $first->owner);

        $main = test()->actingAs($first->owner)->withHeaders(['Accept-Language' => $browser])->get('/my-places')->getContent();

        foreach ([$first, $second] as $place) {
            expect($main)->toMatch('#<a\b[^>]*\bhref="'.preg_quote(route('places.edit', $place), '#').'"[^>]*>\s*'.preg_quote(e(trans('places.mine.edit', [], $locale)), '#').'(?:\s|<)#');
        }
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('says which place it edits to someone who hears the links one by one', function () {
        $place = placeToEdit(['name' => 'First place']);

        $main = test()->actingAs($place->owner)->get('/my-places')->getContent();

        expect($main)->toMatch('#<a\b(?=[^>]*\bhref="'.preg_quote(route('places.edit', $place), '#').'")(?=[^>]*\baria-label="[^"]*First place[^"]*")[^>]*>#');
    });
});

describe('the texts of the edit', function () {
    it('exist in every language, written for people', function (string $key) {
        foreach (['es', 'en'] as $locale) {
            expect(trans($key, [], $locale))->not->toBe($key);
        }

        expect(trans($key, [], 'es'))->not->toBe(trans($key, [], 'en'));
    })->with(['places.edit.title', 'places.edit.submit', 'places.mine.edit', 'places.mine.updated', 'places.mine.updated_for_review']);
});

describe('the way back from the page of a place', function () {
    it('leads to the list of my places, where the person came from, and says so', function (string $browser, string $text) {
        $place = placeToEdit();
        preg_match('#<main.*?</main>#s', editPlacePage($place, browser: $browser)->getContent(), $main);

        expect($main[0] ?? '')->toMatch('#<a\b[^>]*href="'.preg_quote(route('places.mine'), '#').'"[^>]*>[^<]*(<svg.*?</svg>)?\s*'.preg_quote($text, '#').'\s*</a>#s')
            ->and($main[0] ?? '')->not->toContain('href="'.route('home').'"');
    })->with([['es', 'Volver a mis lugares'], ['en', 'Back to my places']]);
});
