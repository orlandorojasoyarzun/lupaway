<?php

use App\Models\Place;

function placeWithStatus(string $status, string $name = 'Los Coihues'): Place
{
    $place = Place::create([
        'name' => $name,
        'description' => 'Flat gravel pitches next to the river.',
        'type' => 'motorhome_park',
        'latitude' => -39.2819,
        'longitude' => -71.9755,
    ]);

    // status is not mass assignable, so tests set it the way moderation will.
    $place->forceFill(['status' => $status])->save();

    return $place;
}

describe('public places', function () {
    it('include the approved ones', function () {
        $approved = placeWithStatus('approved');

        expect(Place::approved()->pluck('id')->all())->toBe([$approved->id]);
    });

    it('leave out places pending review', function () {
        placeWithStatus('pending');

        expect(Place::approved()->count())->toBe(0);
    });

    it('leave out rejected places', function () {
        placeWithStatus('rejected');

        expect(Place::approved()->count())->toBe(0);
    });

    it('only return the approved ones when there is a mix', function () {
        placeWithStatus('pending', 'Pending one');
        $approved = placeWithStatus('approved', 'Approved one');
        placeWithStatus('rejected', 'Rejected one');

        expect(Place::approved()->pluck('name')->all())->toBe(['Approved one'])
            ->and(Place::count())->toBe(3)
            ->and($approved->status->value)->toBe('approved');
    });

    it('stop being listed as soon as a place goes back to pending', function () {
        $place = placeWithStatus('approved');

        $place->forceFill(['status' => 'pending'])->save();

        expect(Place::approved()->count())->toBe(0);
    });

    it('can be combined with other conditions without losing the filter', function () {
        placeWithStatus('pending', 'Pending one');
        placeWithStatus('approved', 'Approved one');

        $names = Place::where('type', 'motorhome_park')->approved()->pluck('name')->all();

        expect($names)->toBe(['Approved one']);
    });
});
