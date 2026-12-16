<?php

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;

/**
 * The text of the description tag of a page made with the base layout, as a person would read it.
 */
function descriptionOf(string $locale = 'es', ?string $description = null): ?string
{
    App::setLocale($locale);

    $html = Blade::render('<x-layouts.app :description="$description"><p>Contenido</p></x-layouts.app>', ['description' => $description]);

    return preg_match_all('#<meta name="description" content="([^"]*)">#', $html, $found) === 1
        ? html_entity_decode($found[1][0])
        : null;
}

describe('the description of a page', function () {
    it('is the general one of the site, in the language being used', function (string $locale) {
        expect(descriptionOf($locale))->toBe(trans('layout.description', [], $locale));
    })->with(['es', 'en']);

    it('is written in each language, not copied from one to the other', function () {
        expect(descriptionOf('es'))->not->toBe(descriptionOf('en'));
    });

    it('has a length that search engines show whole and that still says something', function (string $locale) {
        expect(mb_strlen(descriptionOf($locale)))->toBeBetween(50, 160);
    })->with(['es', 'en']);

    it('says the same as the home page: its headline and its subtitle, with no region', function (string $locale) {
        $description = trans('layout.description', [], $locale);

        expect($description)->toContain(trans('home.headline', [], $locale))
            ->and($description)->toContain(trans('home.intro', [], $locale))
            ->and($description)->not->toMatch('/(sur de Chile|southern Chile|directorio|directory)/');
    })->with(['es', 'en']);

    it('can be replaced by the one of a page', function () {
        expect(descriptionOf('es', 'Un lugar junto al lago.'))->toBe('Un lugar junto al lago.');
    });

    it('falls back to the general one when the page gives an empty text', function () {
        expect(descriptionOf('es', ''))->toBe(trans('layout.description', [], 'es'));
    });

    it('escapes the text of a page, so it can not close the tag', function () {
        $html = Blade::render('<x-layouts.app description=\'"><script>alert(1)</script>\'><p>x</p></x-layouts.app>');

        expect($html)->not->toContain('<script>alert(1)</script>');
    });

    it('is on the home page, in the language of the person', function (string $browser, string $locale) {
        $html = test()->withHeaders(['Accept-Language' => $browser])->get('/')->getContent();

        expect($html)->toContain('<meta name="description" content="'.e(trans('layout.description', [], $locale)).'">');
    })->with([
        'Spanish browser' => ['es-CL,es;q=0.9', 'es'],
        'English browser' => ['en-US,en;q=0.9', 'en'],
    ]);
});
