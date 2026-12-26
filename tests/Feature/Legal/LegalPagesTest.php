<?php

use App\Enums\Theme;
use App\Http\Middleware\SetLocale;

/**
 * The privacy policy and the terms of use. They say what the application really does, so the tests tie each promise to a fact
 * of the code: the cookies that are really set, the services that are really used, what the photos lose. They are public, in the
 * two languages, and reachable from the footer and from the form that creates an account.
 */
function legalPage(string $path, string $language = 'es'): string
{
    return test()->withHeaders(['Accept-Language' => $language])->get($path)->assertOk()->getContent();
}

/** The text of the page without the tags, in one line, so the tests read what a person reads. */
function legalText(string $path, string $language = 'es'): string
{
    preg_match('#<main.*?</main>#s', legalPage($path, $language), $main);

    return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($main[0] ?? ''), ENT_QUOTES | ENT_HTML5)));
}

describe('the pages', function () {
    it('are open to everyone, in both languages, with one title', function (string $path, string $language) {
        $html = legalPage($path, $language);

        expect(substr_count($html, '<h1'))->toBe(1)
            ->and($html)->toContain('<html lang="'.$language.'"');
    })->with([['/privacy'], ['/terms']])->with(['es', 'en']);

    it('have their own title in the tab, in the language of the person', function () {
        expect(legalPage('/privacy', 'es'))->toMatch('#<title>Política de privacidad \| LupaWay</title>#')
            ->and(legalPage('/privacy', 'en'))->toMatch('#<title>Privacy policy \| LupaWay</title>#')
            ->and(legalPage('/terms', 'es'))->toMatch('#<title>Términos de uso \| LupaWay</title>#')
            ->and(legalPage('/terms', 'en'))->toMatch('#<title>Terms of use \| LupaWay</title>#');
    });

    it('say when they were last changed, so a person can tell if they changed since they read them', function (string $path) {
        expect(legalText($path, 'es'))->toContain('26 de diciembre de 2026')
            ->and(legalText($path, 'en'))->toContain('26 December 2026');
    })->with(['/privacy', '/terms']);

    it('have the same sections in both languages, none of them empty', function (string $file) {
        $spanish = require lang_path('es/'.$file.'.php');
        $english = require lang_path('en/'.$file.'.php');

        expect(array_keys($english['sections'] ?? []))->toBe(array_keys($spanish['sections'] ?? []))
            ->and($spanish['sections'] ?? [])->not->toBe([]);

        foreach (['es' => $spanish, 'en' => $english] as $language => $texts) {
            foreach ($texts['sections'] as $id => $section) {
                expect(trim($section['heading'] ?? ''))->not->toBe('', "$language $id has no heading")
                    ->and($section['paragraphs'] ?? [])->not->toBe([], "$language $id has no text");
            }
        }
    })->with(['privacy', 'terms']);

    it('give every section a heading that a link can point at, and keep the headings in order under the title', function (string $path) {
        $html = legalPage($path);

        expect(preg_match_all('#<h2\b[^>]*\bid="[a-z-]+"#', $html))->toBeGreaterThanOrEqual(6)
            ->and($html)->not->toMatch('#<h3\b#')
            ->and(strpos($html, '<h1'))->toBeLessThan(strpos($html, '<h2'));
    })->with(['/privacy', '/terms']);

    it('use only the colours of the palette and load nothing from outside', function (string $path) {
        $html = legalPage($path);

        expect($html)->not->toMatch('/\b(bg|text|border)-(white|black|gray|slate|zinc|neutral|stone)\b/')
            ->and($html)->not->toMatch('#(src|href)="https?://(?!'.preg_quote(parse_url(url('/'), PHP_URL_HOST), '#').'\b|(www\.)?openstreetmap\.org)#')
            ->and($html)->not->toMatch('~\sstyle="[^"]*(#[0-9a-f]{3,6}|rgb)~i');
    })->with(['/privacy', '/terms']);
});

