<?php

use App\Enums\PlaceStatus;
use App\Models\Place;
use App\Models\User;
use Database\Seeders\ServiceSeeder;

/**
 * The four ways to get to a place from its page: Google Maps, Apple Maps, Waze and copying the coordinates. They are plain
 * links with no key and no script, so each one opens the app of the phone that knows how to answer it. They live on the page
 * of the place and nowhere else.
 */
function dirPlace(array $attributes = []): Place
{
    $place = Place::factory()->ownedBy(User::factory()->create())->create(array_merge([
        'name' => 'Camping Agroturismo Lupawe',
        'latitude' => -39.28191,
        'longitude' => -72.22791,
    ], $attributes));
    $place->forceFill(['status' => PlaceStatus::Approved])->save();

    return $place->fresh();
}

function dirPage(Place $place, string $browser = 'es'): string
{
    return test()->withHeaders(['Accept-Language' => $browser])->get(route('places.show', $place, absolute: false))->getContent();
}

/** The section of the page that holds the ways to get there. */
function dirSection(Place $place, string $browser = 'es'): string
{
    preg_match('#<section\b(?=[^>]*\bid="directions")[^>]*>.*?</section>#s', dirPage($place, $browser), $section);

    return $section[0] ?? '';
}

/** @return array<int, string> The addresses that the links of the section go to, as the browser reads them. */
function dirLinks(Place $place): array
{
    preg_match_all('#<a\b[^>]*\bhref="([^"]+)"#', dirSection($place), $found);

    return array_map('html_entity_decode', $found[1]);
}

describe('the section', function () {
    it('is on the page of the place, with a heading in the language of the person', function (string $browser, string $title) {
        expect(dirSection(dirPlace(), $browser))->toMatch('#<h2\b[^>]*>\s*'.preg_quote($title, '#').'\s*</h2>#u');
    })->with([
        'Spanish browser' => ['es', 'Cómo llegar'],
        'English browser' => ['en', 'Get directions'],
    ]);

    it('has the three apps and the copy button, and nothing more', function () {
        $section = dirSection(dirPlace());

        expect(preg_match_all('#<a\b#', $section))->toBe(3)
            ->and(preg_match_all('#<button\b#', $section))->toBe(1);
    });

    it('names the apps by their own names in both languages', function (string $browser) {
        $section = dirSection(dirPlace(), $browser);

        expect($section)->toContain('Google Maps')->and($section)->toContain('Apple Maps')->and($section)->toContain('Waze');
    })->with(['es', 'en']);
});

describe('the links', function () {
    it('open Google Maps with the route to the place', function () {
        expect(dirLinks(dirPlace()))->toContain('https://www.google.com/maps/dir/?api=1&destination=-39.28191,-72.22791');
    });

    it('open Waze with the route to the place', function () {
        expect(dirLinks(dirPlace()))->toContain('https://waze.com/ul?ll=-39.28191,-72.22791&navigate=yes');
    });

    it('open Apple Maps with the route to the place and its name', function () {
        expect(dirLinks(dirPlace()))->toContain('https://maps.apple.com/?daddr=-39.28191,-72.22791&q=Camping%20Agroturismo%20Lupawe');
    });

    it('cannot be bent by what a stranger wrote in the name: it is encoded, so it adds no parameter and no address', function () {
        $place = dirPlace(['name' => 'Ríos & "Lagos" <b>#1</b>?x=1']);

        $apple = collect(dirLinks($place))->first(fn ($link) => str_starts_with($link, 'https://maps.apple.com/'));

        expect($apple)->toBe('https://maps.apple.com/?daddr=-39.28191,-72.22791&q='.rawurlencode('Ríos & "Lagos" <b>#1</b>?x=1'))
            ->and(parse_url($apple, PHP_URL_FRAGMENT))->toBeNull();

        parse_str(parse_url($apple, PHP_URL_QUERY), $query);
        expect(array_keys($query))->toBe(['daddr', 'q'])
            ->and($query['q'])->toBe('Ríos & "Lagos" <b>#1</b>?x=1');
    });

    it('open apart and give the page away to nobody', function () {
        preg_match_all('#<a\b[^>]*>#', dirSection(dirPlace()), $tags);

        expect($tags[0])->toHaveCount(3);
        foreach ($tags[0] as $tag) {
            expect($tag)->toContain('target="_blank"')->and($tag)->toContain('rel="noopener noreferrer"');
        }
    });

    it('use the coordinates of the place with a point and not a comma, whatever the language', function (string $browser) {
        $links = implode(' ', dirLinks(dirPlace()));

        expect($links)->toContain('-39.28191,-72.22791')->and($links)->not->toContain('-39,28191');
    })->with(['es', 'en']);
});

