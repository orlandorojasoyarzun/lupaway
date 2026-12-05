<?php

use App\Enums\PlaceType;
use App\Search\PlaceSearch;

function names(PlaceSearch $search): array
{
    return $search->get()->pluck('name')->sort()->values()->all();
}

describe('filtering by type', function () {
    beforeEach(function () {
        approvedPlaceAt('The park', -39.2857, -72.2279, 'motorhome_park');
        approvedPlaceAt('The campsite', -39.4894, -72.1403, 'campsite');
        approvedPlaceAt('The service area', -39.5833, -72.0, 'service_area');
    });

    it('keeps only places of that type', function () {
        expect(names(PlaceSearch::new()->ofType('campsite')))->toBe(['The campsite']);
    });

    it('accepts the type as the enum too', function () {
        expect(names(PlaceSearch::new()->ofType(PlaceType::ServiceArea)))->toBe(['The service area']);
    });

    it('accepts several types and returns places of any of them', function () {
        expect(names(PlaceSearch::new()->ofType('campsite', 'motorhome_park')))
            ->toBe(['The campsite', 'The park']);
    });

    it('does not filter when no type is asked for', function () {
        expect(PlaceSearch::new()->ofType()->get())->toHaveCount(3);
    });

    it('returns nothing when no place has that type', function () {
        expect(names(PlaceSearch::new()->ofType('wild_spot')))->toBeEmpty();
    });

    it('refuses a type that does not exist instead of quietly finding nothing', function () {
        PlaceSearch::new()->ofType('spaceship');
    })->throws(ValueError::class);
});

describe('filtering by services', function () {
    beforeEach(function () {
        offering(approvedPlaceAt('Water only', -39.2857, -72.2279), ['water']);
        offering(approvedPlaceAt('Electricity only', -39.4894, -72.1403), ['electricity']);
        offering(approvedPlaceAt('Both', -39.5833, -72.0), ['water', 'electricity', 'wifi']);
        approvedPlaceAt('Nothing', -39.3, -72.0);
    });

    it('keeps places that offer a service', function () {
        expect(names(PlaceSearch::new()->offering('water')))->toBe(['Both', 'Water only']);
    });

    it('asks for all the services given, not just one of them', function () {
        expect(names(PlaceSearch::new()->offering('water', 'electricity')))->toBe(['Both']);
    });

    it('returns each place once, however many of the services it has', function () {
        $places = PlaceSearch::new()->offering('water', 'electricity', 'wifi')->get();

        expect($places)->toHaveCount(1);
    });

    it('does not mind a service being named twice', function () {
        expect(names(PlaceSearch::new()->offering('water', 'water')))->toBe(['Both', 'Water only']);
    });

    it('returns nothing for a service that does not exist', function () {
        expect(names(PlaceSearch::new()->offering('jacuzzi')))->toBeEmpty();
    });

    it('returns nothing when one of the services does not exist', function () {
        expect(names(PlaceSearch::new()->offering('water', 'jacuzzi')))->toBeEmpty();
    });

    it('does not filter when no service is asked for', function () {
        expect(PlaceSearch::new()->offering()->get())->toHaveCount(4);
    });
});

describe('filters together', function () {
    it('add up: type, services and area must all match', function () {
        offering(approvedPlaceAt('Right one', -39.2857, -72.2279, 'campsite'), ['water', 'electricity']);
        offering(approvedPlaceAt('Wrong type', -39.2857, -72.2279, 'motorhome_park'), ['water', 'electricity']);
        offering(approvedPlaceAt('Missing a service', -39.2857, -72.2279, 'campsite'), ['water']);
        offering(approvedPlaceAt('Too far', -41.4689, -72.9411, 'campsite'), ['water', 'electricity']);

        $search = PlaceSearch::new()
            ->near(...PUCON, radiusKm: 30)
            ->ofType('campsite')
            ->offering('water', 'electricity');

        expect(names($search))->toBe(['Right one']);
    });

    it('never let a place pending review through, however well it matches', function () {
        $pending = placeWithStatusAt('pending', 'Pending one', -39.2857, -72.2279, 'campsite');
        offering($pending, ['water']);
        placeWithStatusAt('rejected', 'Rejected one', -39.2857, -72.2279, 'campsite');

        $search = PlaceSearch::new()->ofType('campsite')->offering('water');

        expect(names($search))->toBeEmpty();
    });

    it('work in any order and keep the distance of a nearby search', function () {
        offering(approvedPlaceAt('Villarrica', -39.2857, -72.2279, 'campsite'), ['water']);
        offering(approvedPlaceAt('Licán Ray', -39.4894, -72.1403, 'campsite'), ['water']);

        $places = PlaceSearch::new()
            ->offering('water')
            ->ofType('campsite')
            ->near(...PUCON, radiusKm: 30)
            ->get();

        expect($places->pluck('name')->all())->toBe(['Villarrica', 'Licán Ray'])
            ->and($places->first()->distance_m)->toBeFloat();
    });
});
