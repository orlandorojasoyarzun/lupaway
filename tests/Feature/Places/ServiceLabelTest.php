<?php

use App\Models\Service;
use Database\Seeders\ServiceSeeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Schema;

describe('what a service is called', function () {
    it('is read in the language being used', function (string $locale, string $slug, string $label) {
        App::setLocale($locale);

        expect(Service::create(['slug' => $slug])->label())->toBe($label);
    })->with([
        'water in Spanish' => ['es', 'water', 'Agua potable'],
        'water in English' => ['en', 'water', 'Drinking water'],
        'grey water in Spanish' => ['es', 'grey_water_disposal', 'Vaciado de aguas grises'],
        'grey water in English' => ['en', 'grey_water_disposal', 'Grey water disposal'],
    ]);

    it('changes when the language changes, for the same service', function () {
        $service = Service::create(['slug' => 'showers']);

        App::setLocale('es');
        $spanish = $service->label();
        App::setLocale('en');

        expect($service->label())->not->toBe($spanish);
    });

    it('falls back to the slug for a service nobody has translated', function () {
        App::setLocale('en');

        expect(Service::create(['slug' => 'jacuzzi'])->label())->toBe('jacuzzi');
    });

    it('is translated in every language for every service of the catalog', function () {
        $this->seed(ServiceSeeder::class);

        foreach (config('app.supported_locales') as $locale) {
            App::setLocale($locale);

            foreach (Service::all() as $service) {
                expect($service->label())->not->toBe($service->slug, "$service->slug has no $locale name");
            }
        }
    });

    it('has a translation only for services that exist in the catalog', function () {
        $this->seed(ServiceSeeder::class);

        foreach (config('app.supported_locales') as $locale) {
            $translated = array_keys(trans('services', [], $locale));
            sort($translated);

            expect($translated)->toBe(Service::pluck('slug')->sort()->values()->all());
        }
    });
});

describe('the services table', function () {
    it('no longer stores a name, so it can not disagree with the translations', function () {
        expect(Schema::hasColumn('services', 'name'))->toBeFalse();
    });

    it('does not need a name to create a service', function () {
        expect(Service::create(['slug' => 'water'])->exists)->toBeTrue();
    });
});
