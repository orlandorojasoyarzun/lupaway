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

describe('mass assignment', function () {
    function placeAttributes(array $extra = []): array
    {
        return [
            'name' => 'Parque Los Coihues',
            'description' => 'Flat gravel pitches next to the river.',
            'type' => 'motorhome_park',
            ...$extra,
        ];
    }

    it('ignores a status sent along with the form data', function () {
        $place = User::factory()->create()->places()->create(placeAttributes(['status' => 'approved']));

        expect($place->fresh()->status->value)->toBe('pending');
    });

    it('does not let a form approve a place that already exists', function () {
        $place = User::factory()->create()->places()->create(placeAttributes());

        $place->update(['status' => 'approved']);

        expect($place->fresh()->status->value)->toBe('pending');
    });

    it('ignores an owner sent along with the form data', function () {
        $place = Place::create(placeAttributes(['user_id' => User::factory()->create()->id]));

        expect($place->fresh()->owner)->toBeNull();
    });
});
