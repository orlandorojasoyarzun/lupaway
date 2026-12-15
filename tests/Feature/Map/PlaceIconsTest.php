<?php

use App\Enums\PlaceType;

/**
 * The icon of each type of place, drawn inside the pin of the map. They are files of the project, put into the page
 * as markup, so they are checked like code: nothing that runs, nothing that loads from outside, and a size and a colour
 * that the page decides.
 */
function iconFile(PlaceType $type): string
{
    return resource_path("icons/places/{$type->value}.svg");
}

describe('the icons of the places', function () {
    it('are one for each type of place, and none for a type that does not exist', function () {
        $files = collect(glob(resource_path('icons/places/*.svg')))->map(fn ($path) => basename($path, '.svg'))->sort()->values()->all();
        $types = collect(PlaceType::cases())->map->value->sort()->values()->all();

        expect($files)->toBe($types);
    });

    it('are a clean svg that begins with its tag, so nothing before it reaches the page', function (PlaceType $type) {
        $source = file_get_contents(iconFile($type));

        expect(ltrim($source))->toStartWith('<svg')
            ->and(trim($source))->toEndWith('</svg>')
            ->and(simplexml_load_string($source))->not->toBeFalse();
    })->with(PlaceType::cases());

    it('have a viewBox and no size of their own, because the page decides how big they are', function (PlaceType $type) {
        preg_match('#^\s*<svg\b[^>]*>#', file_get_contents(iconFile($type)), $root);

        expect($root[0] ?? '')->toMatch('#\sviewBox="#')
            ->and($root[0] ?? '')->not->toMatch('#\s(width|height)=#');
    })->with(PlaceType::cases());

    it('run nothing and load nothing from outside', function (PlaceType $type) {
        expect(file_get_contents(iconFile($type)))
            ->not->toMatch('#<\s*(script|style|image|foreignObject|use|animate|set)\b#i')
            ->not->toMatch('#\son[a-z]+\s*=#i')
            ->not->toMatch('#(href|src)\s*=#i')
            ->not->toMatch('#url\(#i')
            ->not->toContain('<!--');
    })->with(PlaceType::cases());

    it('say nothing of their own, because the name of the type is what tells what they are', function (PlaceType $type) {
        expect(file_get_contents(iconFile($type)))->not->toMatch('#<\s*(title|desc)\b#i');
    })->with(PlaceType::cases());

    it('take the colour of the text around them and have no fixed one', function (PlaceType $type) {
        $source = file_get_contents(iconFile($type));

        expect($source)->toContain('currentColor')
            ->and($source)->not->toMatch('#(fill|stroke)="(?!none|currentColor)[^"]*"#i');
    })->with(PlaceType::cases());

    // The icons of line and the icons of body have to weigh the same on the pin, so the line is 2 on a grid of 24, whatever
    // grid the file was drawn on.
    it('draw their line as thick as the others, which is 2 on a grid of 24', function (PlaceType $type) {
        $source = file_get_contents(iconFile($type));
        preg_match('#viewBox="[\d.\s-]*?\s([\d.]+)\s([\d.]+)"#', $source, $box);
        preg_match_all('#stroke-width="([\d.]+)"#', $source, $widths);

        // An icon of body, with no line, has nothing to weigh: it is filled with the colour of the text.
        if ($widths[1] === []) {
            expect($source)->toContain('fill="currentColor"');

            return;
        }

        // An icon of body, with no line, has nothing to weigh: it is filled with the colour of the text.
        if ($widths[1] === []) {
            expect($source)->toContain('fill="currentColor"');

            return;
        }

        foreach ($widths[1] as $width) {
            expect((float) $width * 24 / (float) $box[1])->toBeGreaterThanOrEqual(1.95)->toBeLessThanOrEqual(2.05);
        }
    })->with(PlaceType::cases());

    it('are small', function (PlaceType $type) {
        expect(filesize(iconFile($type)))->toBeLessThan(2048);
    })->with(PlaceType::cases());
});
