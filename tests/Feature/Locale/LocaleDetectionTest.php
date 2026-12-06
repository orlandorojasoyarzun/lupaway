<?php

// The page tells which language it is in through <html lang="...">.
function languageOf(string $acceptLanguage = ''): string
{
    // Test requests carry an English Accept-Language unless told otherwise; an empty one is a browser saying nothing.
    preg_match('/<html lang="([^"]+)"/', test()->withHeaders(['Accept-Language' => $acceptLanguage])->get('/')->getContent(), $found);

    return $found[1] ?? '';
}

describe('language without a saved choice', function () {
    it('is Spanish when the browser says nothing', function () {
        expect(languageOf())->toBe('es');
    });

    it('is English for an English browser', function (string $header) {
        expect(languageOf($header))->toBe('en');
    })->with([
        'plain' => 'en',
        'with a region' => 'en-US',
        'with a region and a fallback' => 'en-GB,en;q=0.9',
    ]);

    it('is Spanish for a Spanish browser', function (string $header) {
        expect(languageOf($header))->toBe('es');
    })->with([
        'plain' => 'es',
        'Chilean' => 'es-CL',
        'Spanish and English, Spanish first' => 'es-CL,es;q=0.9,en;q=0.8',
    ]);

    it('is Spanish when the browser asks for a language the app does not have', function () {
        expect(languageOf('fr-FR,fr;q=0.9'))->toBe('es');
    });

    it('follows the order of preference the browser gives', function (string $header, string $expected) {
        expect(languageOf($header))->toBe($expected);
    })->with([
        'English liked more than Spanish' => ['es;q=0.5, en;q=0.9', 'en'],
        'Spanish liked more than English' => ['en;q=0.2, es;q=0.9', 'es'],
        'unknown first, then English' => ['fr,en;q=0.8', 'en'],
        'no weight means the strongest' => ['en, es;q=0.9', 'en'],
    ]);

    it('is Spanish, without an error, when the header is nonsense', function (string $header) {
        expect(languageOf($header))->toBe('es');
    })->with([
        'random text' => '¿¿??',
        'only weights' => ';q=0.8',
        'wild card' => '*',
        'very long' => str_repeat('x', 5000),
    ]);
});
