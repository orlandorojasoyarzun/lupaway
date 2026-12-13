<?php

use App\Models\User;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;

/**
 * Not everybody knows that the logo leads to the home page, so the header also has a link with a word.
 */
function homeLinkNav(string $locale = 'es', bool $loggedIn = false): string
{
    App::setLocale($locale);

    if ($loggedIn) {
        test()->actingAs(User::factory()->create(['name' => 'Ana Pérez']));
    }

    preg_match('#<nav\b.*?</nav>#s', Blade::render('<x-layouts.app><p>Contenido</p></x-layouts.app>'), $nav);

    return $nav[0];
}

/**
 * The link of the word, whose text is the one of the language, as the HTML of that link.
 */
function homeLink(string $nav, string $locale): ?string
{
    preg_match('#<a\b(?=[^>]*\bhref="'.preg_quote(route('home'), '#').'")[^>]*>\s*'.preg_quote(e(trans('layout.home', [], $locale)), '#').'\s*</a>#', $nav, $link);

    return $link[0] ?? null;
}

describe('the link', function () {
    it('leads to the home page and says so with a word, in their language, to someone who is not logged in', function (string $locale) {
        expect(homeLink(homeLinkNav($locale), $locale))->not->toBeNull();
    })->with(['es', 'en']);

    it('is there too once logged in, in their language', function (string $locale) {
        expect(homeLink(homeLinkNav($locale, loggedIn: true), $locale))->not->toBeNull();
    })->with(['es', 'en']);

    it('comes before the buttons to log in and to sign up', function () {
        expect(homeLinkNav())->toMatch('#'.preg_quote(e(trans('layout.home', [], 'es')), '#').'\s*</a>.*href="'.preg_quote(route('login'), '#').'".*href="'.preg_quote(route('register'), '#').'"#s');
    });

    it('comes before the menu of the account, with nothing else between them', function () {
        expect(homeLinkNav(loggedIn: true))->toMatch('#<a\b[^>]*\bhref="'.preg_quote(route('home'), '#').'"[^>]*>\s*Inicio\s*</a>\s*<details\b[^>]*\bid="account-menu"#s')
            ->not->toMatch('#<span\b[^>]*\baria-hidden="true"[^>]*></span>#');
    });

    it('is big enough to touch', function () {
        expect(homeLink(homeLinkNav(), 'es'))->toMatch('#\bmin-h-11\b#');
    });

    it('has its text in every language, not copied from one to the other', function () {
        expect(trans('layout.home', [], 'es'))->not->toBe('layout.home')->not->toBe(trans('layout.home', [], 'en'));
    });
});

describe('the page where the person is', function () {
    it('is marked on the home page, for someone who is logged in', function () {
        test()->actingAs(User::factory()->create());

        preg_match('#<nav\b.*?</nav>#s', test()->get('/')->getContent(), $nav);

        expect(homeLink($nav[0], 'en'))->toContain('aria-current="page"');
    });

    it('is marked with bold letters, as the pages of the menu, and not with an underline, which is what the mouse shows', function () {
        $link = homeLink(homeLinkNav(), 'es');

        expect($link)->toContain('aria-[current=page]:font-semibold')
            ->not->toContain('aria-[current=page]:underline')
            ->and($link)->toContain('hover:underline');
    });

    it('is not marked on other pages', function () {
        test()->actingAs(User::factory()->create());

        preg_match('#<nav\b.*?</nav>#s', test()->get('/my-places')->getContent(), $nav);

        expect(homeLink($nav[0], 'en'))->not->toContain('aria-current');
    });
});

describe('the home page for someone who is not logged in', function () {
    it('has no link home, because they are already there: only the buttons to log in and to sign up', function (string $locale) {
        preg_match('#<nav\b.*?</nav>#s', test()->withHeaders(['Accept-Language' => $locale])->get('/')->getContent(), $nav);

        expect(homeLink($nav[0], $locale))->toBeNull()
            ->and($nav[0])->toContain('href="'.route('login').'"')
            ->and($nav[0])->toContain('href="'.route('register').'"');
    })->with(['es', 'en']);

    it('has the link home on the other pages, where it is a way back', function (string $path) {
        preg_match('#<nav\b.*?</nav>#s', test()->withHeaders(['Accept-Language' => 'es'])->get($path)->getContent(), $nav);

        expect(homeLink($nav[0], 'es'))->not->toBeNull();
    })->with(['/login', '/register']);

    it('keeps the link home for someone who is logged in, on the home page too', function () {
        test()->actingAs(User::factory()->create());

        preg_match('#<nav\b.*?</nav>#s', test()->withHeaders(['Accept-Language' => 'es'])->get('/')->getContent(), $nav);

        expect(homeLink($nav[0], 'es'))->not->toBeNull();
    });
});

describe('the space between the items', function () {
    it('is tight only for the menu of someone who is logged in, so the buttons to log in and to sign up keep their space', function () {
        expect(homeLinkNav())->not->toContain('sm:gap-1')
            ->and(homeLinkNav(loggedIn: true))->toContain('sm:gap-1');
    });
});
