<?php

use Illuminate\Support\Facades\DB;

it('has the PostGIS extension enabled in the database', function () {
    $version = DB::selectOne('select postgis_version() as version')->version;

    expect($version)->toBeString()->not->toBeEmpty();
});

it('calculates the distance in meters between two points in southern Chile', function () {
    // Puerto Montt -> Valdivia, in a straight line (~180 km).
    $meters = DB::selectOne(
        'select ST_Distance(
            ST_SetSRID(ST_MakePoint(-72.9411, -41.4717), 4326)::geography,
            ST_SetSRID(ST_MakePoint(-73.2459, -39.8142), 4326)::geography
        ) as meters'
    )->meters;

    expect((float) $meters)->toBeBetween(175_000, 190_000);
});

// Production runs on PostgreSQL 18 with PostGIS 3.7 (the Postgres service of Railway). What is tested here, in the editor and
// in the continuous integration has to be the same major version, so nothing works here and breaks there.
it('runs on the same major version of PostgreSQL as production', function () {
    $major = intdiv((int) DB::selectOne('show server_version_num')->server_version_num, 10000);

    expect($major)->toBe(18);
});

it('has a PostGIS that is at least the 3.6 line', function () {
    $version = DB::selectOne('select postgis_lib_version() as version')->version;

    expect(version_compare($version, '3.6.0', '>='))->toBeTrue();
});
