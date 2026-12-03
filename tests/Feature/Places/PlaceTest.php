<?php

use App\Models\Place;
use App\Models\User;

it('creates a place that starts pending review', function () {
    $owner = User::factory()->create();

    $place = $owner->places()->create([
        'name' => 'Parque Los Coihues',
        'description' => 'Flat gravel pitches next to the river.',
        'type' => 'motorhome_park',
    ]);

    $place = Place::find($place->id);

    expect($place->name)->toBe('Parque Los Coihues')
        ->and($place->description)->toBe('Flat gravel pitches next to the river.')
        ->and($place->type->value)->toBe('motorhome_park')
        ->and($place->owner->is($owner))->toBeTrue()
        ->and($place->status->value)->toBe('pending');
});
