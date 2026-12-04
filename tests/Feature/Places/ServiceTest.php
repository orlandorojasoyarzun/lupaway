<?php

use App\Models\Place;
use App\Models\Service;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

function aPlace(string $name = 'Los Coihues'): Place
{
    return Place::create([
        'name' => $name,
        'description' => 'Flat gravel pitches next to the river.',
        'type' => 'motorhome_park',
        'latitude' => -39.2819,
        'longitude' => -71.9755,
    ]);
}

function aService(string $slug = 'water', string $name = 'Fresh water'): Service
{
    return Service::create(['slug' => $slug, 'name' => $name]);
}

it('lets a place offer several services', function () {
    $place = aPlace();

    $place->services()->attach([aService('water')->id, aService('electricity', 'Electricity')->id]);

    expect($place->fresh()->services->pluck('slug')->sort()->values()->all())
        ->toBe(['electricity', 'water']);
});

it('lets a service be offered by several places', function () {
    $water = aService('water');

    aPlace('Los Coihues')->services()->attach($water);
    aPlace('El Bosque')->services()->attach($water);

    expect($water->fresh()->places)->toHaveCount(2);
});

it('does not record the same service twice for one place', function () {
    $place = aPlace();
    $water = aService('water');

    $place->services()->attach($water);

    expect(fn () => DB::transaction(fn () => $place->services()->attach($water)))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('identifies a service by a unique slug', function () {
    aService('water');

    expect(fn () => DB::transaction(fn () => aService('water', 'Another name')))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('keeps the service when a place is deleted', function () {
    $place = aPlace();
    $water = aService('water');
    $place->services()->attach($water);

    $place->delete();

    expect(Service::count())->toBe(1)
        ->and(DB::table('place_service')->count())->toBe(0);
});

it('keeps the places when a service is deleted', function () {
    $place = aPlace();
    $water = aService('water');
    $place->services()->attach($water);

    $water->delete();

    expect(Place::count())->toBe(1)
        ->and($place->fresh()->services)->toBeEmpty();
});
