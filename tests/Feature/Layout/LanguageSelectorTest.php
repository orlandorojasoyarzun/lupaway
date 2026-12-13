<?php

use App\Models\User;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;

function selectorPage(string $locale = 'es'): string
{
    App::setLocale($locale);

    return Blade::render('<x-layouts.app><p>Contenido</p></x-layouts.app>');
}

/**
 * The language buttons of a page, as locale => the attributes of its <button> tag.
 *
 * @return array<string, string>
 */
function languageButtons(string $html): array
{
    preg_match_all('#<button\b([^>]*\bname="locale"[^>]*)>#', $html, $found);

    $buttons = [];

    foreach ($found[1] as $attributes) {
        preg_match('#value="([^"]*)"#', $attributes, $value);
        $buttons[$value[1]] = $attributes;
    }

    return $buttons;
}

function headerOf(string $html): string
{
    preg_match('#<header.*?</header>#s', $html, $found);

    return $found[0] ?? '';
}

describe('the language selector', function () {
    it('is in the header of the page, whoever looks at it', function (bool $loggedIn) {
        if ($loggedIn) {
            $this->actingAs(User::factory()->create());
        }

        expect(languageButtons(headerOf(selectorPage())))->toHaveCount(2);
    })->with([
        'without an account session' => false,
        'with an account session' => true,
    ]);

    it('sends a POST with a token to the place that remembers the choice, never a plain link', function () {
        $header = headerOf(selectorPage());

        expect($header)->toMatch('#<form method="POST" action="'.preg_quote(route('locale.update'), '#').'"[^>]*>(?:(?!</form>).)*name="_token"#s');
    });

    it('has a button for each supported language, shown by its short code', function (string $pageLanguage) {
        $html = $pageLanguage === 'es' ? selectorPage('es') : selectorPage('en');

        preg_match('#<button\b[^>]*value="es"[^>]*>\s*(.*?)\s*</button>#s', $html, $spanish);
        preg_match('#<button\b[^>]*value="en"[^>]*>\s*(.*?)\s*</button>#s', $html, $english);

        expect(array_keys(languageButtons($html)))->toBe(['es', 'en'])
            ->and($spanish[1] ?? null)->toBe('ES')
            ->and($english[1] ?? null)->toBe('EN');
    })->with(['es', 'en']);

    it('follows the list of supported languages, so adding one adds a button', function () {
        config([
            'app.supported_locales' => ['es', 'en', 'pt'],
            'app.locale_names' => ['es' => 'Español', 'en' => 'English', 'pt' => 'Português'],
        ]);

        $html = selectorPage();

        expect(array_keys(languageButtons($html)))->toBe(['es', 'en', 'pt'])
            ->and($html)->toMatch('#<button\b[^>]*value="pt"[^>]*>\s*PT\s*</button>#')
            ->and(languageButtons($html)['pt'])->toContain('Português');
    });

    it('falls back to the code when a language has no name of its own', function () {
        config([
            'app.supported_locales' => ['es', 'en', 'pt'],
            'app.locale_names' => ['es' => 'Español', 'en' => 'English'],
        ]);

        expect(languageButtons(selectorPage())['pt'])->toContain('aria-label="Cambiar a PT"');
    });

    it('marks the language in use, and only that one', function (string $active, string $other) {
        $buttons = languageButtons(selectorPage($active));

        expect($buttons[$active])->toContain('aria-current="true"')
            ->and($buttons[$other])->not->toContain('aria-current');
    })->with([
        'Spanish' => ['es', 'en'],
        'English' => ['en', 'es'],
    ]);

    it('tells a screen reader the language of each button, so "English" is not read with a Spanish accent', function () {
        $buttons = languageButtons(selectorPage('es'));

        expect($buttons['es'])->toContain('lang="es"')
            ->and($buttons['en'])->toContain('lang="en"');
    });

    it('says what a button does, in the language of the page, keeping its visible name inside', function (string $pageLanguage, string $label) {
        $buttons = languageButtons(selectorPage($pageLanguage));
        $other = $pageLanguage === 'es' ? 'en' : 'es';

        expect($buttons[$other])->toContain('aria-label="'.$label.'"');
    })->with([
        'Spanish page' => ['es', 'Cambiar a English'],
        'English page' => ['en', 'Switch to Español'],
    ]);

    it('announces the language in use by its full name, since only its code is shown', function (string $locale, string $name) {
        expect(languageButtons(selectorPage($locale))[$locale])->toContain('aria-label="'.$name.'"');
    })->with([
        'Spanish' => ['es', 'Español'],
        'English' => ['en', 'English'],
    ]);

    it('always contains the visible code inside the announced name, so voice control can find it', function (string $locale) {
        foreach (languageButtons(selectorPage($locale)) as $code => $attributes) {
            preg_match('#aria-label="([^"]*)"#', $attributes, $label);

            expect(stripos($label[1] ?? '', $code))->not->toBeFalse();
        }
    })->with(['es', 'en']);

    it('is a named group of buttons', function (string $locale, string $name) {
        expect(headerOf(selectorPage($locale)))->toContain('role="group" aria-label="'.$name.'"');
    })->with([
        'Spanish' => ['es', 'Idioma'],
        'English' => ['en', 'Language'],
    ]);

    it('comes after the logo and before the account links, so a phone can lay it out on its own row', function () {
        $header = headerOf(selectorPage());

        expect(strpos($header, '<img'))->toBeLessThan(strpos($header, 'name="locale"'))
            ->and(strpos($header, 'name="locale"'))->toBeLessThan(strpos($header, 'href="'.route('login').'"'));
    });
});

