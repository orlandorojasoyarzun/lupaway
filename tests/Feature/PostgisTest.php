<?php

use Illuminate\Support\Facades\DB;

it('tiene la extensión PostGIS activa en la base de datos', function () {
    $version = DB::selectOne('select postgis_version() as version')->version;

    expect($version)->toBeString()->not->toBeEmpty();
});

it('calcula la distancia en metros entre dos puntos del sur de Chile', function () {
    // Puerto Montt -> Valdivia, en línea recta (~ 180 km).
    $meters = DB::selectOne(
        'select ST_Distance(
            ST_SetSRID(ST_MakePoint(-72.9411, -41.4717), 4326)::geography,
            ST_SetSRID(ST_MakePoint(-73.2459, -39.8142), 4326)::geography
        ) as meters'
    )->meters;

    expect((float) $meters)->toBeBetween(175_000, 190_000);
});
