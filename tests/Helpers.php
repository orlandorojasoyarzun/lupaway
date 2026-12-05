<?php

use App\Models\Place;

// Shared by the place search tests, so each file can run on its own.

function approvedPlaceAt(string $name, float $latitude, float $longitude): Place
{
    $place = Place::create([
        'name' => $name,
        'description' => 'Flat gravel pitches next to the river.',
        'type' => 'motorhome_park',
        'latitude' => $latitude,
        'longitude' => $longitude,
    ]);

    // status is not mass assignable, so tests set it the way moderation will.
    $place->forceFill(['status' => 'approved'])->save();

    return $place;
}

// Real places of the south, at these straight-line distances from the centre of Pucón:
// Villarrica 23.6 km, Licán Ray 28.0 km, Coñaripe 33.7 km, Temuco 81.9 km, Puerto Montt 257 km.
function southernPlaces(): void
{
    approvedPlaceAt('Temuco', -38.7359, -72.5904);
    approvedPlaceAt('Villarrica', -39.2857, -72.2279);
    approvedPlaceAt('Puerto Montt', -41.4689, -72.9411);
    approvedPlaceAt('Licán Ray', -39.4894, -72.1403);
    approvedPlaceAt('Coñaripe', -39.5833, -72.0);
}