describe('choosing a language with it', function () {
    it('sends exactly what the buttons hold, and the page then comes back in that language', function () {
        $home = $this->get('/')->getContent();

        preg_match('#<form method="POST" action="([^"]+)"#', headerOf($home), $action);

        $response = $this->from(url('/'))->post($action[1], ['locale' => 'en']);

        $response->assertRedirect(url('/'))->assertCookie('locale', 'en');

        $after = $this->withCookies(['locale' => 'en'])->get('/')->getContent();

        expect($after)->toContain('<html lang="en"')
            ->and(languageButtons($after)['en'])->toContain('aria-current="true"');
    });
});

describe('stability when the language changes', function () {
    /**
     * The class attribute of the link or button of the account area that leads to $needle, in a language.
     */
    function accountControlClasses(string $locale, string $needle, bool $loggedIn = false): ?string
    {
        if ($loggedIn) {
            test()->actingAs(User::factory()->create(['name' => 'Ana']));
        }

        App::setLocale($locale);
        $html = Blade::render('<x-layouts.app><p>x</p></x-layouts.app>');

        preg_match('#<nav\b.*?</nav>#s', $html, $nav);
        preg_match('#<(?:a|button)\b[^>]*'.preg_quote($needle, '#').'[^>]*\bclass="([^"]*)"#s', $nav[0] ?? '', $found);

        return $found[1] ?? null;
    }

    it('gives the log in and sign up buttons the same fixed width in every language, so the settings next to them do not move', function (string $needle) {
        $spanish = accountControlClasses('es', 'href="'.route($needle).'"');
        $english = accountControlClasses('en', 'href="'.route($needle).'"');

        expect($spanish)->not->toBeNull()
            ->and($spanish)->toBe($english)
            ->and($spanish)->toMatch('#\bsm:w-\d+\b#');
    })->with([
        'log in' => ['login'],
        'sign up' => ['register'],
    ]);

    it('gives the link to the home page the same fixed width in every language, so the settings next to it do not move', function (bool $loggedIn) {
        $spanish = accountControlClasses('es', 'href="'.route('home').'"', loggedIn: $loggedIn);
        $english = accountControlClasses('en', 'href="'.route('home').'"', loggedIn: $loggedIn);

        expect($spanish)->not->toBeNull()
            ->and($spanish)->toBe($english)
            ->and($spanish)->toMatch('#\bsm:w-\d+\b#');
    })->with([
        'logged out' => [false],
        'logged in' => [true],
    ]);

    it('gives each language button a fixed width, so the one that is active can not make the pill change size', function () {
        $buttons = languageButtons(selectorPage('es'));

        foreach ($buttons as $attributes) {
            preg_match('#class="([^"]*)"#', $attributes, $class);

            expect($class[1])->toMatch('#(?<![\w:-])w-\d+\b#');
        }
    });
});
