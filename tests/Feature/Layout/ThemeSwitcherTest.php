<?php

/**
 * The theme buttons of a page, as value => ['attributes' => ..., 'content' => ...].
 *
 * @return array<string, array{attributes: string, content: string}>
 */
function themeButtons(string $html): array
{
    preg_match_all('#<button\b([^>]*\bname="theme"[^>]*)>(.*?)</button>#s', $html, $found, PREG_SET_ORDER);

    $buttons = [];

    foreach ($found as $match) {
        preg_match('#value="([^"]*)"#', $match[1], $value);
        $buttons[$value[1]] = ['attributes' => $match[1], 'content' => $match[2]];
    }

    return $buttons;
}

function homeHeader(array $cookies = []): string
{
    $html = test()->withCookies($cookies)->get('/')->getContent();

    preg_match('#<header.*?</header>#s', $html, $found);

    return $found[0] ?? '';
}

describe('the theme switcher', function () {
    it('is in the header of every page, whoever looks at it', function () {
        expect(array_keys(themeButtons(homeHeader())))->toBe(['light', 'dark']);
    });

    it('sends a POST with a token to the place that remembers the choice, never a plain link', function () {
        expect(homeHeader())->toMatch('#<form method="POST" action="'.preg_quote(route('theme.update'), '#').'"[^>]*>(?:(?!</form>).)*name="_token"#s');
    });

    it('has one button for each theme, so nobody has to know which one is on', function () {
        $buttons = themeButtons(homeHeader());

        expect($buttons)->toHaveKeys(['light', 'dark'])
            ->and($buttons['light']['attributes'])->toContain('type="submit"')
            ->and($buttons['dark']['attributes'])->toContain('type="submit"');
    });

    it('shows an icon, which is only decoration, and says what each button does in words', function (string $language, string $group, string $light, string $dark) {
        $header = homeHeader(['locale' => $language]);
        $buttons = themeButtons($header);

        expect($buttons['light']['content'])->toContain('<svg')->toContain('aria-hidden="true"')
            ->and($buttons['dark']['content'])->toContain('<svg')->toContain('aria-hidden="true"')
            ->and($buttons['light']['attributes'])->toContain('aria-label="'.$light.'"')
            ->and($buttons['dark']['attributes'])->toContain('aria-label="'.$dark.'"')
            ->and($header)->toContain('role="group" aria-label="'.$group.'"');
    })->with([
        'Spanish' => ['es', 'Tema', 'Modo claro', 'Modo oscuro'],
        'English' => ['en', 'Theme', 'Light mode', 'Dark mode'],
    ]);

    it('loads nothing from another website to draw its icons', function () {
        expect(homeHeader())->not->toMatch('#<svg[^>]*(?:href|src)="https?://#')
            ->and(homeHeader())->not->toContain('<use');
    });

    it('marks the theme chosen, and only that one', function (string $chosen, string $other) {
        $buttons = themeButtons(homeHeader(['theme' => $chosen]));

        expect($buttons[$chosen]['attributes'])->toContain('aria-current="true"')
            ->and($buttons[$other]['attributes'])->not->toContain('aria-current');
    })->with([
        'light' => ['light', 'dark'],
        'dark' => ['dark', 'light'],
    ]);

    it('marks neither when nothing was chosen, because only the browser knows what the phone uses', function () {
        foreach (themeButtons(homeHeader()) as $button) {
            expect($button['attributes'])->not->toContain('aria-current');
        }
    });

    it('lets the stylesheet mark the theme the browser is using when nothing was chosen', function () {
        $css = str_replace('"', "'", file_get_contents(resource_path('css/app.css')));

        expect(themeButtons(homeHeader())['dark']['attributes'])->toContain('data-theme-option="dark"')
            ->and(themeButtons(homeHeader())['light']['attributes'])->toContain('data-theme-option="light"')
            ->and($css)->toContain(":root:not([data-theme]) [data-theme-option='dark']")
            ->and($css)->toContain(":root[data-theme='dark'] [data-theme-option='dark']")
            ->and($css)->toContain(":root[data-theme='light'] [data-theme-option='light']");
    });

    it('sits after the language and before the account links, so a phone can keep both settings on the first row', function () {
        $header = homeHeader();

        expect(strpos($header, '<img'))->toBeLessThan(strpos($header, 'name="locale"'))
            ->and(strpos($header, 'name="locale"'))->toBeLessThan(strpos($header, 'name="theme"'))
            ->and(strpos($header, 'name="theme"'))->toBeLessThan(strpos($header, 'href="'.route('login').'"'));
    });
});