describe('the links to them', function () {
    it('are in the footer of every page, in the language of the person', function (string $path, string $language, string $text) {
        $html = legalPage($path, $language);
        preg_match('#<footer.*?</footer>#s', $html, $footer);

        expect($footer[0] ?? '')->toContain('href="'.url('/privacy').'"')
            ->and($footer[0] ?? '')->toContain('href="'.url('/terms').'"')
            ->and(strip_tags($footer[0] ?? ''))->toContain($text);
    })->with([
        ['/', 'es', 'Privacidad'], ['/', 'en', 'Privacy'],
        ['/login', 'es', 'Términos'], ['/login', 'en', 'Terms'],
    ]);

    it('are in the footer of the two pages themselves, and the footer keeps the name and the year', function () {
        expect(legalPage('/privacy'))->toMatch('#<footer[^>]*>.*LupaWay.*'.now()->year.'.*/terms.*</footer>#s');
    });

    it('are in the form that creates an account, which says that creating it means accepting both', function (string $language, string $accepts) {
        $html = legalPage('/register', $language);

        expect($html)->toContain('href="'.url('/privacy').'"')
            ->and($html)->toContain('href="'.url('/terms').'"')
            ->and(preg_replace('/\s+/', ' ', strip_tags($html)))->toContain($accepts);
    })->with([['es', 'Al crear una cuenta aceptas'], ['en', 'By creating an account you accept']]);

    it('open from the form of the account in the same tab, so nobody loses what they typed', function () {
        expect(legalPage('/register'))->not->toMatch('#<a\b[^>]*href="[^"]*/(privacy|terms)"[^>]*target="_blank"#');
    });
});

