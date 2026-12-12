<?php

use App\Models\User;
use Database\Seeders\ServiceSeeder;

/**
 * The map of the form of a place. How it behaves is checked in tests/js; these tests check what the server sends for
 * it: the panel, hidden until the script shows it, with the tiles, the centre and the texts in the language of the
 * person, and the few things that the page may load from outside.
 */
function mapPage(string $browser = 'es'): string
{
    test()->seed(ServiceSeeder::class);

    return test()->actingAs(User::factory()->create())->withHeaders(['Accept-Language' => $browser])->get('/places/create')->getContent();
}

function mapPanel(string $browser = 'es'): string
{
    preg_match('#<div\b(?=[^>]*\bid="map-panel")[^>]*>#', mapPage($browser), $panel);

    return $panel[0] ?? '';
}

describe('the configuration', function () {
    it('uses the tiles of OpenStreetMap and says whose they are', function () {
        expect(config('places.map.tiles'))->toBe('https://tile.openstreetmap.org/{z}/{x}/{y}.png')
            ->and(config('places.map.attribution'))->toContain('OpenStreetMap')
            ->and(config('places.map.attribution'))->toContain('https://www.openstreetmap.org/copyright');
    });

    it('starts over the south of Chile, inside the limits of the country', function () {
        [$latitude, $longitude] = config('places.map.center');

        expect(config('places.map.zoom'))->toBe(7)
            ->and($latitude)->toBeBetween(config('places.bounds.south'), config('places.bounds.north'))
            ->and($longitude)->toBeBetween(config('places.bounds.west'), config('places.bounds.east'))
            ->and(config('places.map.max_zoom'))->toBe(19);
    });
});

describe('the panel', function () {
    it('is hidden until the script shows it, so without JavaScript nobody sees an empty box', function () {
        expect(mapPanel())->toMatch('#\bhidden\b#');
    });

    it('carries the settings of the map', function () {
        $panel = mapPanel();

        [$latitude, $longitude] = config('places.map.center');

        expect($panel)->toContain('data-tiles="'.e(config('places.map.tiles')).'"')
            ->and($panel)->toContain('data-attribution="'.e(config('places.map.attribution')).'"')
            ->and($panel)->toContain('data-center-latitude="'.$latitude.'"')
            ->and($panel)->toContain('data-center-longitude="'.$longitude.'"')
            ->and($panel)->toContain('data-zoom="'.config('places.map.zoom').'"')
            ->and($panel)->toContain('data-max-zoom="'.config('places.map.max_zoom').'"');
    });

    it('carries the name of the marker in the language of the person', function (string $browser, string $locale) {
        expect(mapPanel($browser))->toContain('data-marker-label="'.e(trans('places.create.map_marker', [], $locale)).'"');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('has the box of the map, with a name for screen readers and the hint that explains it', function (string $browser, string $locale) {
        $page = mapPage($browser);

        expect($page)->toMatch('#<div\b(?=[^>]*\bid="map")(?=[^>]*\baria-label="'.preg_quote(e(trans('places.create.map_label', [], $locale)), '#').'")(?=[^>]*\baria-describedby="map-hint")[^>]*></div>#')
            ->and($page)->toMatch('#<p\b[^>]*\bid="map-hint"[^>]*>\s*'.preg_quote(e(trans('places.create.map_hint', [], $locale)), '#').'\s*</p>#');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('has a box with a height, so Leaflet has something to draw in', function () {
        expect(mapPage())->toMatch('#<div\b(?=[^>]*\bid="map")(?=[^>]*\bclass="(?:[^"]*\s)?h-(?:\d+|\[[^"\s]+\])[\s"])[^>]*>#');
    });

    it('comes before the coordinates, which sit under it, level with the button that sends the form', function () {
        expect(mapPage())->toMatch('#id="map-panel".*id="map".*id="coordinates".*id="latitude".*id="longitude".*id="locate".*id="locate-status".*type="submit"#s');
    });
});

describe('what the page loads from outside', function () {
    it('is nothing: the tiles are asked for by the script, and the script and the styles are ours', function () {
        $page = mapPage();

        expect($page)->not->toMatch('#<(?:script|link|img|iframe)\b[^>]*\b(?:src|href)="https?://(?!localhost)#');
    });
});

describe('the texts', function () {
    it('are written in every language, not copied from one to the other', function (string $key) {
        expect(trans("places.create.$key", [], 'es'))->not->toBe("places.create.$key")
            ->and(trans("places.create.$key", [], 'es'))->not->toBe(trans("places.create.$key", [], 'en'));
    })->with(['map_label', 'map_hint', 'map_marker']);
});

describe('the script', function () {
    it('is part of the one that the pages load', function () {
        expect(file_get_contents(resource_path('js/app.js')))->toContain("from './map.js'");
    });

    it('uses Leaflet from our own package, in a version that is not a beta, and not from a CDN', function () {
        $package = json_decode(file_get_contents(base_path('package.json')), true);

        expect($package['dependencies']['leaflet'] ?? '')->toMatch('/^\^?1\.\d+\.\d+$/')
            ->and(file_get_contents(resource_path('js/app.js')))->toContain("from 'leaflet'");
    });
});
