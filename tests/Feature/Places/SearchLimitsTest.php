<?php

use App\Search\PlaceSearch;
use Illuminate\Support\Facades\DB;

// From the centre of Pucón: Villarrica 23.6 km, Osorno 175 km, Puerto Varas 243 km.

function manyApprovedPlaces(int $count): void
{
    $now = now();

    DB::table('places')->insert(array_map(fn (int $number) => [
        'name' => "Place {$number}",
        'slug' => "place-{$number}",
        'description' => 'Flat gravel pitches next to the river.',
        'type' => 'campsite',
        'status' => 'approved',
        'latitude' => -39.2857,
        'longitude' => -72.2279,
        'created_at' => $now,
        'updated_at' => $now,
    ], range(1, $count)));
}

describe('search radius', function () {
    it('is limited to the maximum, however big a radius is asked for', function () {
        approvedPlaceAt('Villarrica', -39.2857, -72.2279);
        approvedPlaceAt('Osorno', -40.5739, -73.1332);
        approvedPlaceAt('Puerto Varas', -41.3195, -72.9855);

        $names = PlaceSearch::new()->near(...PUCON, radiusKm: 5000)->get()->pluck('name')->all();

        // Puerto Varas is 243 km away: past the maximum, so "all of Chile" does not reach it.
        expect(PlaceSearch::MAX_RADIUS_KM)->toBe(200)
            ->and($names)->toBe(['Villarrica', 'Osorno']);
    });

    it('still reaches everything inside the maximum', function () {
        approvedPlaceAt('Osorno', -40.5739, -73.1332);

        expect(PlaceSearch::new()->near(...PUCON, radiusKm: 200)->get())->toHaveCount(1);
    });

    it('must be more than zero', function (float $radius) {
        PlaceSearch::new()->near(...PUCON, radiusKm: $radius);
    })->with([
        'zero' => 0.0,
        'negative' => -5.0,
    ])->throws(InvalidArgumentException::class);
});

describe('number of results', function () {
    it('is limited to the maximum by default', function () {
        manyApprovedPlaces(PlaceSearch::MAX_RESULTS + 1);

        expect(PlaceSearch::MAX_RESULTS)->toBe(200)
            ->and(PlaceSearch::new()->get())->toHaveCount(PlaceSearch::MAX_RESULTS);
    });

    it('also applies to area searches', function () {
        manyApprovedPlaces(PlaceSearch::MAX_RESULTS + 1);

        expect(PlaceSearch::new()->near(...PUCON, radiusKm: 50)->get())->toHaveCount(PlaceSearch::MAX_RESULTS)
            ->and(PlaceSearch::new()->within(-40, -73, -39, -72)->get())->toHaveCount(PlaceSearch::MAX_RESULTS);
    });

    it('can be made smaller by the caller', function () {
        manyApprovedPlaces(10);

        expect(PlaceSearch::new()->limit(3)->get())->toHaveCount(3);
    });

    it('can not be made bigger than the maximum by the caller', function () {
        manyApprovedPlaces(PlaceSearch::MAX_RESULTS + 1);

        expect(PlaceSearch::new()->limit(5000)->get())->toHaveCount(PlaceSearch::MAX_RESULTS);
    });

    it('must be at least one', function (int $limit) {
        PlaceSearch::new()->limit($limit);
    })->with([
        'zero' => 0,
        'negative' => -1,
    ])->throws(InvalidArgumentException::class);

    it('keeps the nearest places when a nearby search is cut', function () {
        approvedPlaceAt('Osorno', -40.5739, -73.1332);
        approvedPlaceAt('Villarrica', -39.2857, -72.2279);
        approvedPlaceAt('Temuco', -38.7359, -72.5904);

        $names = PlaceSearch::new()->near(...PUCON, radiusKm: 200)->limit(2)->get()->pluck('name')->all();

        expect($names)->toBe(['Villarrica', 'Temuco']);
    });

    it('cuts in the same way every time when there is no distance to order by', function () {
        manyApprovedPlaces(10);

        $first = PlaceSearch::new()->limit(3)->get()->pluck('slug')->all();
        $again = PlaceSearch::new()->limit(3)->get()->pluck('slug')->all();

        expect($first)->toBe(['place-1', 'place-2', 'place-3'])
            ->and($again)->toBe($first);
    });

    it('is applied after the filters, not before', function () {
        manyApprovedPlaces(5);
        approvedPlaceAt('The only hotel-like one', -39.3, -72.0, 'service_area');

        expect(PlaceSearch::new()->ofType('service_area')->limit(2)->get())->toHaveCount(1);
    });
});
