<?php

use App\Enums\PlaceStatus;
use App\Enums\PlaceType;
use App\Models\Place;
use App\Models\User;

/**
 * The home page is a map of the approved places, for anyone: nobody needs an account to look.
 */
function homeMain(string $browser = 'es', ?User $as = null): string
{
    $request = $as ? test()->actingAs($as) : test();
    preg_match('#<main.*?</main>#s', $request->withHeaders(['Accept-Language' => $browser])->get('/')->getContent(), $main);

    return $main[0] ?? '';
}

function homeMapPanel(string $main): string
{
    preg_match('#<div\b[^>]*id="places-map"[^>]*>#', $main, $panel);

    return $panel[0] ?? '';
}

describe('who sees the map', function () {
    it('is anyone, with no account', function () {
        test()->get('/')->assertOk();

        expect(homeMapPanel(homeMain()))->not->toBe('');
    });

    it('is also a person who is logged in, verified or not', function (bool $verified) {
        $user = $verified ? User::factory()->create() : User::factory()->unverified()->create();

        expect(homeMapPanel(homeMain(as: $user)))->not->toBe('');
    })->with([true, false]);
});

describe('the map', function () {
    it('asks where the places are to the address of the map of the places, and the page has none of them', function () {
        $place = Place::factory()->create(['name' => 'Secret Name']);
        $place->forceFill(['status' => PlaceStatus::Approved])->save();

        $main = homeMain();

        expect(homeMapPanel($main))->toContain('data-endpoint="'.route('map.places').'"')
            ->and($main)->not->toContain('Secret Name');
    });

    it('starts over the south of Chile, with the tiles and the attribution of the settings', function () {
        $panel = homeMapPanel(homeMain());

        expect($panel)->toContain('data-tiles="'.config('places.map.tiles').'"')
            ->and($panel)->toContain('data-center-latitude="'.config('places.map.center')[0].'"')
            ->and($panel)->toContain('data-center-longitude="'.config('places.map.center')[1].'"')
            ->and($panel)->toContain('data-zoom="'.config('places.map.zoom').'"')
            ->and($panel)->toContain('data-max-zoom="'.config('places.map.max_zoom').'"')
            ->and($panel)->toContain('data-attribution="'.e(config('places.map.attribution')).'"');
    });

    it('is hidden until the script shows it, so nobody sees an empty box', function () {
        expect(homeMapPanel(homeMain()))->toMatch('#\shidden[\s>]#');
    });

    it('says in the language of the person what to tell when the places do not load, are cut or are none', function (string $browser, array $texts) {
        $panel = homeMapPanel(homeMain($browser));

        foreach ($texts as $attribute => $text) {
            expect($panel)->toContain($attribute.'="'.$text.'"');
        }
    })->with([
        'es' => ['es', ['data-error' => 'No pudimos cargar los lugares. Mueve el mapa para intentarlo de nuevo.', 'data-truncated' => 'Hay más lugares en esta zona. Acércate para verlos.', 'data-empty' => 'Aún no hay lugares aprobados en esta zona.', 'data-view' => 'Ver lugar']],
        'en' => ['en', ['data-error' => 'We could not load the places. Move the map to try again.', 'data-truncated' => 'There are more places in this area. Zoom in to see them.', 'data-empty' => 'There are no approved places in this area yet.', 'data-view' => 'View place']],
    ]);

    it('has a place for those messages that a screen reader announces', function () {
        expect(homeMain())->toMatch('#<p\b(?=[^>]*id="places-map-status")(?=[^>]*role="status")[^>]*>#');
    });

    it('has a name for the map and a text for those who have no script', function () {
        $main = homeMain();

        expect($main)->toMatch('#<div\b(?=[^>]*id="places-map-canvas")(?=[^>]*role="group")(?=[^>]*aria-label="Mapa de lugares")[^>]*>#')
            ->and($main)->toMatch('#<noscript>.*?mapa.*?</noscript>#si');
    });
});

describe('the way to propose a place', function () {
    it('is a link to the form, for everyone', function (string $browser, string $text) {
        expect(homeMain($browser))->toMatch('#<a\b[^>]*href="'.preg_quote(route('places.create'), '#').'"[^>]*>\s*'.preg_quote($text, '#').'#');
    })->with([['es', 'Proponer un lugar'], ['en', 'Propose a place']]);

    it('is under the map, not over it', function () {
        $main = homeMain();
        $link = strpos($main, 'href="'.route('places.create').'"');

        expect($link)->not->toBeFalse()
            ->and($link)->toBeGreaterThan(strpos($main, 'id="places-map-canvas"'));
    });

    it('leads someone who is not logged in to log in, and then to the form', function () {
        $user = User::factory()->create(['password' => 'a-long-enough-password-12']);

        test()->get(route('places.create'))->assertRedirect(route('login'));

        test()->post(route('login'), ['email' => $user->email, 'password' => 'a-long-enough-password-12'])
            ->assertRedirect(route('places.create'));
    });
});

