<?php

use App\Models\Place;
use App\Models\Service;

// Shared by the place search tests, so each file can run on its own.

// Searching from the centre of Pucón, as latitude and longitude.
const PUCON = [-39.2823, -71.9542];

function placeWithStatusAt(string $status, string $name, float $latitude, float $longitude, string $type = 'motorhome_park'): Place
{
    $place = Place::create([
        'name' => $name,
        'description' => 'Flat gravel pitches next to the river.',
        'type' => $type,
        'latitude' => $latitude,
        'longitude' => $longitude,
    ]);

    // status is not mass assignable, so tests set it the way moderation will.
    $place->forceFill(['status' => $status])->save();

    return $place;
}

function approvedPlaceAt(string $name, float $latitude, float $longitude, string $type = 'motorhome_park'): Place
{
    return placeWithStatusAt('approved', $name, $latitude, $longitude, $type);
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

/**
 * @param  array<int, string>  $slugs
 */
function offering(Place $place, array $slugs): Place
{
    foreach ($slugs as $slug) {
        $service = Service::firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug)]);
        $place->services()->attach($service);
    }

    return $place;
}
