<?php

use App\Models\Place;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

it('creates a place that starts pending review', function () {
    $owner = User::factory()->create();

    $place = $owner->places()->create([
        'name' => 'Parque Los Coihues',
        'description' => 'Flat gravel pitches next to the river.',
        'type' => 'motorhome_park',
        'latitude' => -39.2819,
        'longitude' => -71.9755,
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
            'latitude' => -39.2819,
            'longitude' => -71.9755,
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

describe('slug', function () {
    it('is built from the name, without accents or odd characters', function () {
        $place = Place::create(placeAttributes(['name' => 'Camping Pucón & Ñandú!']));

        expect($place->slug)->toBe('camping-pucon-nandu');
    });

    it('gets a numeric suffix when another place already has it', function () {
        $first = Place::create(placeAttributes(['name' => 'Los Coihues']));
        $second = Place::create(placeAttributes(['name' => 'Los Coihues']));
        $third = Place::create(placeAttributes(['name' => 'Los Coihues']));

        expect($first->slug)->toBe('los-coihues')
            ->and($second->slug)->toBe('los-coihues-2')
            ->and($third->slug)->toBe('los-coihues-3');
    });

    it('does not change when the place is renamed, so shared links keep working', function () {
        $place = Place::create(placeAttributes(['name' => 'Los Coihues']));

        $place->update(['name' => 'Parque Los Coihues del Río']);

        expect($place->fresh()->slug)->toBe('los-coihues');
    });

    it('cannot be chosen from form data', function () {
        $place = Place::create(placeAttributes(['name' => 'Los Coihues', 'slug' => 'my-own-address']));

        expect($place->slug)->toBe('los-coihues');
    });

    it('cannot be changed from form data on an existing place', function () {
        $place = Place::create(placeAttributes(['name' => 'Los Coihues']));

        $place->update(['slug' => 'my-own-address']);

        expect($place->fresh()->slug)->toBe('los-coihues');
    });

    it('is unique in the database', function () {
        Place::create(placeAttributes(['name' => 'Los Coihues']));

        $duplicate = Place::create(placeAttributes(['name' => 'Otro']));

        expect(fn () => $duplicate->forceFill(['slug' => 'los-coihues'])->save())
            ->toThrow(UniqueConstraintViolationException::class);
    });

    it('is what the address of a place uses', function () {
        $place = Place::create(placeAttributes(['name' => 'Los Coihues']));

        expect($place->getRouteKeyName())->toBe('slug');
    });
});

describe('type', function () {
    it('accepts every type in the list', function (string $type) {
        $place = Place::create(placeAttributes(['type' => $type]));

        expect($place->fresh()->type->value)->toBe($type);
    })->with(['motorhome_park', 'campsite', 'service_area', 'wild_spot']);

    it('refuses a type that is not in the list', function () {
        expect(fn () => Place::create(placeAttributes(['type' => 'spaceship'])))
            ->toThrow(ValueError::class);

        expect(Place::count())->toBe(0);
    });

    it('cannot be left out', function () {
        // The savepoint keeps Postgres from aborting the whole test transaction.
        expect(fn () => DB::transaction(fn () => Place::create(Arr::except(placeAttributes(), 'type'))))
            ->toThrow(QueryException::class);

        expect(Place::count())->toBe(0);
    });
});