/**
 * The switches over the map, as the page draws them for an address and a language.
 *
 * @return array{group: string, switches: array<string, array{tag: string, label: string, checked: bool}>}
 */
function homeSwitches(string $query = '', string $browser = 'es'): array
{
    $page = test()->withHeaders(['Accept-Language' => $browser])->get('/'.$query)->getContent();
    preg_match('#<div\b(?=[^>]*id="places-map-filters")[^>]*>.*?</div>#s', $page, $group);
    preg_match_all('#<label\b[^>]*>.*?</label>#s', $group[0] ?? '', $labels);

    $switches = [];

    foreach ($labels[0] as $label) {
        preg_match('#<input\b[^>]*\bvalue="([a-z_]+)"[^>]*>#', $label, $input);

        if ($input !== []) {
            $switches[$input[1]] = ['tag' => $input[0], 'label' => $label, 'checked' => (bool) preg_match('#\schecked[\s>/]#', $input[0])];
        }
    }

    return ['group' => $group[0] ?? '', 'switches' => $switches];
}

describe('the switches of the types of place', function () {
    it('are one for each type, in a group that has a name, under the map and over the button to propose a place', function () {
        $page = test()->withHeaders(['Accept-Language' => 'es'])->get('/')->getContent();
        $found = homeSwitches();

        $filters = strpos($page, 'id="places-map-filters"');

        expect(array_keys($found['switches']))->toBe(array_map(fn (PlaceType $type) => $type->value, PlaceType::cases()))
            ->and($found['group'])->toMatch('#role="group"#')
            ->and($found['group'])->toMatch('#aria-label="Tipos de lugar"#')
            ->and($filters)->toBeGreaterThan(strpos($page, 'id="places-map-canvas"'))
            ->and($filters)->toBeLessThan(strpos($page, 'href="'.route('places.create').'"'));
    });

    it('are checkboxes that are read as switches, each one with the name of its type in the language of the person', function (string $browser, array $names, string $group) {
        $found = homeSwitches(browser: $browser);

        expect($found['group'])->toContain('aria-label="'.$group.'"');

        foreach (PlaceType::cases() as $type) {
            $switch = $found['switches'][$type->value];

            expect($switch['tag'])->toMatch('#type="checkbox"#')
                ->and($switch['tag'])->toMatch('#role="switch"#')
                ->and($switch['label'])->toContain($names[$type->value]);
        }
    })->with([
        'es' => ['es', ['motorhome_park' => 'Parque de autocaravanas', 'campsite' => 'Camping', 'service_area' => 'Área de servicios', 'wild_spot' => 'Lugar libre'], 'Tipos de lugar'],
        'en' => ['en', ['motorhome_park' => 'Motorhome park', 'campsite' => 'Campsite', 'service_area' => 'Service area', 'wild_spot' => 'Wild spot'], 'Types of place'],
    ]);

    it('show the same drawing that the pin has, as a picture that is not read aloud', function (PlaceType $type) {
        $source = file_get_contents(resource_path("icons/places/{$type->value}.svg"));
        preg_match('#\sd="([^"]+)"#', $source, $path);
        $label = homeSwitches()['switches'][$type->value]['label'];

        expect($label)->toContain($path[1])
            ->and($label)->toMatch('#<svg\b[^>]*aria-hidden="true"#');
    })->with(PlaceType::cases());

    // The colour of the type is the one of its pin: both read the variable of the stylesheet, so they cannot differ.
    it('wear the colour of their type, which is the one of their pin, when they are on', function (PlaceType $type) {
        $label = homeSwitches()['switches'][$type->value]['label'];
        preg_match('#<label\b[^>]*>#', $label, $tag);

        expect($tag[0])->toContain('--type: var(--type-'.$type->value.')')
            ->and($tag[0])->toContain('has-[:checked]:border-(--type)')
            ->and($label)->toContain('peer-checked:bg-(--type)')
            ->and($label)->toContain('peer-checked:text-(--type)');
    })->with(PlaceType::cases());

    it('are all on when the address says nothing', function () {
        expect(array_column(homeSwitches()['switches'], 'checked'))->toBe([true, true, true, true]);
    });

    it('are on only for the types that the address says', function (string $query, array $on) {
        $found = homeSwitches($query)['switches'];

        expect(array_keys(array_filter($found, fn ($switch) => $switch['checked'])))->toBe($on);
    })->with([
        'one' => ['?types=campsite', ['campsite']],
        'two, in the order of the switches and not of the address' => ['?types=wild_spot,motorhome_park', ['motorhome_park', 'wild_spot']],
        'a type that does not exist is left out' => ['?types=campsite,nope', ['campsite']],
        'every one that does not exist is all of them' => ['?types=nope', ['motorhome_park', 'campsite', 'service_area', 'wild_spot']],
        'empty is all of them' => ['?types=', ['motorhome_park', 'campsite', 'service_area', 'wild_spot']],
        'a list in the address is all of them' => ['?types[]=campsite', ['motorhome_park', 'campsite', 'service_area', 'wild_spot']],
    ]);

    it('are written as text and never as markup, even when the address is a trap', function () {
        $page = test()->get('/?types='.urlencode('"><script>alert(1)</script>'))->getContent();

        expect($page)->not->toContain('<script>alert(1)</script>');
    });

    it('have the message for when none is on, in the language of the person', function (string $browser, string $text) {
        expect(homeMapPanel(homeMain($browser)))->toContain('data-no-types="'.$text.'"');
    })->with([
        'es' => ['es', 'Elige al menos un tipo de lugar para verlo en el mapa.'],
        'en' => ['en', 'Choose at least one type of place to see it on the map.'],
    ]);

    it('are a part of the screen that fits: the map still takes the height that is left', function () {
        expect(homeMain())->toMatch('#<div\b(?=[^>]*id="places-map-canvas")(?=[^>]*\bflex-1\b)[^>]*>#');
    });
});

