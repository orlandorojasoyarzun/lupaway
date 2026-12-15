<?php

use App\Enums\PlaceStatus;
use App\Models\Place;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

/**
 * What the map of the home page asks for: the approved places inside the window the person is looking at. Anyone can
 * ask, so what it gives is only what is public.
 */
const LAKES_WINDOW = ['south' => -40.0, 'west' => -73.0, 'north' => -38.0, 'east' => -71.0];

function mapPlaces(array $window = LAKES_WINDOW, string $browser = 'es', ?User $as = null): TestResponse
{
    $request = $as ? test()->actingAs($as) : test();

    return $request->withHeaders(['Accept-Language' => $browser])->getJson('/map/places?'.http_build_query($window));
}

function placeOnMap(string $name, PlaceStatus $status = PlaceStatus::Approved, float $latitude = -39.28, float $longitude = -72.22, ?User $owner = null): Place
{
    $place = Place::factory()->at($latitude, $longitude)->create(['name' => $name, 'user_id' => $owner?->id])->fresh();
    $place->forceFill(['status' => $status])->save();

    return $place;
}

describe('who can ask', function () {
    it('is at /map/places', function () {
        expect(route('map.places', absolute: false))->toBe('/map/places');
    });

    it('is open to someone who is not logged in', function () {
        placeOnMap('Los Coihues');

        mapPlaces()->assertOk()->assertJsonCount(1, 'data');
    });

    it('is open to a person who is logged in, even without a verified email', function () {
        placeOnMap('Los Coihues');

        mapPlaces(as: User::factory()->unverified()->create())->assertOk()->assertJsonCount(1, 'data');
    });

    it('is a GET and nothing else', function () {
        test()->post('/map/places', LAKES_WINDOW)->assertStatus(405);
    });

    it('is limited by address, so nobody can empty the database asking for it again and again', function () {
        RateLimiter::clear('map');

        foreach (range(1, 120) as $ignored) {
            mapPlaces()->assertOk();
        }

        mapPlaces()->assertStatus(429);
    });

    it('counts each address on its own, so one visitor does not shut out the others', function () {
        foreach (range(1, 121) as $ignored) {
            mapPlaces();
        }

        test()->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])->getJson('/map/places?'.http_build_query(LAKES_WINDOW))->assertOk();
    });
});

describe('which places', function () {
    it('are only the approved ones, never the ones that wait or were rejected, even the own ones', function () {
        $owner = User::factory()->create();
        placeOnMap('Public');
        placeOnMap('Waiting', PlaceStatus::Pending, owner: $owner);
        placeOnMap('Rejected', PlaceStatus::Rejected, owner: $owner);

        expect(collect(mapPlaces(as: $owner)->json('data'))->pluck('name')->all())->toBe(['Public']);
    });

    it('are only the ones inside the window', function () {
        placeOnMap('Inside', latitude: -39.28, longitude: -72.22);
        placeOnMap('South', latitude: -41.3, longitude: -72.98);
        placeOnMap('West', latitude: -39.28, longitude: -74.5);

        expect(collect(mapPlaces()->json('data'))->pluck('name')->all())->toBe(['Inside']);
    });

    it('go in the same order every time', function () {
        foreach (['B', 'A', 'C'] as $name) {
            placeOnMap($name);
        }

        expect(collect(mapPlaces()->json('data'))->pluck('name')->all())->toBe(['B', 'A', 'C']);
    });

    it('are none, as an empty list and not as an error, where nothing is', function () {
        mapPlaces()->assertOk()->assertExactJson(['data' => [], 'truncated' => false]);
    });

    it('are cut at two hundred, and the answer says that there are more', function () {
        $now = now();
        DB::table('places')->insert(array_map(fn (int $number) => [
            'name' => "Place $number", 'slug' => "place-$number", 'description' => 'Flat gravel.', 'type' => 'campsite',
            'status' => 'approved', 'latitude' => -39.28, 'longitude' => -72.22, 'created_at' => $now, 'updated_at' => $now,
        ], range(1, 201)));

        $response = mapPlaces()->assertOk();

        expect($response->json('data'))->toHaveCount(200)->and($response->json('truncated'))->toBeTrue();
    });

    it('are not said to be cut when they all fit', function () {
        placeOnMap('One');

        expect(mapPlaces()->json('truncated'))->toBeFalse();
    });
});

