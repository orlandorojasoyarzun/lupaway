<?php

/**
 * The teal of the logo is almost invisible on the dark theme, so the dark theme has a logo of its own.
 */
function darkLogoFile(): string
{
    return public_path('images/lupaway-logo-horizontal-dark.svg');
}

it('has a logo for the dark theme, made of the same shapes in colours that can be seen on it', function () {
    expect(file_exists(darkLogoFile()))->toBeTrue();

    preg_match_all('/fill="(#[0-9a-fA-F]{6})"/', file_get_contents(darkLogoFile()), $found);

    $darkCard = darkPalette()['card'];

    expect($found[1])->not->toBeEmpty();

    foreach (array_unique($found[1]) as $colour) {
        // 3 to 1 is what WCAG asks of graphics that are not text.
        expect(contrast(strtolower($colour), $darkCard))->toBeGreaterThanOrEqual(3.0, "$colour is hard to see on the dark card");
    }
});

it('has the same drawing in both logos, so the brand does not change with the theme', function () {
    $light = file_get_contents(public_path('images/lupaway-logo-horizontal.svg'));
    $dark = file_get_contents(darkLogoFile());

    $shapes = fn (string $svg) => preg_match_all('/ d="([^"]+)"/', $svg, $found) ? $found[1] : [];

    expect($shapes($dark))->toBe($shapes($light))
        ->and(preg_match('/viewBox="([^"]+)"/', $dark, $a) && preg_match('/viewBox="([^"]+)"/', $light, $b) ? $a[1] === $b[1] : false)->toBeTrue();
});

describe('the header', function () {
    it('carries both logos, the one for the light theme first, each with a text and a size', function () {
        $html = test()->get('/')->getContent();

        preg_match('#<header.*?</header>#s', $html, $header);

        preg_match_all('#<img src="([^"]*lupaway-logo-horizontal(?:-dark)?\.svg)"([^>]*)>#', $header[0], $logos, PREG_SET_ORDER);

        expect($logos)->toHaveCount(2)
            ->and($logos[0][1])->toEndWith('lupaway-logo-horizontal.svg')
            ->and($logos[1][1])->toEndWith('lupaway-logo-horizontal-dark.svg')
            ->and($logos[0][2])->toContain('alt="LupaWay"')->toMatch('#width="\d+"[^>]*height="\d+"#')
            ->and($logos[1][2])->toContain('alt="LupaWay"')->toMatch('#width="\d+"[^>]*height="\d+"#');
    });

    it('shows only one of them, the one that suits the theme, also when the phone decides', function () {
        $css = str_replace('"', "'", file_get_contents(resource_path('css/app.css')));
        $html = test()->get('/')->getContent();

        expect($html)->toContain('logo-on-light')->toContain('logo-on-dark')
            ->and($css)->toContain(":root[data-theme='dark'] .logo-on-light")
            ->and($css)->toContain(":root[data-theme='dark'] .logo-on-dark")
            ->and($css)->toContain(':root:not([data-theme]) .logo-on-light')
            ->and($css)->toContain(':root:not([data-theme]) .logo-on-dark');
    });
});