describe('the fit of the page to the screen', function () {
    function homeTag(string $tag, string $uri = '/'): string
    {
        preg_match('#<'.$tag.'\b[^>]*>#', test()->get($uri)->getContent(), $found);

        return $found[0] ?? '';
    }

    it('is one screen high, so the headline, the map and the button are seen with no scroll', function () {
        expect(homeTag('body'))->toMatch('#class="[^"]*\bh-dvh\b#')
            ->and(homeTag('body'))->not->toContain('min-h-screen')
            ->and(homeTag('main'))->toMatch('#class="[^"]*\bflex\b[^"]*\bflex-col\b#');
    });

    it('lets the map take the height that is left, and not a fixed share of the window', function () {
        expect(homeMain())->toMatch('#<div\b(?=[^>]*id="places-map-canvas")(?=[^>]*\bflex-1\b)(?=[^>]*\bmin-h-64\b)[^>]*>#')
            ->and(homeMain())->not->toContain('h-[65vh]');
    });

    it('keeps the headline, the map and the button at the same distance: the message of the map is under it and takes no room while it is empty', function () {
        $main = homeMain();

        expect(strpos($main, 'id="places-map-status"'))->toBeGreaterThan(strpos($main, 'id="places-map-canvas"'))
            ->and($main)->toMatch('#<p\b(?=[^>]*id="places-map-status")[^>]*>#')
            ->and($main)->not->toMatch('#<p\b(?=[^>]*id="places-map-status")[^>]*\b(min-h-\d+|mb-\d+)\b[^>]*>#');
    });

    it('keeps the other pages growing with their content, as they did', function () {
        expect(homeTag('body', '/login'))->toMatch('#class="[^"]*\bmin-h-screen\b#')
            ->and(homeTag('body', '/login'))->not->toContain('h-dvh');
    });
});

describe('the page', function () {
    it('has its headline over the map, in Spanish', function () {
        expect(homeMain())->toMatch('#<h1\b[^>]*>\s*Guía colaborativa para viajeros de autocaravana\s*</h1>#')
            ->and(homeMain())->not->toContain('camper-van')
            ->and(homeMain())->not->toContain('Encuentra dónde pasar la noche');
    });

    it('has it in English too, for the person whose browser asks for English', function () {
        expect(homeMain('en'))->toMatch('#<h1\b[^>]*>\s*Collaborative guide for motorhome travellers\s*</h1>#')
            ->and(homeMain('en'))->not->toContain('camper-van')
            ->and(homeMain('en'))->not->toContain('Find where to spend the night');
    });

    it('says what the map shows right under the headline, in Spanish', function () {
        expect(homeMain())->toMatch('~</h1>\s*<p\b[^>]*>\s*Mapa interactivo con listado de estacionamientos, áreas verdes, sitios de acampada y servicios\.\s*</p>~');
    });

    it('says it in English too', function () {
        expect(homeMain('en'))->toMatch('#</h1>\s*<p\b[^>]*>\s*Interactive map with a list of parking spots, green areas, camping spots and services\.\s*</p>#');
    });

    it('puts the map right after the subtitle, with nothing else between them', function (string $browser) {
        expect(homeMain($browser))->toMatch('#</p>\s*</section>\s*(\{\{--.*?--\}\}\s*|<!--.*?-->\s*)*<div\b[^>]*id="places-map"#s');
    })->with(['es', 'en']);

    it('has no text of the old subtitles in the translations', function (string $language) {
        expect(trans('home.intro', [], $language))->not->toBe('home.intro')
            ->and(trans('home.intro', [], $language))->not->toContain('directorio')
            ->and(trans('home.intro', [], $language))->not->toContain('directory');
    })->with(['es', 'en']);
});