describe('what is said of each place', function () {
    it('is only what the public sees: name, type, services and where it is', function () {
        placeOnMap('Los Coihues', owner: User::factory()->create(['email' => 'ana@example.com']));

        $place = mapPlaces()->json('data.0');

        expect(array_keys($place))->toEqualCanonicalizing(['name', 'type', 'type_label', 'services', 'latitude', 'longitude', 'url', 'photo']);
    });

    it('does not give away the owner, the status, the decision, the description or the ids', function () {
        $place = placeOnMap('Los Coihues', owner: User::factory()->create(['name' => 'Ana Dueña', 'email' => 'ana@example.com']));
        $place->forceFill(['reviewed_by' => User::factory()->create(['name' => 'Marta Moderadora'])->id, 'reviewed_at' => now()])->save();

        $body = mapPlaces()->getContent();

        foreach (['Ana', 'ana@example.com', 'Marta', 'status', 'rejection', 'reviewed', 'description', 'user_id', 'slug', '"id"'] as $secret) {
            expect($body)->not->toContain($secret);
        }
    });

    it('has the name, the type, the label of the type and the coordinates as the place has them', function () {
        placeOnMap('Los Coihues', latitude: -39.28191, longitude: -72.22791)->forceFill(['type' => 'campsite'])->save();

        expect(mapPlaces()->json('data.0'))->toMatchArray([
            'name' => 'Los Coihues', 'type' => 'campsite', 'type_label' => 'Camping', 'latitude' => -39.28191, 'longitude' => -72.22791,
        ]);
    });

    it('has the services, by name in the language of the browser, in alphabetical order', function () {
        $place = placeOnMap('Los Coihues');
        // Created in the opposite order to the alphabet, so only sorting puts them right.
        $electricity = Service::firstOrCreate(['slug' => 'electricity'])->id;
        $water = Service::firstOrCreate(['slug' => 'water'])->id;
        $place->services()->attach([$electricity, $water]);

        expect(mapPlaces(browser: 'es')->json('data.0.services'))->toBe(['Agua potable', 'Electricidad'])
            ->and(mapPlaces(browser: 'en')->json('data.0.services'))->toBe(['Drinking water', 'Electricity']);
    });

    it('has an empty list of services when there are none', function () {
        placeOnMap('Los Coihues');

        expect(mapPlaces()->json('data.0.services'))->toBe([]);
    });

    it('has the label of the type in the language of the browser', function () {
        placeOnMap('Los Coihues')->forceFill(['type' => 'wild_spot'])->save();

        expect(mapPlaces(browser: 'es')->json('data.0.type_label'))->toBe('Lugar libre')
            ->and(mapPlaces(browser: 'en')->json('data.0.type_label'))->not->toBe('Lugar libre');
    });

    it('does not ask the database again for the services of each place', function () {
        foreach (range(1, 5) as $number) {
            placeOnMap("Place $number")->services()->attach(Service::firstOrCreate(['slug' => 'water'])->id);
        }

        DB::enableQueryLog();
        mapPlaces()->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        // The places, their services and the services' catalog: the same for five places as for five hundred.
        expect($queries)->toBeLessThanOrEqual(4);
    });
});

describe('where the person goes from a place', function () {
    it('has the address of the page of the place', function () {
        $place = placeOnMap('Los Coihues');

        expect(mapPlaces()->json('data.0.url'))->toBe(route('places.show', $place));
    });

    it('has the address of the photo, with the mark of its version, when the place has one', function () {
        $place = placeOnMap('Los Coihues');
        $place->forceFill(['photo_path' => 'place-photos/map.webp'])->save();

        expect(mapPlaces()->json('data.0.photo'))->toBe($place->fresh()->photoUrl());
    });

    it('has no photo when the place has none', function () {
        placeOnMap('Los Coihues');

        expect(mapPlaces()->json('data.0.photo'))->toBeNull();
    });

    it('does not say where the file of the photo is kept', function () {
        placeOnMap('Los Coihues')->forceFill(['photo_path' => 'place-photos/secret-name.webp'])->save();

        expect(mapPlaces()->getContent())->not->toContain('secret-name')->not->toContain('place-photos');
    });
});