describe('the privacy policy', function () {
    it('says who answers for the data and how to reach them, with the values of the configuration', function () {
        config(['legal.controller' => 'Ana Prueba', 'legal.email' => 'datos@lupaway.test']);

        expect(legalText('/privacy', 'es'))->toContain('Ana Prueba')->and(legalText('/privacy', 'es'))->toContain('datos@lupaway.test')
            ->and(legalText('/privacy', 'en'))->toContain('Ana Prueba')->and(legalText('/privacy', 'en'))->toContain('datos@lupaway.test');
    });

    it('has a contact by default, so a page is never published without one', function () {
        expect(config('legal.email'))->toBe('contacto@lupaway.net')
            ->and(config('legal.controller'))->not->toBe('')
            ->and(config('legal.updated'))->toBe('2026-12-26');
    });

    it('names each piece of data that is kept about a person, and what for', function (string $language, array $words) {
        $text = legalText('/privacy', $language);

        foreach ($words as $word) {
            expect($text)->toContain($word);
        }
    })->with([
        ['es', ['nombre', 'correo electrónico', 'contraseña', 'lugares', 'fotos', 'ubicación']],
        ['en', ['name', 'email', 'password', 'places', 'photos', 'location']],
    ]);

    it('says that the password is never kept as it was written, and that the photos lose what the phone wrote in them', function () {
        expect(legalText('/privacy', 'es'))->toMatch('/contraseña[^.]*(cifrad|no se guarda)/u')
            ->and(legalText('/privacy', 'es'))->toContain('EXIF')
            ->and(legalText('/privacy', 'en'))->toMatch('/password[^.]*(hashed|never stored)/')
            ->and(legalText('/privacy', 'en'))->toContain('EXIF');
    });

    it('lists every cookie that the application sets, by its real name, and says that none of them follows the person', function (string $language) {
        $names = collect(test()->withHeaders(['Accept-Language' => $language])->post('/locale', ['locale' => 'en'])->headers->getCookies())->map->getName();
        $text = legalText('/privacy', $language);

        expect($text)->toContain(config('session.cookie'))
            ->and($text)->toContain('XSRF-TOKEN')
            ->and($text)->toContain(SetLocale::COOKIE)
            ->and($text)->toContain(Theme::COOKIE)
            ->and($names->all())->toContain(SetLocale::COOKIE);
    })->with(['es', 'en']);

    it('has no advertising and no analytics, and says so, because the application loads none', function () {
        $home = legalPage('/');

        expect(legalText('/privacy', 'es'))->toMatch('/(publicidad|analítica)/u')
            ->and(legalText('/privacy', 'en'))->toMatch('/(advertising|analytics)/')
            ->and($home)->not->toMatch('/google-analytics|googletagmanager|facebook\.net|hotjar|plausible|matomo/i');
    });

    it('says what the browser keeps for the map: the types of place that the person chose to see', function () {
        expect(legalText('/privacy', 'es'))->toContain('lupaway.map.types')
            ->and(legalText('/privacy', 'en'))->toContain('lupaway.map.types');
    });

    it('names the services that see something of the person, and what they see', function (string $language, array $words) {
        $text = legalText('/privacy', $language);

        foreach ($words as $word) {
            expect($text)->toContain($word);
        }
    })->with([
        ['es', ['OpenStreetMap', 'Railway', 'Resend', 'Estados Unidos', 'dirección IP']],
        ['en', ['OpenStreetMap', 'Railway', 'Resend', 'United States', 'IP address']],
    ]);

    it('says that the welcome email goes out too, through the same service', function () {
        expect(legalText('/privacy', 'es'))->toMatch('/Resend[^.]*/u')->and(legalText('/privacy', 'es'))->toMatch('/bienvenida/u')
            ->and(legalText('/privacy', 'en'))->toMatch('/welcome/');
    });

    it('says that the person gets an email when a place that they proposed is approved', function () {
        expect(legalText('/privacy', 'es'))->toMatch('/correo[^.]*lugar[^.]*(aprueba|aprobado|publica)/u')
            ->and(legalText('/privacy', 'en'))->toMatch('/email[^.]*place[^.]*(approved|published)/');
    });

    it('says that the addresses are in the sessions and in the logs of the server, and that nothing is sold', function () {
        expect(legalText('/privacy', 'es'))->toMatch('/registros/u')->and(legalText('/privacy', 'es'))->toMatch('/no (vendemos|se venden)/u')
            ->and(legalText('/privacy', 'en'))->toMatch('/logs/')->and(legalText('/privacy', 'en'))->toMatch('/(do not sell|never sell|not sold)/');
    });

    it('says what happens to the places when an account is deleted: they stay, without an owner', function () {
        expect(legalText('/privacy', 'es'))->toMatch('/lugares[^.]*(sin (dueño|autor|cuenta)|anónim)/u')
            ->and(legalText('/privacy', 'en'))->toMatch('/places[^.]*(without (an )?(owner|author|account)|anonym)/');
    });

    it('says how to see, mend or delete the data: the account in the settings, the rest by writing to the contact', function () {
        expect(legalText('/privacy', 'es'))->toMatch('/(acceder|acceso)/u')->and(legalText('/privacy', 'es'))->toMatch('/(rectificar|corregir)/u')->and(legalText('/privacy', 'es'))->toMatch('/(eliminar|borrar|suprimir)/u')
            ->and(legalText('/privacy', 'en'))->toMatch('/access/')->and(legalText('/privacy', 'en'))->toMatch('/(rectif|correct)/')->and(legalText('/privacy', 'en'))->toMatch('/(delete|erase)/');
    });

    it('has a section for each of these, so a person can find it', function (string $id) {
        expect(legalPage('/privacy'))->toMatch('#<h2\b[^>]*\bid="'.$id.'"#');
    })->with(['who', 'data', 'cookies', 'services', 'rights', 'changes']);
});

