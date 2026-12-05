<?php

use App\Search\PlaceSearch;

// The public searches all go through PlaceSearch, which only ever sees approved places.
// Pending and rejected places sit exactly where the searches look, to prove they are held back.
function placesWithEveryStatus(): void
{
    placeWithStatusAt('pending', 'Pending, right at the centre', ...PUCON);
    placeWithStatusAt('rejected', 'Rejected, in Villarrica', -39.2857, -72.2279);
    placeWithStatusAt('pending', 'Pending, in Licán Ray', -39.4894, -72.1403);
    approvedPlaceAt('Approved, in Licán Ray', -39.4894, -72.1403);
}

describe('public search', function () {
    it('never returns places pending review or rejected when searching near a point', function () {
        placesWithEveryStatus();
        approvedPlaceAt('Approved, far away in Temuco', -38.7359, -72.5904);

        $names = PlaceSearch::new()->near(...PUCON, radiusKm: 30)->get()->pluck('name')->all();

        expect($names)->toBe(['Approved, in Licán Ray']);
    });

    it('never returns places pending review or rejected when searching inside the map', function () {
        placesWithEveryStatus();
        approvedPlaceAt('Approved, far away in Temuco', -38.7359, -72.5904);

        $names = PlaceSearch::new()->within(-39.5, -72.3, -39.2, -71.9)->get()->pluck('name')->all();

        expect($names)->toBe(['Approved, in Licán Ray']);
    });

    it('never returns places pending review or rejected when no area is given', function () {
        placesWithEveryStatus();

        expect(PlaceSearch::new()->get()->pluck('name')->all())->toBe(['Approved, in Licán Ray']);
    });

    it('stops returning a place as soon as moderation rejects it', function () {
        $place = approvedPlaceAt('Villarrica', -39.2857, -72.2279);
        expect(PlaceSearch::new()->get())->toHaveCount(1);

        $place->forceFill(['status' => 'rejected'])->save();

        expect(PlaceSearch::new()->get())->toBeEmpty();
    });

    it('keeps the distance and the nearest-first order of a nearby search', function () {
        southernPlaces();

        $places = PlaceSearch::new()->near(...PUCON, radiusKm: 100)->get();

        expect($places->pluck('name')->all())->toBe(['Villarrica', 'Licán Ray', 'Coñaripe', 'Temuco'])
            ->and($places->first()->distance_m)->toBeFloat();
    });

    it('is not tricked by asking for the area twice', function () {
        placesWithEveryStatus();

        $search = PlaceSearch::new()->near(...PUCON, radiusKm: 30)->within(-39.5, -72.3, -39.2, -71.9);

        expect($search->get()->pluck('name')->all())->toBe(['Approved, in Licán Ray']);
    });
});
