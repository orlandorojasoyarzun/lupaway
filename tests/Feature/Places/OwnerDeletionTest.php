<?php

use App\Models\Place;
use App\Models\User;
use App\Search\PlaceSearch;

function placeOf(User $owner, string $name = 'Los Coihues'): Place
{
    return $owner->places()->create([
        'name' => $name,
        'description' => 'Flat gravel pitches next to the river.',
        'type' => 'motorhome_park',
        'latitude' => -39.2819,
        'longitude' => -71.9755,
    ]);
}

describe('deleting the owner of a place', function () {
    it('keeps the place, now without an owner', function () {
        $owner = User::factory()->create();
        $place = placeOf($owner);

        $owner->delete();

        $place = Place::find($place->id);

        expect($place)->not->toBeNull()
            ->and($place->user_id)->toBeNull()
            ->and($place->owner)->toBeNull();
    });

    it('keeps every place the owner had', function () {
        $owner = User::factory()->create();
        placeOf($owner, 'First');
        placeOf($owner, 'Second');
        placeOf($owner, 'Third');

        $owner->delete();

        expect(Place::count())->toBe(3)
            ->and(Place::whereNotNull('user_id')->count())->toBe(0);
    });

    it('leaves the places of other owners untouched', function () {
        $leaving = User::factory()->create();
        $staying = User::factory()->create();
        placeOf($leaving, 'Leaving');
        $kept = placeOf($staying, 'Staying');

        $leaving->delete();

        expect($kept->fresh()->owner->is($staying))->toBeTrue();
    });

    it('keeps everything else about the place', function () {
        $owner = User::factory()->create();
        $place = placeOf($owner);
        $place->forceFill(['status' => 'approved'])->save();
        offering($place, ['water', 'electricity']);

        $owner->delete();

        $place = Place::find($place->id);

        expect($place->name)->toBe('Los Coihues')
            ->and($place->slug)->toBe('los-coihues')
            ->and($place->status->value)->toBe('approved')
            ->and($place->latitude)->toBe(-39.2819)
            ->and($place->longitude)->toBe(-71.9755)
            ->and($place->services->pluck('slug')->sort()->values()->all())->toBe(['electricity', 'water']);
    });

    it('does not take an approved place off the public map', function () {
        $owner = User::factory()->create();
        placeOf($owner)->forceFill(['status' => 'approved'])->save();

        $owner->delete();

        expect(PlaceSearch::new()->near(-39.2819, -71.9755, radiusKm: 10)->get())->toHaveCount(1);
    });

    it('does not make a pending place public', function () {
        $owner = User::factory()->create();
        placeOf($owner);

        $owner->delete();

        expect(PlaceSearch::new()->get())->toBeEmpty()
            ->and(Place::count())->toBe(1);
    });
});
