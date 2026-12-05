<?php

use App\Enums\PlaceType;
use App\Models\Place;
use App\Models\Service;
use App\Models\User;
use App\Search\PlaceSearch;

describe('place factory', function () {
    it('builds a complete place that starts pending review, with an owner', function () {
        $place = Place::factory()->create();

        expect($place->name)->not->toBeEmpty()
            ->and($place->description)->not->toBeEmpty()
            ->and($place->slug)->not->toBeEmpty()
            ->and($place->type)->toBeInstanceOf(PlaceType::class)
            ->and($place->status->value)->toBe('pending')
            ->and($place->owner)->toBeInstanceOf(User::class);
    });

    it('can build many places in a row without clashing, even with the same name', function () {
        Place::factory()->count(60)->create();
        Place::factory()->count(3)->create(['name' => 'Los Coihues']);

        expect(Place::count())->toBe(63)
            ->and(Place::pluck('slug')->unique())->toHaveCount(63);
    });

    it('puts places in southern Chile, between Araucanía and Los Lagos', function () {
        $places = Place::factory()->count(60)->create();

        foreach ($places as $place) {
            expect($place->latitude)->toBeGreaterThanOrEqual(-42.5)->toBeLessThanOrEqual(-37.5)
                ->and($place->longitude)->toBeGreaterThanOrEqual(-74.0)->toBeLessThanOrEqual(-71.0);
        }
    });

    it('spreads places around instead of piling them on one spot', function () {
        $places = Place::factory()->count(40)->create();

        expect($places->pluck('latitude')->unique()->count())->toBeGreaterThan(30)
            ->and($places->pluck('longitude')->unique()->count())->toBeGreaterThan(30);
    });

    it('uses every type over time', function () {
        $types = Place::factory()->count(100)->create()->pluck('type.value')->unique()->sort()->values()->all();

        expect($types)->toBe(['campsite', 'motorhome_park', 'service_area', 'wild_spot']);
    });

    it('can build a place of a given type', function () {
        $place = Place::factory()->ofType(PlaceType::Campsite)->create();

        expect($place->type)->toBe(PlaceType::Campsite);
    });

    it('can build approved and rejected places', function () {
        $approved = Place::factory()->approved()->create();
        $rejected = Place::factory()->rejected()->create();

        expect($approved->status->value)->toBe('approved')
            ->and($rejected->status->value)->toBe('rejected');
    });

    it('gives approved places a way onto the public map', function () {
        Place::factory()->approved()->count(2)->create();
        Place::factory()->count(3)->create();

        expect(PlaceSearch::new()->get())->toHaveCount(2);
    });

    it('can build a place at an exact point', function () {
        $place = Place::factory()->at(-39.2819, -71.9755)->create();

        expect(Place::find($place->id)->latitude)->toBe(-39.2819)
            ->and(Place::find($place->id)->longitude)->toBe(-71.9755);
    });

    it('can build a place that offers some services', function () {
        $place = Place::factory()->offering('water', 'electricity')->create();

        expect($place->services->pluck('slug')->sort()->values()->all())->toBe(['electricity', 'water']);
    });

    it('reuses a service that already exists instead of failing on its slug', function () {
        Place::factory()->offering('water')->create();
        Place::factory()->offering('water')->create();

        expect(Service::where('slug', 'water')->count())->toBe(1);
    });

    it('can build a place that belongs to a given user', function () {
        $owner = User::factory()->create();

        $place = Place::factory()->ownedBy($owner)->create();

        expect($place->owner->is($owner))->toBeTrue()
            ->and(User::count())->toBe(1);
    });

    it('can build a place without an owner', function () {
        $place = Place::factory()->withoutOwner()->create();

        expect($place->owner)->toBeNull()
            ->and(User::count())->toBe(0);
    });
});
