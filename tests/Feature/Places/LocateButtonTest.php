<?php

use App\Models\User;
use Database\Seeders\ServiceSeeder;

/**
 * The button that fills the latitude and the longitude with the position of the phone. What the browser does when
 * it is pressed is checked in tests/js; these tests check what the server sends for it: the control, hidden until
 * the script shows it, and its messages in the language of the person.
 */
function locatePage(string $browser = 'es'): string
{
    test()->seed(ServiceSeeder::class);

    return test()->actingAs(User::factory()->create())->withHeaders(['Accept-Language' => $browser])->get('/places/create')->getContent();
}

function locateControl(string $browser = 'es'): string
{
    $page = locatePage($browser);

    preg_match('#<div\b(?=[^>]*\bid="locate")[^>]*>.*?</div>#s', $page, $control);

    return $control[0] ?? '';
}

describe('the control', function () {
    it('is hidden until the script shows it, so without JavaScript nobody sees a button that does nothing', function () {
        expect(locateControl())->toMatch('#^<div\b[^>]*\bhidden\b#');
    });

    it('has a button that does not send the form', function () {
        $control = locateControl();

        expect($control)->toMatch('#<button\b(?=[^>]*\btype="button")(?=[^>]*\bid="locate-button")[^>]*>#')
            ->and($control)->not->toContain('type="submit"');
    });

    it('is an icon without a written text, named for screen readers and for the mouse in the language of the person', function (string $browser, string $locale) {
        $name = preg_quote(e(trans('places.create.locate', [], $locale)), '#');

        preg_match('#<button\b[^>]*\bid="locate-button"[^>]*>(.*?)</button>#s', locateControl($browser), $button);

        expect($button[0])->toMatch('#\baria-label="'.$name.'"#')
            ->and($button[0])->toMatch('#\btitle="'.$name.'"#')
            ->and($button[1])->toMatch('#^\s*<svg\b[^>]*\baria-hidden="true"#')
            ->and(trim(strip_tags($button[1])))->toBe('');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('has a status that a screen reader announces, empty at first, under the coordinates', function () {
        $page = locatePage();

        expect($page)->toMatch('#<p\b(?=[^>]*\bid="locate-status")(?=[^>]*\brole="status")(?=[^>]*\baria-live="polite")[^>]*></p>#')
            ->and($page)->toMatch('#id="locate".*id="locate-status".*type="submit"#s');
    });

    it('carries the messages for the script in the language of the person, so the script has no text of its own', function (string $browser, string $locale) {
        $control = locateControl($browser);

        foreach (['searching' => 'locating', 'found' => 'located', 'denied' => 'location_denied', 'unavailable' => 'location_unavailable', 'timeout' => 'location_timeout'] as $attribute => $key) {
            expect($control)->toMatch('#<div\b[^>]*\bdata-'.$attribute.'="'.preg_quote(e(trans("places.create.$key", [], $locale)), '#').'"#');
        }
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('is in the same row as the latitude and the longitude, after them, and before the button that sends the form', function () {
        expect(locatePage())->toMatch('#id="coordinates".*id="latitude".*id="longitude".*id="locate".*type="submit"#s');
    });
});

describe('the messages', function () {
    it('are written in every language, not copied from one to the other', function (string $key) {
        expect(trans("places.create.$key", [], 'es'))->not->toBe("places.create.$key")
            ->and(trans("places.create.$key", [], 'es'))->not->toBe(trans("places.create.$key", [], 'en'));
    })->with(['locate', 'locating', 'located', 'location_denied', 'location_unavailable', 'location_timeout']);

    it('tell the person what to do when the location is denied or does not arrive', function (string $key) {
        foreach (['es', 'en'] as $locale) {
            expect(mb_strtolower(trans("places.create.$key", [], $locale)))->toMatch('/latitud|latitude|coordenadas|coordinates/');
        }
    })->with(['location_denied', 'location_unavailable', 'location_timeout']);
});

describe('the script', function () {
    it('is part of the one that the pages load', function () {
        expect(file_get_contents(resource_path('js/app.js')))->toContain("from './locate.js'");
    });
});
