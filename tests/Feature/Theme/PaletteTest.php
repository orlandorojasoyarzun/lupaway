<?php

/**
 * The colours of the application have names that say what they are for, and a value for the light theme
 * and another for the dark one. These tests read them from the stylesheet and from the templates.
 */
const PALETTE_NAMES = ['page', 'card', 'content', 'content-muted', 'accent', 'on-accent', 'line', 'highlight', 'danger', 'field-border',
    'status-approved', 'status-approved-bg', 'status-approved-line',
    'status-pending', 'status-pending-bg', 'status-pending-line',
    'status-rejected', 'status-rejected-bg', 'status-rejected-line'];

describe('the names of the colours', function () {
    it('are defined for the light theme', function () {
        expect(array_keys(lightPalette()))->toEqualCanonicalizing(PALETTE_NAMES);
    });

    it('are defined for the dark theme, the same ones', function () {
        expect(array_keys(darkPalette()))->toEqualCanonicalizing(PALETTE_NAMES);
    });

    it('become utilities such as bg-page and text-content, which follow whichever theme is active', function () {
        $theme = cssBlock(stylesheet(), '@theme inline');

        foreach (PALETTE_NAMES as $name) {
            expect($theme)->toContain("--color-{$name}: var(--{$name});");
        }
    });
});

describe('the palette of the logo', function () {
    it('is the light theme approved for the application', function () {
        expect(lightPalette())->toMatchArray([
            'page' => '#fafaf9',
            'card' => '#ffffff',
            'content' => '#1c1917',
            'content-muted' => '#57534e',
            'accent' => '#014547',
            'on-accent' => '#ffffff',
            'highlight' => '#feb206',
        ]);
    });

    it('is the dark theme approved for the application: the lime of the logo takes the place of the teal', function () {
        expect(darkPalette())->toMatchArray([
            'page' => '#0b1d1e',
            'card' => '#12302f',
            'content' => '#e7f0ef',
            'content-muted' => '#a7bdbb',
            'accent' => '#b2dd2a',
            'on-accent' => '#0b1d1e',
            'highlight' => '#feb206',
        ]);
    });
});

describe('legibility', function () {
    // Text needs 4.5 to 1 (WCAG AA). If someone changes a colour and a pair falls below it, this fails.
    it('keeps every text and background pair readable, in both themes', function (string $theme, string $text, string $background) {
        $palette = $theme === 'light' ? lightPalette() : darkPalette();

        expect(contrast($palette[$text], $palette[$background]))->toBeGreaterThanOrEqual(4.5);
    })->with(function () {
        foreach (['light', 'dark'] as $theme) {
            foreach ([
                ['content', 'page'],
                ['content', 'card'],
                ['content-muted', 'page'],
                ['content-muted', 'card'],
                ['accent', 'page'],
                ['accent', 'card'],
                ['on-accent', 'accent'],
                ['danger', 'page'],
                ['danger', 'card'],
                ['status-approved', 'status-approved-bg'],
                ['status-pending', 'status-pending-bg'],
                ['status-rejected', 'status-rejected-bg'],
            ] as [$text, $background]) {
                yield "$theme: $text on $background" => [$theme, $text, $background];
            }
        }
    });

    it('keeps the lines visible against the page and the cards, in both themes', function (string $theme) {
        $palette = $theme === 'light' ? lightPalette() : darkPalette();

        expect(contrast($palette['line'], $palette['page']))->toBeGreaterThanOrEqual(1.1)
            ->and(contrast($palette['line'], $palette['card']))->toBeGreaterThanOrEqual(1.1);
    })->with(['light', 'dark']);

    // The edge of a field is what tells where to type, so it is a part of the interface and needs 3 to 1 (WCAG 1.4.11).
    // The line of the cards, at 1.3 to 1, is too faint for that and is not used for fields.
    it('keeps the edge of the fields visible against the page and against the field itself, in both themes', function (string $theme) {
        $palette = $theme === 'light' ? lightPalette() : darkPalette();

        expect(contrast($palette['field-border'], $palette['page']))->toBeGreaterThanOrEqual(3.0)
            ->and(contrast($palette['field-border'], $palette['card']))->toBeGreaterThanOrEqual(3.0);
    })->with(['light', 'dark']);

    it('has an error colour that is not the accent, so a failure does not look like a link or a title', function (string $theme) {
        $palette = $theme === 'light' ? lightPalette() : darkPalette();

        expect($palette['danger'])->not->toBe($palette['accent']);
    })->with(['light', 'dark']);

    it('knows the highlight is too light to be text on the light page', function () {
        // Amber on the light page is 1.7 to 1. It can colour a background or a line, never words.
        expect(contrast(lightPalette()['highlight'], lightPalette()['page']))->toBeLessThan(4.5);
    });
});

describe('following the phone or browser when nothing was chosen', function () {
    it('uses the dark colours when the system asks for dark, unless light was chosen on purpose', function () {
        expect(systemDarkPalette())->toBe(darkPalette());
    });

    it('tells the browser which colours the page uses, so scrollbars and form controls follow', function () {
        $css = stylesheet();

        expect(cssBlock($css, "\n:root {"))->toContain('color-scheme: light')
            ->and(cssBlock($css, ":root[data-theme='dark'] {"))->toContain('color-scheme: dark')
            ->and(cssBlock(cssBlock($css, '@media (prefers-color-scheme: dark)'), ":root:not([data-theme='light']) {"))->toContain('color-scheme: dark');
    });
});

describe('the templates', function () {
    $templates = fn () => collect(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'), FilesystemIterator::SKIP_DOTS)))
        ->filter(fn ($file) => str_ends_with($file->getFilename(), '.blade.php'))
        ->mapWithKeys(fn ($file) => [str_replace(resource_path('views').'/', '', $file->getPathname()) => file_get_contents($file->getPathname())]);

    it('use the names of the colours and not fixed ones, so the dark theme needs no change in any of them', function () use ($templates) {
        $fixed = '/\b(?:bg|text|border|ring|outline|divide|placeholder|fill|stroke|shadow|from|via|to)-(?:white|black|stone|gray|slate|zinc|neutral|red|green|blue|amber|lime|teal|brand)(?:-[a-z0-9]+)?(?:\/\d+)?\b/';

        $offenders = $templates()
            ->map(fn ($html) => preg_match_all($fixed, $html, $found) ? array_unique($found[0]) : [])
            ->filter()
            ->map(fn ($found) => implode(', ', $found));

        expect($offenders->all())->toBe([]);
    });

    it('never write words in the highlight colour', function () use ($templates) {
        $offenders = $templates()->filter(fn ($html) => str_contains($html, 'text-highlight'))->keys();

        expect($offenders->all())->toBe([]);
    });
});
