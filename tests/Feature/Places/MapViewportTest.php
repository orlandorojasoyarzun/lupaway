<?php

use App\Models\Place;
use Illuminate\Support\Facades\DB;

// A map window around Villarrica, Licán Ray and Pucón: south, west, north, east.
const LAKE_DISTRICT = [-39.5, -72.3, -39.2, -71.9];

describe('places inside the visible map', function () {
    it('are the ones within the window', function () {
        southernPlaces();
        approvedPlaceAt('Pucón', -39.2823, -71.9542);

        $names = Place::withinBounds(...LAKE_DISTRICT)->pluck('name')->sort()->values()->all();

        // Coñaripe is south of the window, Temuco north of it, Puerto Montt far away.
        expect($names)->toBe(['Licán Ray', 'Pucón', 'Villarrica']);
    });

    it('include a place sitting exactly on the edge', function () {
        approvedPlaceAt('South-west corner', -39.5, -72.3);
        approvedPlaceAt('North-east corner', -39.2, -71.9);

        expect(Place::withinBounds(...LAKE_DISTRICT)->count())->toBe(2);
    });

    it('leave out a place just beyond each edge', function (float $latitude, float $longitude) {
        approvedPlaceAt('Just outside', $latitude, $longitude);

        expect(Place::withinBounds(...LAKE_DISTRICT)->count())->toBe(0);
    })->with([
        'south' => [-39.5001, -72.0],
        'north' => [-39.1999, -72.0],
        'west' => [-39.3, -72.3001],
        'east' => [-39.3, -71.8999],
    ]);

    it('shrink when the window shrinks', function () {
        southernPlaces();

        $wide = Place::withinBounds(-40.0, -73.0, -38.0, -71.0)->count();
        $narrow = Place::withinBounds(-39.3, -72.3, -39.2, -72.2)->count();

        // Puerto Montt (-41.5) is south of the wide window too.
        expect($wide)->toBe(4)
            ->and($narrow)->toBe(1);
    });

    it('are none when the window is empty', function () {
        southernPlaces();

        expect(Place::withinBounds(-45.0, -75.0, -44.0, -74.0)->get())->toBeEmpty();
    });

    it('can be limited to the approved ones', function () {
        approvedPlaceAt('Villarrica', -39.2857, -72.2279);
        Place::create([
            'name' => 'Pending one',
            'description' => 'Not reviewed yet.',
            'type' => 'campsite',
            'latitude' => -39.2857,
            'longitude' => -72.2279,
        ]);

        $names = Place::approved()->withinBounds(...LAKE_DISTRICT)->pluck('name')->all();

        expect($names)->toBe(['Villarrica']);
    });

    it('keep all the normal place data', function () {
        approvedPlaceAt('Villarrica', -39.2857, -72.2279);

        $place = Place::withinBounds(...LAKE_DISTRICT)->first();

        expect($place->name)->toBe('Villarrica')
            ->and($place->slug)->toBe('villarrica')
            ->and($place->latitude)->toBe(-39.2857);
    });

    it('still work when a zoomed-out map reaches past the edges of the world', function () {
        southernPlaces();

        expect(Place::withinBounds(-95.0, -200.0, 95.0, 200.0)->count())->toBe(5);
    });

    it('still work when a small window sticks out past the south or north pole', function () {
        approvedPlaceAt('Villarrica', -39.2857, -72.2279);

        expect(Place::withinBounds(-95.0, -72.3, -39.2, -71.9)->count())->toBe(1)
            ->and(Place::withinBounds(-39.5, -72.3, 95.0, -71.9)->count())->toBe(1);
    });

    it('still work when a small window sticks out past the 180th meridian', function () {
        approvedPlaceAt('Far east', -39.3, 179.5);
        approvedPlaceAt('Far west', -39.3, -179.5);

        expect(Place::withinBounds(-39.5, 179.0, -39.2, 190.0)->pluck('name')->all())->toBe(['Far east'])
            ->and(Place::withinBounds(-39.5, -190.0, -39.2, -179.0)->pluck('name')->all())->toBe(['Far west']);
    });

    it('refuse a window whose south is above its north', function () {
        Place::withinBounds(-39.2, -72.3, -39.5, -71.9);
    })->throws(InvalidArgumentException::class);

    it('refuse a window whose west is east of its east', function () {
        // Windows crossing the 180° meridian are not supported: nothing in Chile needs them.
        Place::withinBounds(-39.5, -71.9, -39.2, -72.3);
    })->throws(InvalidArgumentException::class);
});

describe('spatial searches', function () {
    it('use the spatial index instead of reading every place', function (string $search) {
        southernPlaces();

        // With so few rows Postgres would scan the table anyway; forbidding that shows
        // whether the index is even usable by the query.
        DB::statement('SET LOCAL enable_seqscan = off');

        $query = match ($search) {
            'near' => Place::near(-39.2823, -71.9542, radiusKm: 30),
            'bounds' => Place::withinBounds(...LAKE_DISTRICT),
        };

        $plan = collect(DB::select('EXPLAIN '.$query->toSql(), $query->getBindings()))
            ->pluck('QUERY PLAN')->implode("\n");

        expect($plan)->toContain('places_location_gist');
    })->with(['near', 'bounds']);
});