describe('the window', function () {
    it('is refused when something is missing or is not a number', function (array $window, string $field) {
        // One message and not several, so the first rule that fails is the only one that speaks.
        mapPlaces($window)->assertStatus(422)->assertJsonValidationErrors([$field])->assertJsonCount(1, "errors.$field");
    })->with([
        'nothing' => [[], 'south'],
        'no south' => [['west' => -73, 'north' => -38, 'east' => -71], 'south'],
        'no east' => [['south' => -40, 'west' => -73, 'north' => -38], 'east'],
        'text' => [['south' => 'abc', 'west' => -73, 'north' => -38, 'east' => -71], 'south'],
        'list' => [['south' => [1], 'west' => -73, 'north' => -38, 'east' => -71], 'south'],
        'infinite' => [['south' => -40, 'west' => 'INF', 'north' => -38, 'east' => -71], 'west'],
    ]);

    it('is refused when it is turned over, south over north or west over east', function (array $window, string $field) {
        mapPlaces($window)->assertStatus(422)->assertJsonValidationErrors([$field]);
    })->with([
        'south over north' => [['south' => -38.0, 'west' => -73.0, 'north' => -40.0, 'east' => -71.0], 'south'],
        'west over east' => [['south' => -40.0, 'west' => -71.0, 'north' => -38.0, 'east' => -73.0], 'west'],
    ]);

    it('is refused when it is out of the world', function (array $window, string $field) {
        mapPlaces($window)->assertStatus(422)->assertJsonValidationErrors([$field]);
    })->with([
        'latitude' => [['south' => -91.0, 'west' => -73.0, 'north' => -38.0, 'east' => -71.0], 'south'],
        'north' => [['south' => -40.0, 'west' => -73.0, 'north' => 91.0, 'east' => -71.0], 'north'],
        'west' => [['south' => -40.0, 'west' => -181.0, 'north' => -38.0, 'east' => -71.0], 'west'],
        'east' => [['south' => -40.0, 'west' => -73.0, 'north' => -38.0, 'east' => 181.0], 'east'],
    ]);

    it('is accepted as small as a point and as big as the world', function (array $window) {
        mapPlaces($window)->assertOk();
    })->with([
        'a point' => [['south' => -39.0, 'west' => -72.0, 'north' => -39.0, 'east' => -72.0]],
        'the world' => [['south' => -90.0, 'west' => -180.0, 'north' => 90.0, 'east' => 180.0]],
    ]);

    it('is an answer in JSON for errors too, even if the browser does not ask for JSON', function () {
        test()->get('/map/places')->assertStatus(422)->assertHeader('Content-Type', 'application/json');
    });
});

/**
 * One approved place of the given type inside the window.
 */
function typedPlaceOnMap(string $name, string $type): Place
{
    $place = Place::factory()->at(-39.28, -72.22)->create(['name' => $name, 'type' => $type]);
    $place->forceFill(['status' => PlaceStatus::Approved])->save();

    return $place;
}

describe('the types of place that are asked for', function () {
    beforeEach(function () {
        foreach (['campsite', 'wild_spot', 'service_area', 'motorhome_park'] as $type) {
            typedPlaceOnMap("A $type", $type);
        }
    });

    $names = fn (array $query) => collect(test()->getJson('/map/places?'.http_build_query(LAKES_WINDOW + $query))->json('data'))->pluck('type')->sort()->values()->all();

    it('are all of them when none is said', function () use ($names) {
        expect($names([]))->toBe(['campsite', 'motorhome_park', 'service_area', 'wild_spot']);
    });

    it('are the one that is said, and no other', function () use ($names) {
        expect($names(['types' => 'campsite']))->toBe(['campsite']);
    });

    it('are the ones that are said, separated by commas', function () use ($names) {
        expect($names(['types' => 'wild_spot,service_area']))->toBe(['service_area', 'wild_spot']);
    });

    it('are all of them when the list is empty, as the address of a page that has none', function () use ($names) {
        expect($names(['types' => '']))->toBe(['campsite', 'motorhome_park', 'service_area', 'wild_spot']);
    });

    it('are said once, even if the list says a type twice', function () use ($names) {
        expect($names(['types' => 'campsite,campsite']))->toBe(['campsite']);
    });

    it('are refused with JSON when a type does not exist, so a typo is not mistaken for no places', function (string $types) {
        test()->getJson('/map/places?'.http_build_query(LAKES_WINDOW + ['types' => $types]))
            ->assertStatus(422)->assertJsonValidationErrors(['types']);
    })->with(['unknown' => 'campsite,nope', 'only unknown' => 'nope', 'in capitals' => 'CAMPSITE', 'with a space' => 'campsite, wild_spot', 'with a hole' => 'campsite,,wild_spot']);

    it('are refused when they are not a text, such as a list in the address', function () {
        test()->getJson('/map/places?'.http_build_query(LAKES_WINDOW).'&types[]=campsite')->assertStatus(422)->assertJsonValidationErrors(['types']);
    });

    it('are chosen before the cut at two hundred, so a type with few places is not hidden by one with many', function () {
        $now = now();
        DB::table('places')->insert(array_map(fn (int $number) => [
            'name' => "Many $number", 'slug' => "many-$number", 'description' => 'Flat gravel.', 'type' => 'campsite',
            'status' => 'approved', 'latitude' => -39.28, 'longitude' => -72.22, 'created_at' => $now, 'updated_at' => $now,
        ], range(1, 201)));

        $response = test()->getJson('/map/places?'.http_build_query(LAKES_WINDOW + ['types' => 'wild_spot']))->assertOk();

        expect($response->json('data'))->toHaveCount(1)
            ->and($response->json('data.0.type'))->toBe('wild_spot')
            ->and($response->json('truncated'))->toBeFalse();
    });

    it('do not make a place that is not approved appear', function () use ($names) {
        $place = typedPlaceOnMap('Waiting', 'campsite');
        $place->forceFill(['status' => PlaceStatus::Pending])->save();

        expect(count($names(['types' => 'campsite'])))->toBe(1);
    });
});
