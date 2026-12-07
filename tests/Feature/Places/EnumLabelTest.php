<?php

use App\Enums\PlaceStatus;
use App\Enums\PlaceType;
use App\Models\Place;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;

describe('what a type of place is called', function () {
    it('is read in the language being used', function (string $locale, PlaceType $type, string $label) {
        App::setLocale($locale);

        expect($type->label())->toBe($label);
    })->with([
        'motorhome park in Spanish' => ['es', PlaceType::MotorhomePark, 'Parque de autocaravanas'],
        'motorhome park in English' => ['en', PlaceType::MotorhomePark, 'Motorhome park'],
        'campsite in Spanish' => ['es', PlaceType::Campsite, 'Camping'],
        'campsite in English' => ['en', PlaceType::Campsite, 'Campsite'],
        'service area in Spanish' => ['es', PlaceType::ServiceArea, 'Área de servicios'],
        'service area in English' => ['en', PlaceType::ServiceArea, 'Service area'],
        'wild spot in Spanish' => ['es', PlaceType::WildSpot, 'Lugar libre'],
        'wild spot in English' => ['en', PlaceType::WildSpot, 'Wild spot'],
    ]);

    it('offers a list of value => name for a dropdown, in the language being used', function (string $locale, string $first) {
        App::setLocale($locale);

        $options = PlaceType::options();

        expect(array_keys($options))->toBe(array_map(fn (PlaceType $type) => $type->value, PlaceType::cases()))
            ->and($options['motorhome_park'])->toBe($first)
            ->and($options)->toBe(collect(PlaceType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->label()])->all());
    })->with([
        'Spanish' => ['es', 'Parque de autocaravanas'],
        'English' => ['en', 'Motorhome park'],
    ]);
});

describe('what a status is called', function () {
    it('is read in the language being used', function (string $locale, PlaceStatus $status, string $label) {
        App::setLocale($locale);

        expect($status->label())->toBe($label);
    })->with([
        'pending in Spanish' => ['es', PlaceStatus::Pending, 'En revisión'],
        'pending in English' => ['en', PlaceStatus::Pending, 'Under review'],
        'approved in Spanish' => ['es', PlaceStatus::Approved, 'Aprobada'],
        'approved in English' => ['en', PlaceStatus::Approved, 'Approved'],
        'rejected in Spanish' => ['es', PlaceStatus::Rejected, 'Rechazada'],
        'rejected in English' => ['en', PlaceStatus::Rejected, 'Rejected'],
    ]);
});

describe('translations of the enums', function () {
    it('exist in every language for every case', function (string $enum, string $file) {
        foreach (config('app.supported_locales') as $locale) {
            App::setLocale($locale);

            foreach ($enum::cases() as $case) {
                expect($case->label())->not->toBe("$file.$case->value", "$case->value has no $locale name")
                    ->and($case->label())->not->toBe($case->value, "$case->value has no $locale name");
            }
        }
    })->with([
        'types' => [PlaceType::class, 'place_types'],
        'statuses' => [PlaceStatus::class, 'place_statuses'],
    ]);

    it('hold only cases that exist', function (string $enum, string $file) {
        $values = collect($enum::cases())->map(fn ($case) => $case->value)->sort()->values()->all();

        foreach (config('app.supported_locales') as $locale) {
            $translated = array_keys(trans($file, [], $locale));
            sort($translated);

            expect($translated)->toBe($values);
        }
    })->with([
        'types' => [PlaceType::class, 'place_types'],
        'statuses' => [PlaceStatus::class, 'place_statuses'],
    ]);
});

describe('what is stored', function () {
    it('does not depend on the language, so filters and links keep working', function () {
        App::setLocale('en');
        $place = Place::factory()->ofType(PlaceType::WildSpot)->create();
        App::setLocale('es');

        $stored = DB::table('places')->where('id', $place->id)->first();

        expect($stored->type)->toBe('wild_spot')
            ->and($stored->status)->toBe('pending');
    });
});
