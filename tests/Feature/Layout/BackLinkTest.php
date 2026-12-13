<?php

use App\Models\Place;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * The pages of the account have a small link over the title to go back to the home page, in words.
 */
function backLinkPages(): array
{
    return [
        'my places' => fn (User $user) => '/my-places',
        'propose a place' => fn (User $user) => '/places/create',
        'settings' => fn (User $user) => '/settings',
        'edit a place' => fn (User $user) => route('places.edit', Place::factory()->ownedBy($user)->create(['name' => 'Los Coihues']), absolute: false),
    ];
}

function backLinkPage(string $uri, string $browser = 'es', ?User $user = null): TestResponse
{
    return test()->actingAs($user ?? User::factory()->create())->withHeaders(['Accept-Language' => $browser])->get($uri);
}

function backLinkMain(string $uri, string $browser = 'es'): string
{
    preg_match('#<main.*?</main>#s', backLinkPage($uri, $browser)->getContent(), $main);

    return $main[0] ?? '';
}

describe('the link', function () {
    it('leads to the home page, with its words in their language, over the title', function (string $page, string $locale) {
        $user = User::factory()->create();
        $uri = backLinkPages()[$page]($user);

        preg_match('#<main.*?</main>#s', backLinkPage($uri, $locale, $user)->getContent(), $main);

        expect($main[0])->toMatch('#<a\b[^>]*\bhref="'.preg_quote(route('home'), '#').'"[^>]*>\s*<svg\b[^>]*>.*?</svg>\s*'.preg_quote(e(trans('layout.back_to_home', [], $locale)), '#').'\s*</a>\s*<h1\b#s');
    })->with(function () {
        foreach (array_keys(backLinkPages()) as $page) {
            yield "$page, Spanish" => [$page, 'es'];
            yield "$page, English" => [$page, 'en'];
        }
    });

    it('draws its arrow with the page, hidden from screen readers, so they only read the words', function () {
        expect(backLinkMain('/my-places'))->toMatch('#<a\b[^>]*\bhref="'.preg_quote(route('home'), '#').'"[^>]*>\s*<svg\b[^>]*\baria-hidden="true"[^>]*>#');
    });

    it('is big enough to touch', function () {
        expect(backLinkMain('/my-places'))->toMatch('#<a\b(?=[^>]*\bhref="'.preg_quote(route('home'), '#').'")(?=[^>]*\bmin-h-11\b)[^>]*>#');
    });

    it('is not on the home page, which is where it leads', function () {
        preg_match('#<main.*?</main>#s', test()->get('/')->getContent(), $main);

        expect($main[0])->not->toContain(trans('layout.back_to_home', [], 'es'));
    });

    it('has its text in every language, not copied from one to the other', function () {
        expect(trans('layout.back_to_home', [], 'es'))->not->toBe('layout.back_to_home')->not->toBe(trans('layout.back_to_home', [], 'en'));
    });
});
