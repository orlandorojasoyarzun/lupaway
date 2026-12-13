<?php

use App\Models\User;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;

/**
 * A page made with the base layout, in the language being used.
 */
function layoutPage(string $locale = 'es', ?string $title = null, string $content = '<p>Contenido</p>'): string
{
    App::setLocale($locale);

    return Blade::render(
        '<x-layouts.app :title="$title">'.$content.'</x-layouts.app>',
        ['title' => $title],
    );
}

describe('the document', function () {
    it('declares the language being used', function (string $locale) {
        expect(layoutPage($locale))->toContain('<html lang="'.$locale.'"');
    })->with(['es', 'en']);

    it('is readable on a phone and declares its characters', function () {
        expect(layoutPage())
            ->toContain('<meta charset="utf-8">')
            ->toContain('<meta name="viewport" content="width=device-width, initial-scale=1">');
    });

    it('is titled with the name of the page and of the site', function () {
        expect(layoutPage('es', 'Mapa'))->toContain('<title>Mapa | LupaWay</title>');
    });

    it('is titled with the name of the site alone when the page has no name', function () {
        expect(layoutPage('es'))->toContain('<title>LupaWay</title>');
    });

    it('escapes the name of the page', function () {
        $html = layoutPage('es', '<script>alert(1)</script>');

        expect($html)->not->toContain('<script>alert(1)</script>')
            ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt; | LupaWay');
    });

    it('loads Livewire', function () {
        expect(layoutPage())->toContain('livewire.js')->toContain('[wire\\:loading]');
    });
});

describe('the header', function () {
    it('shows the logo, which leads to the home page', function () {
        expect(layoutPage())->toMatch('#<a href="'.preg_quote(url('/'), '#').'"[^>]*>\s*<img src="[^"]*lupaway-logo-horizontal\.svg"#');
    });

    it('gives the logo a text for those who can not see it, and a size so the page does not jump', function () {
        expect(layoutPage())->toMatch('#<img [^>]*alt="LupaWay"[^>]*>#')
            ->and(layoutPage())->toMatch('#<img [^>]*width="\d+"[^>]*height="\d+"#');
    });

    it('uses a logo file that exists', function () {
        preg_match('#<img src="([^"]*lupaway-logo-horizontal\.svg)"#', layoutPage(), $found);

        $path = parse_url($found[1] ?? '', PHP_URL_PATH);

        expect($path)->not->toBeEmpty()
            ->and(file_exists(public_path($path)))->toBeTrue();
    });

    it('names its navigation in the language being used', function (string $locale, string $name) {
        expect(layoutPage($locale))->toContain('<nav aria-label="'.$name.'"');
    })->with([
        'Spanish' => ['es', 'Principal'],
        'English' => ['en', 'Main'],
    ]);
});

describe('moving by keyboard', function () {
    it('offers a link to skip to the content, in the language being used', function (string $locale, string $text) {
        expect(layoutPage($locale))->toMatch('#<a href="\#main-content"[^>]*>\s*'.preg_quote($text, '#').'\s*</a>#');
    })->with([
        'Spanish' => ['es', 'Saltar al contenido'],
        'English' => ['en', 'Skip to content'],
    ]);

    it('puts that link before everything else, so it is the first thing reached', function () {
        $html = layoutPage();

        expect(strpos($html, 'href="#main-content"'))->toBeLessThan(strpos($html, '<header'));
    });

    it('has a main area where that link leads, holding the content of the page', function () {
        expect(layoutPage('es', null, '<p>Hola mundo</p>'))->toMatch('#<main id="main-content"[^>]*>\s*<p>Hola mundo</p>\s*</main>#');
    });
});

describe('where the skip link lands', function () {
    it('can receive the keyboard focus, so the jump really moves it', function () {
        expect(layoutPage())->toMatch('#<main id="main-content"[^>]*tabindex="-1"#');
    });
});

describe('the account area', function () {
    it('offers to log in or sign up to someone without an account session', function (string $locale, string $login, string $register) {
        $html = layoutPage($locale);

        expect($html)->toContain('href="'.route('login').'"')->toContain($login)
            ->and($html)->toContain('href="'.route('register').'"')->toContain($register)
            ->and($html)->not->toContain('action="'.route('logout').'"');
    })->with([
        'Spanish' => ['es', 'Entrar', 'Crear cuenta'],
        'English' => ['en', 'Log in', 'Create account'],
    ]);

    it('greets the person and offers to log out instead, once logged in', function (string $locale, string $logout) {
        $this->actingAs(User::factory()->create(['name' => 'Ana Pérez']));

        $html = layoutPage($locale);

        expect($html)->toContain('Ana Pérez')->toContain($logout)
            ->and($html)->not->toContain('href="'.route('login').'"')
            ->and($html)->not->toContain('href="'.route('register').'"');
    })->with([
        'Spanish' => ['es', 'Cerrar sesión'],
        'English' => ['en', 'Log out'],
    ]);

    it('logs out with a form that sends a POST with a token, never with a plain link', function () {
        $this->actingAs(User::factory()->create());

        expect(layoutPage())->toMatch('#<form method="POST" action="'.preg_quote(route('logout'), '#').'"[^>]*>\s*<input type="hidden" name="_token"#');
    });

    it('escapes the name of the person', function () {
        $this->actingAs(User::factory()->create(['name' => '<b>Ana</b>']));

        expect(layoutPage())->not->toContain('<b>Ana</b>')->toContain('&lt;b&gt;Ana&lt;/b&gt;');
    });
});

describe('the footer', function () {
    it('names the site and the year', function () {
        expect(layoutPage())->toMatch('#<footer[^>]*>.*LupaWay.*'.now()->year.'.*</footer>#s');
    });
});

describe('the home page', function () {
    it('is made with the layout', function () {
        $this->get('/')
            ->assertOk()
            ->assertSee('<title>LupaWay</title>', false)
            ->assertSee('href="#main-content"', false)
            ->assertSee('lupaway-logo-horizontal.svg', false);
    });
});