describe('the copy button', function () {
    it('is hidden until the script shows it, so without JavaScript nobody sees a button that does nothing', function () {
        expect(dirSection(dirPlace()))->toMatch('#<button\b(?=[^>]*\bid="copy-coordinates")(?=[^>]*\bhidden\b)[^>]*>#');
    });

    it('does not send any form', function () {
        expect(dirSection(dirPlace()))->toMatch('#<button\b(?=[^>]*\bid="copy-coordinates")(?=[^>]*\btype="button")[^>]*>#');
    });

    it('carries the coordinates to copy, as they are written on the page', function () {
        expect(dirSection(dirPlace()))->toMatch('#<button\b(?=[^>]*\bid="copy-coordinates")(?=[^>]*\bdata-coordinates="-39\.28191, -72\.22791")[^>]*>#');
    });

    it('says what it does in the language of the person', function (string $browser, string $label) {
        expect(dirSection(dirPlace(), $browser))->toMatch('#<button\b[^>]*\bid="copy-coordinates"[^>]*>\s*'.preg_quote($label, '#').'\s*</button>#u');
    })->with([
        'Spanish browser' => ['es', 'Copiar coordenadas'],
        'English browser' => ['en', 'Copy coordinates'],
    ]);

    it('has a status that screen readers announce, with the messages in the language of the person', function (string $browser, string $copied, string $failed) {
        $section = dirSection(dirPlace(), $browser);

        expect($section)->toMatch('#<p\b(?=[^>]*\bid="copy-status")(?=[^>]*\brole="status")[^>]*></p>#')
            ->and($section)->toMatch('#<button\b(?=[^>]*\bdata-copied="'.preg_quote($copied, '#').'")(?=[^>]*\bdata-failed="'.preg_quote($failed, '#').'")[^>]*>#u');
    })->with([
        'Spanish browser' => ['es', 'Coordenadas copiadas.', 'No pudimos copiarlas. Selecciónalas en la página.'],
        'English browser' => ['en', 'Coordinates copied.', 'Could not copy them. Select them on the page.'],
    ]);
});

describe('where they are not', function () {
    it('is not on the home page, which only has the map', function () {
        dirPlace();

        expect(test()->get('/')->getContent())->not->toContain('id="directions"')->and(test()->get('/')->getContent())->not->toContain('google.com/maps/dir');
    });

    it('is not drawn in the popup of the map: the script of the map knows none of these apps', function () {
        foreach (glob(resource_path('js/*.js')) as $script) {
            $code = file_get_contents($script);

            expect($code)->not->toContain('google.com/maps')->and($code)->not->toContain('maps.apple.com')->and($code)->not->toContain('waze.com');
        }
    });

    it('is not on the page to propose a place', function () {
        $this->seed(ServiceSeeder::class);

        expect($this->actingAs(User::factory()->create())->get('/places/create')->getContent())->not->toContain('id="directions"');
    });
});

describe('the privacy policy', function () {
    it('says that these links open the apps of other companies only when the person presses them', function (string $browser, string $apps) {
        $html = test()->withHeaders(['Accept-Language' => $browser])->get(route('privacy', absolute: false))->getContent();

        expect(strip_tags($html))->toMatch($apps);
    })->with([
        'Spanish' => ['es', '/Google Maps[^.]*Apple Maps[^.]*Waze[^.]*(solo|únicamente)[^.]*(pulsas|abres|eliges)/u'],
        'English' => ['en', '/Google Maps[^.]*Apple Maps[^.]*Waze[^.]*only[^.]*(press|open|choose|tap)/u'],
    ]);
});