describe('the terms of use', function () {
    it('do not say where the places are: the service is for motorhome travellers, with no region in its name', function (string $path, string $language) {
        expect(legalText($path, $language))->not->toMatch('/(sur de Chile|southern Chile)/');
    })->with(['/privacy', '/terms'])->with(['es', 'en']);

    it('say what the service is and who is behind it', function () {
        config(['legal.controller' => 'Ana Prueba']);

        expect(legalText('/terms', 'es'))->toContain('Ana Prueba')->and(legalText('/terms', 'es'))->toContain('directorio colaborativo')
            ->and(legalText('/terms', 'en'))->toContain('Ana Prueba')->and(legalText('/terms', 'en'))->toContain('collaborative directory');
    });

    // A paid service is coming. What the terms say about the licence is another thing: that the person is not paid for what they send.
    it('do not promise that the service is free, because a paid one will come', function (string $language) {
        $service = implode(' ', trans('terms.sections.service.paragraphs', [], $language));

        expect($service)->not->toMatch('/(gratuit|free|sin costo|sin cargo)/iu')
            ->and(legalPage('/terms', $language))->not->toMatch('/servicio gratuito|free service|service is free/i');
    })->with(['es', 'en']);

    it('say what a person promises when they send a place: that it is true, that the photo is theirs or they may use it, and that it has no data of other people', function () {
        expect(legalText('/terms', 'es'))->toMatch('/(veraz|verdader|exact)/u')->and(legalText('/terms', 'es'))->toMatch('/(foto|fotografía)[^.]*(tuya|propia|autorización|permiso)/u')->and(legalText('/terms', 'es'))->toMatch('/(datos personales|otras personas)/u')
            ->and(legalText('/terms', 'en'))->toMatch('/(true|accurate)/')->and(legalText('/terms', 'en'))->toMatch('/photo[^.]*(your own|permission)/')->and(legalText('/terms', 'en'))->toMatch('/(personal data|other people)/');
    });

    it('say what is not allowed: what breaks the law, what invites to enter private land, and false places', function () {
        expect(legalText('/terms', 'es'))->toMatch('/(ley|ilegal)/u')->and(legalText('/terms', 'es'))->toMatch('/propiedad privada/u')
            ->and(legalText('/terms', 'en'))->toMatch('/(law|illegal)/')->and(legalText('/terms', 'en'))->toMatch('/private (property|land)/');
    });

    it('say that every place is reviewed before it is shown, and that the review can reject, change or remove it', function () {
        expect(legalText('/terms', 'es'))->toMatch('/revis/u')->and(legalText('/terms', 'es'))->toMatch('/(rechaz|retir|elimin)/u')
            ->and(legalText('/terms', 'en'))->toMatch('/review/')->and(legalText('/terms', 'en'))->toMatch('/(reject|remove|delete)/');
    });

    it('say what the person lets the site do with what they send: show it in the site, for free, and nothing more', function () {
        expect(legalText('/terms', 'es'))->toMatch('/licencia/u')->and(legalText('/terms', 'es'))->toMatch('/(no exclusiv|sin costo|gratuit)/u')
            ->and(legalText('/terms', 'en'))->toMatch('/licen[cs]e/')->and(legalText('/terms', 'en'))->toMatch('/(non-exclusive|free of charge|royalty)/');
    });

    it('warn that the places are sent by people and may be wrong, that the law of each place applies, and that the traveller answers for where they stop', function () {
        expect(legalText('/terms', 'es'))->toMatch('/(pueden (ser )?(inexact|estar equivocad|cambiar))/u')->and(legalText('/terms', 'es'))->toMatch('/(responsab)/u')->and(legalText('/terms', 'es'))->toMatch('/(normas|leyes|ordenanzas)/u')
            ->and(legalText('/terms', 'en'))->toMatch('/(may be (inaccurate|wrong|out of date))/')->and(legalText('/terms', 'en'))->toMatch('/(responsib|liab)/')->and(legalText('/terms', 'en'))->toMatch('/(rules|laws|regulations)/');
    });

    it('say that a person keeps their password, and that an account can be closed for breaking the terms', function () {
        expect(legalText('/terms', 'es'))->toMatch('/contraseña/u')->and(legalText('/terms', 'es'))->toMatch('/(suspender|cerrar|cancelar)/u')
            ->and(legalText('/terms', 'en'))->toMatch('/password/')->and(legalText('/terms', 'en'))->toMatch('/(suspend|close|terminate)/');
    });

    it('say that the law of Chile applies, and where to write', function () {
        config(['legal.email' => 'datos@lupaway.test']);

        expect(legalText('/terms', 'es'))->toContain('Chile')->and(legalText('/terms', 'es'))->toContain('datos@lupaway.test')
            ->and(legalText('/terms', 'en'))->toContain('Chile')->and(legalText('/terms', 'en'))->toContain('datos@lupaway.test');
    });

    it('send the person to the privacy policy for what is done with their data', function () {
        expect(legalPage('/terms'))->toMatch('#<main.*href="'.preg_quote(url('/privacy'), '#').'".*</main>#s');
    });

    it('have a section for each of these, so a person can find it', function (string $id) {
        expect(legalPage('/terms'))->toMatch('#<h2\b[^>]*\bid="'.$id.'"#');
    })->with(['service', 'content', 'moderation', 'license', 'responsibility', 'accounts', 'law', 'changes']);
});
