<?php

use App\Models\User;

/**
 * The theme-color tags of the home page, as media => colour ('' when the tag has no media).
 *
 * @return array<string, string>
 */
function themeColors(?User $user = null, array $cookies = []): array
{
    $client = $user ? test()->actingAs($user) : test();

    $html = $client->withCookies($cookies)->get('/')->getContent();

    preg_match('#<head>.*?</head>#s', $html, $head);
    preg_match_all('#<meta\b([^>]*\bname="theme-color"[^>]*)>#', $head[0] ?? '', $tags, PREG_SET_ORDER);

    $colors = [];

    foreach ($tags as $tag) {
        preg_match('#content="([^"]*)"#', $tag[1], $content);
        preg_match('#media="([^"]*)"#', $tag[1], $media);
        $colors[$media[1] ?? ''] = $content[1] ?? '';
    }

    return $colors;
}

describe('the colour of the browser bar on a phone', function () {
    // The header is what touches the bar, so the bar takes the colour of the header, which is the card.
    it('follows the setting of the phone while nobody has chosen, one colour for each setting', function () {
        expect(themeColors())->toBe([
            '(prefers-color-scheme: light)' => lightPalette()['card'],
            '(prefers-color-scheme: dark)' => darkPalette()['card'],
        ]);
    });

    it('is the one of the chosen theme, and only that one, because the setting of the phone no longer decides', function (string $theme, array $palette) {
        $user = User::factory()->create();
        $user->forceFill(['theme' => $theme])->save();

        expect(themeColors($user))->toBe(['' => $palette['card']]);
    })->with([
        'light chosen' => ['light', fn () => lightPalette()],
        'dark chosen' => ['dark', fn () => darkPalette()],
    ]);

    it('follows the cookie of this device as well', function () {
        // The test client keeps cookies once given, so the cookie cases go last.
        expect(themeColors(null, ['theme' => 'dark']))->toBe(['' => darkPalette()['card']])
            ->and(themeColors(null, ['theme' => 'light']))->toBe(['' => lightPalette()['card']]);
    });

    it('ignores a cookie that is not one of our themes', function () {
        expect(array_keys(themeColors(null, ['theme' => 'sepia'])))->toBe([
            '(prefers-color-scheme: light)',
            '(prefers-color-scheme: dark)',
        ]);
    });
});
