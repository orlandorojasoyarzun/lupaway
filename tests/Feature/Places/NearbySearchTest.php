<?php

use App\Models\Place;

// Searching from the centre of Pucón. Distances in a straight line:
// Villarrica 23.6 km, Licán Ray 28.0 km, Coñaripe 33.7 km, Temuco 81.9 km, Puerto Montt 257 km.
const PUCON = [-39.2823, -71.9542];

function approvedPlaceAt(string $name, float $latitude, float $longitude): Place
{
    $place = Place::create([
        'name' => $name,
        'description' => 'Flat gravel pitches next to the river.',
        'type' => 'motorhome_park',
        'latitude' => $latitude,
        'longitude' => $longitude,
    ]);

    $place->forceFill(['status' => 'approved'])->save();

    return $place;
}

function southernPlaces(): void
{
    approvedPlaceAt('Temuco', -38.7359, -72.5904);
    approvedPlaceAt('Villarrica', -39.2857, -72.2279);
    approvedPlaceAt('Puerto Montt', -41.4689, -72.9411);
    approvedPlaceAt('Licán Ray', -39.4894, -72.1403);
    approvedPlaceAt('Coñaripe', -39.5833, -72.0);
}

// Independent of PostGIS, so the test does not just repeat what the database says.
function straightLineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

    return 2 * 6371.0088 * asin(sqrt($a));
}

describe('places near a point', function () {
    it('are the ones inside the radius, given in kilometres', function () {
        southernPlaces();

        $names = Place::near(...PUCON, radiusKm: 30)->pluck('name')->sort()->values()->all();

        expect($names)->toBe(['Licán Ray', 'Villarrica']);
    });

    it('grow with the radius', function () {
        southernPlaces();

        expect(Place::near(...PUCON, radiusKm: 10)->count())->toBe(0)
            ->and(Place::near(...PUCON, radiusKm: 30)->count())->toBe(2)
            ->and(Place::near(...PUCON, radiusKm: 40)->count())->toBe(3)
            ->and(Place::near(...PUCON, radiusKm: 100)->count())->toBe(4);
    });

    it('come nearest first', function () {
        southernPlaces();

        $names = Place::near(...PUCON, radiusKm: 100)->pluck('name')->all();

        expect($names)->toBe(['Villarrica', 'Licán Ray', 'Coñaripe', 'Temuco']);
    });

    it('carry their distance in metres', function () {
        approvedPlaceAt('Villarrica', -39.2857, -72.2279);

        $place = Place::near(...PUCON, radiusKm: 30)->first();

        $expectedMetres = straightLineKm(...PUCON, ...[-39.2857, -72.2279]) * 1000;

        expect($place->distance_m)->toBeFloat()
            // PostGIS measures on the real Earth shape and the test on a sphere: about 0.5 % apart at most.
            ->and($place->distance_m)->toEqualWithDelta($expectedMetres, $expectedMetres * 0.005);
    });

    it('are at distance zero when they sit on the searched point', function () {
        approvedPlaceAt('Right here', ...PUCON);

        expect(Place::near(...PUCON, radiusKm: 1)->first()->distance_m)->toBe(0.0);
    });

    it('keep all the normal place data', function () {
        approvedPlaceAt('Villarrica', -39.2857, -72.2279);

        $place = Place::near(...PUCON, radiusKm: 30)->first();

        expect($place->name)->toBe('Villarrica')
            ->and($place->slug)->toBe('villarrica')
            ->and($place->type->value)->toBe('motorhome_park');
    });

    it('can be limited to the approved ones without losing the distance', function () {
        approvedPlaceAt('Villarrica', -39.2857, -72.2279);
        Place::create([
            'name' => 'Pending one',
            'description' => 'Not reviewed yet.',
            'type' => 'campsite',
            'latitude' => -39.2857,
            'longitude' => -72.2279,
        ]);

        $places = Place::approved()->near(...PUCON, radiusKm: 30)->get();

        expect($places->pluck('name')->all())->toBe(['Villarrica'])
            ->and($places->first()->distance_m)->toBeFloat();
    });

    it('are none when nothing is around', function () {
        approvedPlaceAt('Puerto Montt', -41.4689, -72.9411);

        expect(Place::near(...PUCON, radiusKm: 30)->get())->toBeEmpty();
    });
});
