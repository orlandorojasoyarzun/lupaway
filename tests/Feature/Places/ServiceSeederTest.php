<?php

use App\Models\Place;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ServiceSeeder;

describe('service catalog', function () {
    it('has the services people look for in a place', function () {
        $this->seed(ServiceSeeder::class);

        expect(Service::pluck('slug')->sort()->values()->all())->toBe([
            'black_water_disposal',
            'electricity',
            'fire_pit',
            'grey_water_disposal',
            'laundry',
            'pets_allowed',
            'showers',
            'toilets',
            'trash_bins',
            'water',
            'wifi',
        ]);
    });

    it('names every service in Spanish and gives it a tidy slug', function () {
        $this->seed(ServiceSeeder::class);

        expect(Service::where('name', '')->count())->toBe(0)
            ->and(Service::firstWhere('slug', 'water')->name)->toBe('Agua potable')
            ->and(Service::firstWhere('slug', 'grey_water_disposal')->name)->toBe('Vaciado de aguas grises');

        foreach (Service::pluck('slug') as $slug) {
            expect($slug)->toMatch('/^[a-z]+(_[a-z]+)*$/');
        }
    });

    it('can be run again without duplicating anything', function () {
        $this->seed(ServiceSeeder::class);
        $this->seed(ServiceSeeder::class);

        expect(Service::count())->toBe(11);
    });

    it('brings back a service that was removed, on the next run', function () {
        $this->seed(ServiceSeeder::class);
        Service::firstWhere('slug', 'wifi')->delete();

        $this->seed(ServiceSeeder::class);

        expect(Service::where('slug', 'wifi')->exists())->toBeTrue();
    });

    it('does not overwrite a name that was changed on purpose', function () {
        $this->seed(ServiceSeeder::class);
        Service::firstWhere('slug', 'water')->update(['name' => 'Water tap']);

        $this->seed(ServiceSeeder::class);

        expect(Service::firstWhere('slug', 'water')->name)->toBe('Water tap');
    });

    it('keeps services that were added by hand', function () {
        Service::create(['slug' => 'jacuzzi', 'name' => 'Jacuzzi']);

        $this->seed(ServiceSeeder::class);

        expect(Service::where('slug', 'jacuzzi')->exists())->toBeTrue()
            ->and(Service::count())->toBe(12);
    });

    it('keeps the places linked to a service when it runs again', function () {
        $this->seed(ServiceSeeder::class);
        $place = Place::factory()->create();
        $place->services()->attach(Service::firstWhere('slug', 'water'));

        $this->seed(ServiceSeeder::class);

        expect($place->fresh()->services->pluck('slug')->all())->toBe(['water']);
    });
});

describe('the main seeder', function () {
    it('loads the service catalog', function () {
        $this->seed(DatabaseSeeder::class);

        expect(Service::count())->toBe(11);
    });

    it('never creates user accounts, so running it on a real server opens no door', function () {
        $this->seed(DatabaseSeeder::class);

        expect(User::count())->toBe(0);
    });
});
