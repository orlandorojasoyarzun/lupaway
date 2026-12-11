<?php

use App\Models\Place;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * A place can only be proposed inside Chile. The limits are a rectangle around the country that leaves out the sea
 * and the rest of the world, which catches the usual mistakes: a sign that was forgotten, the latitude and the
 * longitude written in each other's field, or a point copied from a map of another country. It does not follow
 * the border, so a point of Argentina next to it may still go in; a moderator sees it before it is published.
 */
function proposeAt(float|string $latitude, float|string $longitude, string $browser = 'es'): TestResponse
{
    return test()->actingAs(User::factory()->create())
        ->withHeaders(['Accept-Language' => $browser])
        ->from(route('places.create'))
        ->post(route('places.store'), [
            'name' => 'Los Coihues',
            'description' => 'Flat gravel pitches next to the river.',
            'type' => 'campsite',
            'latitude' => (string) $latitude,
            'longitude' => (string) $longitude,
        ]);
}

function chileBound(string $side): float
{
    return config("places.bounds.$side");
}

describe('the limits', function () {
    it('are a rectangle that goes from Arica to Cape Horn and from the Pacific to the Andes', function () {
        expect(config('places.bounds'))->toBe(['south' => -56.0, 'north' => -17.5, 'west' => -76.0, 'east' => -66.0]);
    });
});

describe('a point inside Chile', function () {
    it('is accepted', function (string $town, float $latitude, float $longitude) {
        proposeAt($latitude, $longitude)->assertSessionHasNoErrors();

        expect(Place::count())->toBe(1);
    })->with([
        'Arica, the north' => ['Arica', -18.4783, -70.3126],
        'Santiago' => ['Santiago', -33.4489, -70.6693],
        'Pucón' => ['Pucón', -39.2823, -71.9542],
        'Punta Arenas, the south' => ['Punta Arenas', -53.1638, -70.9171],
        'Puerto Williams, the end of the world' => ['Puerto Williams', -54.9333, -67.6167],
        'San Pedro de Atacama, near the border' => ['San Pedro de Atacama', -22.9087, -68.1997],
    ]);

    it('is accepted exactly on each edge of the rectangle', function (string $latitude, string $longitude) {
        proposeAt(chileBound($latitude), chileBound($longitude))->assertSessionHasNoErrors();

        expect(Place::count())->toBe(1);
    })->with([
        'south west' => ['south', 'west'],
        'south east' => ['south', 'east'],
        'north west' => ['north', 'west'],
        'north east' => ['north', 'east'],
    ]);
});

describe('a point outside Chile', function () {
    it('is refused with the error on the field that is outside, and nothing is saved', function (string $place, float $latitude, float $longitude, array $fields) {
        $response = proposeAt($latitude, $longitude)->assertRedirect(route('places.create'));

        $messages = $response->baseResponse->getSession()->get('errors')['default']['messages'];

        expect(array_keys($messages))->toEqualCanonicalizing($fields)
            ->and(Place::count())->toBe(0);
    })->with([
        'Buenos Aires, east of the Andes' => ['Buenos Aires', -34.6037, -58.3816, ['longitude']],
        'Lima, north of Arica' => ['Lima', -12.0464, -77.0428, ['latitude', 'longitude']],
        'the South Pole' => ['Antarctica', -90.0, -66.5, ['latitude']],
        'Spain' => ['Madrid', 40.4168, -3.7038, ['latitude', 'longitude']],
        'Easter Island, which is too far into the Pacific for the MVP' => ['Rapa Nui', -27.1127, -109.3497, ['longitude']],
        'the latitude and the longitude in each other\'s field' => ['Pucón swapped', -71.9542, -39.2823, ['latitude', 'longitude']],
        'the signs forgotten, as a person from the north would write them' => ['Pucón without signs', 39.2823, 71.9542, ['latitude', 'longitude']],
        'only the sign of the longitude forgotten' => ['Pucón, east', -39.2823, 71.9542, ['longitude']],
        'only the sign of the latitude forgotten' => ['Pucón, north', 39.2823, -71.9542, ['latitude']],
    ]);

    it('is refused just beyond each edge of the rectangle', function (string $side, float $step) {
        $field = in_array($side, ['south', 'north'], true) ? 'latitude' : 'longitude';

        // The other field is in the middle of the country, so only this edge can be the cause.
        $latitude = $field === 'latitude' ? chileBound($side) + $step : -39.2823;
        $longitude = $field === 'longitude' ? chileBound($side) + $step : -71.9542;

        proposeAt($latitude, $longitude)->assertSessionHasErrors($field);

        expect(Place::count())->toBe(0);
    })->with([
        'south' => ['south', -0.0001],
        'north' => ['north', 0.0001],
        'west' => ['west', -0.0001],
        'east' => ['east', 0.0001],
    ]);

    it('says in the language of the person which field is outside and between which values', function (string $browser, string $locale) {
        $response = proposeAt(-39.2823, -58.3816, $browser);

        $response->assertSessionHasErrors([
            'longitude' => trans('places.create.longitude_outside', ['min' => chileBound('west'), 'max' => chileBound('east')], $locale),
        ]);
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('says the same for the latitude', function (string $browser, string $locale) {
        proposeAt(-12.0464, -71.9542, $browser)->assertSessionHasErrors([
            'latitude' => trans('places.create.latitude_outside', ['min' => chileBound('south'), 'max' => chileBound('north')], $locale),
        ]);
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('shows each message next to its field, and keeps what the person wrote', function () {
        $page = test()->followRedirects(proposeAt(-12.0464, -58.3816));

        $page->assertSee('id="latitude-error"', false)
            ->assertSee('id="longitude-error"', false)
            ->assertSee('value="-12.0464"', false)
            ->assertSee('value="-58.3816"', false);
    });
});

describe('the messages', function () {
    it('are written in every language, with their limits', function (string $locale, string $field) {
        $message = trans("places.create.{$field}_outside", ['min' => -56, 'max' => -17.5], $locale);

        expect($message)->not->toBe("places.create.{$field}_outside")
            ->and($message)->toContain('-56')
            ->and($message)->toContain('-17.5');
    })->with(function () {
        foreach (['es', 'en'] as $locale) {
            foreach (['latitude', 'longitude'] as $field) {
                yield "$locale: $field" => [$locale, $field];
            }
        }
    });
});

describe('what is not a number', function () {
    it('still gets the message of a number, not the one of Chile', function () {
        $messages = proposeAt('north', 'west')->baseResponse->getSession()->get('errors')['default']['messages'];

        expect($messages['latitude'][0])->toBe(trans('validation.numeric', ['attribute' => trans('validation.attributes.latitude')]))
            ->and($messages['longitude'][0])->toBe(trans('validation.numeric', ['attribute' => trans('validation.attributes.longitude')]));
    });
});
