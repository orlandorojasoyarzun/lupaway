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
