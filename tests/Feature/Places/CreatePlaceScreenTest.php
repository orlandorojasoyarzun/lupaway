<?php

use App\Enums\PlaceType;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\ServiceSeeder;
use Illuminate\Testing\TestResponse;

/**
 * The page of the form to propose a place, seen by someone who can use it.
 */
function createPlacePage(string $browser = 'es', ?User $user = null): TestResponse
{
    $user ??= User::factory()->create();

    return test()->actingAs($user)->withHeaders(['Accept-Language' => $browser])->get('/places/create');
}

/**
 * The form of that page, as the HTML of its main area.
 */
function createPlaceForm(string $browser = 'es'): string
{
    test()->seed(ServiceSeeder::class);

    preg_match('#<main.*?</main>#s', createPlacePage($browser)->getContent(), $main);

    return $main[0] ?? '';
}

describe('who can open it', function () {
    it('is at /places/create', function () {
        expect(route('places.create', absolute: false))->toBe('/places/create');
    });

    it('sends someone who is not logged in to the log in screen', function () {
        test()->get('/places/create')->assertRedirect(route('login'));
    });

    it('sends someone who has not verified the email to the notice that asks for it', function () {
        createPlacePage(user: User::factory()->unverified()->create())->assertRedirect(route('verification.notice'));
    });

    it('opens for someone with a verified email, in their language', function (string $browser, string $locale) {
        createPlacePage($browser)
            ->assertOk()
            ->assertSee('<html lang="'.$locale.'"', false)
            ->assertSee('<h1', false)
            ->assertSeeText(trans('places.create.title', [], $locale));
    })->with([
        'Spanish browser' => ['es-CL,es;q=0.9', 'es'],
        'English browser' => ['en-US,en;q=0.9', 'en'],
    ]);
});

describe('the form', function () {
    it('sends a POST with a token, never a GET', function () {
        expect(createPlaceForm())->toMatch('#<form method="POST" action="'.preg_quote(route('places.store'), '#').'"[^>]*>(?:(?!</form>).)*name="_token"#s');
    });

    it('has the name, with a label that points to it and a limit of length', function () {
        $form = createPlaceForm();

        expect($form)->toMatch('#<input\b(?=[^>]*\btype="text")(?=[^>]*\bname="name")(?=[^>]*\bid="name")(?=[^>]*\bmaxlength="255")(?=[^>]*\brequired\b)[^>]*>#')
            ->and($form)->toMatch('#<label\b[^>]*\bfor="name"[^>]*>\s*'.preg_quote(trans('places.create.name', [], 'es'), '#').'\s*</label>#');
    });

    it('has the description, with a label that points to it and a limit of length', function () {
        $form = createPlaceForm();

        expect($form)->toMatch('#<textarea\b(?=[^>]*\bname="description")(?=[^>]*\bid="description")(?=[^>]*\bmaxlength="2000")(?=[^>]*\brequired\b)[^>]*>#')
            ->and($form)->toMatch('#<label\b[^>]*\bfor="description"[^>]*>\s*'.preg_quote(trans('places.create.description', [], 'es'), '#').'\s*</label>#');
    });

    it('has a dropdown for the type, with the types of the application and not a text to type', function (string $browser, string $locale) {
        $form = createPlaceForm($browser);

        preg_match('#<select\b(?=[^>]*\bname="type")(?=[^>]*\bid="type")(?=[^>]*\brequired\b)[^>]*>(.*?)</select>#s', $form, $select);

        expect($select)->not->toBeEmpty();

        preg_match_all('#<option\b[^>]*\bvalue="([^"]*)"[^>]*>\s*(.*?)\s*</option>#s', $select[1], $options, PREG_SET_ORDER);

        $listed = collect($options)->mapWithKeys(fn ($option) => [$option[1] => html_entity_decode($option[2])]);

        // The first one is not a type: it asks the person to choose, so a type is never picked by accident.
        expect($listed->keys()->first())->toBe('')
            ->and($listed->first())->toBe(trans('places.create.type_placeholder', [], $locale))
            ->and($listed->except('')->all())->toBe(collect(PlaceType::cases())->mapWithKeys(fn ($type) => [$type->value => trans("place_types.$type->value", [], $locale)])->all());

        expect($form)->toMatch('#<label\b[^>]*\bfor="type"[^>]*>\s*'.preg_quote(trans('places.create.type', [], $locale), '#').'\s*</label>#');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('has a checkbox for each service of the catalog, named in the language of the person', function (string $browser, string $locale) {
        $form = createPlaceForm($browser);

        expect($form)->toMatch('#<fieldset\b[^>]*>\s*<legend\b[^>]*>\s*'.preg_quote(trans('places.create.services', [], $locale), '#').'\s*</legend>#');

        $services = Service::all();

        expect($services)->not->toBeEmpty();

        foreach ($services as $service) {
            expect($form)->toMatch('#<input\b(?=[^>]*\btype="checkbox")(?=[^>]*\bname="services\[\]")(?=[^>]*\bvalue="'.preg_quote($service->slug, '#').'")(?=[^>]*\bid="service-'.preg_quote($service->slug, '#').'")[^>]*>#')
                ->and($form)->toMatch('#<label\b[^>]*\bfor="service-'.preg_quote($service->slug, '#').'"[^>]*>\s*'.preg_quote(e($service->fresh()->label()), '#').'\s*</label>#');
        }

        expect(preg_match_all('#name="services\[\]"#', $form))->toBe($services->count());
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('has the latitude and the longitude as numbers, each with a label that points to it', function (string $field) {
        $form = createPlaceForm();

        expect($form)->toMatch('#<input\b(?=[^>]*\btype="number")(?=[^>]*\bname="'.$field.'")(?=[^>]*\bid="'.$field.'")(?=[^>]*\bstep="any")(?=[^>]*\binputmode="decimal")(?=[^>]*\brequired\b)[^>]*>#')
            ->and($form)->toMatch('#<label\b[^>]*\bfor="'.$field.'"[^>]*>\s*'.preg_quote(trans("places.create.$field", [], 'es'), '#').'\s*</label>#');
    })->with(['latitude', 'longitude']);

    it('has the button, in the language of the person', function (string $browser, string $locale) {
        expect(createPlaceForm($browser))->toMatch('#<button\b[^>]*type="submit"[^>]*>\s*'.preg_quote(trans('places.create.submit', [], $locale), '#').'\s*</button>#');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('does not offer a status, an owner or a slug, which the person must never choose', function () {
        expect(createPlaceForm())->not->toMatch('#name="(?:status|user_id|slug)"#');
    });
});
