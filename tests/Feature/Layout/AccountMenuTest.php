<?php

use App\Models\User;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;

/**
 * The name of the person in the header is a menu with the pages of their account.
 */
function accountMenuHeader(string $locale = 'es'): string
{
    App::setLocale($locale);

    preg_match('#<nav\b.*?</nav>#s', Blade::render('<x-layouts.app><p>Contenido</p></x-layouts.app>'), $nav);

    return $nav[0];
}

function accountMenuNav(string $locale = 'es', string $name = 'Ana Pérez'): string
{
    test()->actingAs(User::factory()->create(['name' => $name]));

    return accountMenuHeader($locale);
}

function accountMenu(string $locale = 'es', string $name = 'Ana Pérez'): string
{
    preg_match('#<details\b[^>]*\bid="account-menu".*?</details>#s', accountMenuNav($locale, $name), $menu);

    return $menu[0] ?? '';
}

describe('the menu', function () {
    it('is a disclosure that opens from the name of the person, so it also works without JavaScript', function () {
        expect(accountMenu())->toMatch('#^<details\b[^>]*>\s*<summary\b[^>]*>.*Ana Pérez.*</summary>#s');
    });

    it('writes the name escaped, never as code', function () {
        $menu = accountMenu(name: '<b>Ana</b>');

        expect($menu)->not->toContain('<b>Ana</b>')->toContain('&lt;b&gt;Ana&lt;/b&gt;');
    });

    it('draws its arrow with the page, hidden from screen readers', function () {
        expect(accountMenu())->toMatch('#<summary\b.*<svg\b[^>]*aria-hidden="true"[^>]*>.*</svg>.*</summary>#s');
    });

    it('is not offered to someone who is not logged in', function () {
        expect(accountMenuHeader())->not->toContain('account-menu')->not->toContain('<details');
    });
});

describe('what is inside', function () {
    it('has the pages of the account, in their language, after the name', function (string $locale) {
        $menu = accountMenu($locale);

        $mine = preg_quote(e(trans('layout.my_places', [], $locale)), '#');
        $propose = preg_quote(e(trans('layout.propose_place', [], $locale)), '#');

        expect($menu)->toMatch('#</summary>.*<a\b[^>]*\bhref="'.preg_quote(route('places.mine'), '#').'"[^>]*>\s*'.$mine.'\s*</a>.*<a\b[^>]*\bhref="'.preg_quote(route('places.create'), '#').'"[^>]*>\s*'.$propose.'\s*</a>#s');
    })->with(['es', 'en']);

    it('has the pages of the account only inside the menu: the links are not in the header any more', function () {
        $outside = preg_replace('#<details\b.*?</details>#s', '', accountMenuNav());

        expect($outside)->not->toContain(route('places.mine'))->not->toContain(route('places.create'));
    });

    it('has the button to log out as the last thing of the menu, after the pages, in their language', function (string $locale) {
        expect(accountMenu($locale))->toMatch('#href="'.preg_quote(route('settings'), '#').'".*<form method="POST" action="'.preg_quote(route('logout'), '#').'"[^>]*>\s*<input type="hidden" name="_token"[^>]*>\s*<button\b[^>]*type="submit"[^>]*>\s*'.preg_quote(e(trans('layout.log_out', [], $locale)), '#').'\s*</button>\s*</form>\s*</div>\s*</details>$#s');
    })->with(['es', 'en']);

    it('is not in the header any more, outside the menu', function () {
        expect(preg_replace('#<details\b.*?</details>#s', '', accountMenuNav()))->not->toContain(route('logout'));
    });

    it('says to close the session and not only to leave, so it is clear that the account is closed', function () {
        expect(trans('layout.log_out', [], 'es'))->toBe('Cerrar sesión')->and(trans('layout.log_out', [], 'en'))->toBe('Log out');
    });

    it('is given a name for screen readers, in their language', function (string $locale) {
        expect(accountMenu($locale))->toMatch('#<div\b[^>]*\baria-label="'.preg_quote(e(trans('layout.account_menu', [], $locale)), '#').'"#');
    })->with(['es', 'en']);

    it('has texts in every language', function () {
        expect(trans('layout.account_menu', [], 'es'))->not->toBe('layout.account_menu')
            ->and(trans('layout.account_menu', [], 'es'))->not->toBe(trans('layout.account_menu', [], 'en'));
    });
});
