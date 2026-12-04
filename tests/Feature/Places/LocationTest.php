<?php

use App\Models\Place;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function placeAt(float $latitude, float $longitude, string $name = 'Los Coihues'): Place
{
    return Place::create([
        'name' => $name,
        'description' => 'Flat gravel pitches next to the river.',
        'type' => 'motorhome_park',
        'latitude' => $latitude,
        'longitude' => $longitude,
    ]);
}

describe('location', function () {
    it('stores latitude and longitude and gives them back', function () {
        $place = placeAt(-39.2819, -71.9755);

        $place = Place::find($place->id);

        expect($place->latitude)->toBe(-39.2819)
            ->and($place->longitude)->toBe(-71.9755);
    });

    it('keeps a real geographic point for spatial queries', function () {
        $place = placeAt(-39.2819, -71.9755);

        $row = DB::selectOne(
            'select pg_typeof(location)::text as type, ST_SRID(location::geometry) as srid,
                    ST_Y(location::geometry) as lat, ST_X(location::geometry) as lng
             from places where id = ?',
            [$place->id],
        );

        expect($row->type)->toBe('geography')
            ->and($row->srid)->toBe(4326)
            ->and($row->lat)->toBe(-39.2819)
            ->and($row->lng)->toBe(-71.9755);
    });

    it('moves the point when the coordinates change', function () {
        $place = placeAt(-39.2819, -71.9755);

        $place->update(['latitude' => -41.4689, 'longitude' => -72.9411]);

        $row = DB::selectOne(
            'select ST_Y(location::geometry) as lat, ST_X(location::geometry) as lng from places where id = ?',
            [$place->id],
        );

        expect($row->lat)->toBe(-41.4689)
            ->and($row->lng)->toBe(-72.9411);
    });

    it('cannot be left out', function () {
        expect(fn () => DB::transaction(fn () => Place::create([
            'name' => 'Los Coihues',
            'description' => 'Flat gravel pitches next to the river.',
            'type' => 'motorhome_park',
        ])))->toThrow(QueryException::class);
    });

    it('has a spatial index, so map searches stay fast as places grow', function () {
        $definitions = collect(DB::select("select indexdef from pg_indexes where tablename = 'places'"))
            ->pluck('indexdef');

        expect($definitions->contains(fn ($definition) => str_contains($definition, 'USING gist (location)')))
            ->toBeTrue();
    });
});

describe('impossible coordinates', function () {
    it('are refused', function (float $latitude, float $longitude) {
        expect(fn () => DB::transaction(fn () => placeAt($latitude, $longitude)))
            ->toThrow(QueryException::class);

        expect(Place::count())->toBe(0);
    })->with([
        'latitude above 90' => [90.1, -71.0],
        'latitude below -90' => [-90.1, -71.0],
        'longitude above 180' => [-39.0, 180.1],
        'longitude below -180' => [-39.0, -180.1],
    ]);

    it('are refused when moving an existing place too', function () {
        $place = placeAt(-39.2819, -71.9755);

        expect(fn () => DB::transaction(fn () => $place->update(['latitude' => 120])))
            ->toThrow(QueryException::class);

        expect($place->fresh()->latitude)->toBe(-39.2819);
    });

    it('include the edges of the map, which are valid', function (float $latitude, float $longitude) {
        expect(placeAt($latitude, $longitude)->exists)->toBeTrue();
    })->with([
        'north pole' => [90.0, 0.0],
        'south pole' => [-90.0, 0.0],
        'east edge' => [0.0, 180.0],
        'west edge' => [0.0, -180.0],
    ]);
});
