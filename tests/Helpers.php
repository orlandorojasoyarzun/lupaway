<?php

use App\Models\Place;
use App\Models\Service;

// Shared by the place search tests, so each file can run on its own.

// Searching from the centre of Pucón, as latitude and longitude.
const PUCON = [-39.2823, -71.9542];

function placeWithStatusAt(string $status, string $name, float $latitude, float $longitude, string $type = 'motorhome_park'): Place
{
    $place = Place::create([
        'name' => $name,
        'description' => 'Flat gravel pitches next to the river.',
        'type' => $type,
        'latitude' => $latitude,
        'longitude' => $longitude,
    ]);

    // status is not mass assignable, so tests set it the way moderation will.
    $place->forceFill(['status' => $status])->save();

    return $place;
}

function approvedPlaceAt(string $name, float $latitude, float $longitude, string $type = 'motorhome_park'): Place
{
    return placeWithStatusAt('approved', $name, $latitude, $longitude, $type);
}

// Real places of the south, at these straight-line distances from the centre of Pucón:
// Villarrica 23.6 km, Licán Ray 28.0 km, Coñaripe 33.7 km, Temuco 81.9 km, Puerto Montt 257 km.
function southernPlaces(): void
{
    approvedPlaceAt('Temuco', -38.7359, -72.5904);
    approvedPlaceAt('Villarrica', -39.2857, -72.2279);
    approvedPlaceAt('Puerto Montt', -41.4689, -72.9411);
    approvedPlaceAt('Licán Ray', -39.4894, -72.1403);
    approvedPlaceAt('Coñaripe', -39.5833, -72.0);
}

/**
 * @param  array<int, string>  $slugs
 */
function offering(Place $place, array $slugs): Place
{
    foreach ($slugs as $slug) {
        $service = Service::firstOrCreate(['slug' => $slug]);
        $place->services()->attach($service);
    }

    return $place;
}

// ---- The stylesheet and the palette of the application, read by the tests of the theme and the layout ----

function stylesheet(): string
{
    // Quotes in selectors are written one way, so the tests do not depend on how they were typed.
    return str_replace('"', "'", file_get_contents(resource_path('css/app.css')));
}

/**
 * What is between the braces that follow the first appearance of $opening, with nested braces kept.
 */
function cssBlock(string $css, string $opening): string
{
    $start = strpos($css, $opening);

    if ($start === false) {
        return '';
    }

    $open = strpos($css, '{', $start);
    $depth = 0;

    for ($i = $open; $i < strlen($css); $i++) {
        $depth += match ($css[$i]) {
            '{' => 1,
            '}' => -1,
            default => 0,
        };

        if ($depth === 0) {
            return substr($css, $open + 1, $i - $open - 1);
        }
    }

    return '';
}

/**
 * @return array<string, string> variable name (without the dashes) => value
 */
function cssVariables(string $block): array
{
    preg_match_all('/--([a-z_-]+):\s*(#[0-9a-fA-F]{6})\s*;/', $block, $found);

    return array_combine($found[1], array_map('strtolower', $found[2]));
}

function lightPalette(): array
{
    return cssVariables(cssBlock(stylesheet(), "\n:root {"));
}

function darkPalette(): array
{
    return cssVariables(cssBlock(stylesheet(), ":root[data-theme='dark'] {"));
}

function systemDarkPalette(): array
{
    $media = cssBlock(stylesheet(), '@media (prefers-color-scheme: dark)');

    return cssVariables(cssBlock($media, ":root:not([data-theme='light']) {"));
}

function luminance(string $hex): float
{
    [$r, $g, $b] = array_map(
        fn ($channel) => ($c = hexdec($channel) / 255) <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4,
        str_split(ltrim($hex, '#'), 2),
    );

    return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
}

function contrast(string $a, string $b): float
{
    [$lighter, $darker] = [max(luminance($a), luminance($b)), min(luminance($a), luminance($b))];

    return ($lighter + 0.05) / ($darker + 0.05);
}

// Shared by the tests of the deploy, which read the files of the repository as text.
function deployFile(string $path): string
{
    $file = base_path($path);

    return is_file($file) ? file_get_contents($file) : '';
}

/** The lines of a file without comments or blanks, so the tests read instructions and not explanations. */
function deployLines(string $path): array
{
    return array_values(array_filter(array_map('trim', explode("\n", deployFile($path))), fn ($line) => $line !== '' && ! str_starts_with($line, '#')));
}
