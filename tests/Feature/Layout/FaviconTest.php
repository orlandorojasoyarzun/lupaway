<?php

function headOf(string $path = '/', array $headers = []): string
{
    $html = test()->withHeaders($headers)->get($path)->getContent();

    preg_match('#<head>.*?</head>#s', $html, $head);

    return $head[0] ?? '';
}

describe('the icon files', function () {
    it('has an SVG icon drawn from the symbol of the logo', function () {
        $file = public_path('favicon.svg');

        expect(file_exists($file))->toBeTrue();

        $svg = file_get_contents($file);

        expect($svg)->toContain('<svg')
            ->and($svg)->toContain('viewBox=')
            ->and($svg)->toContain('<path');
    });

    it('asks nothing from other websites', function () {
        $svg = file_get_contents(public_path('favicon.svg'));

        // The namespace is only a name, not an address that is visited.
        $svg = str_replace('http://www.w3.org/2000/svg', '', $svg);

        expect($svg)->not->toMatch('#https?://#')
            ->and($svg)->not->toContain('<script')
            ->and($svg)->not->toContain('<image');
    });

    it('has a PNG for the devices that can not use SVG, square and of the size they ask for', function () {
        $file = public_path('apple-touch-icon.png');

        expect(file_exists($file))->toBeTrue();

        [$width, $height, $type] = getimagesize($file);

        expect([$width, $height, $type])->toBe([180, 180, IMAGETYPE_PNG]);
    });

    it('keeps the classic favicon.ico for the clients that look for it by themselves, and it is a real icon', function () {
        $file = public_path('favicon.ico');

        expect(file_exists($file))->toBeTrue();

        $header = unpack('vreserved/vtype/vcount', substr(file_get_contents($file), 0, 6));

        // Laravel brings an empty file, which exists but shows nothing.
        expect($header)->toBe(['reserved' => 0, 'type' => 1, 'count' => 3]);

        $sizes = [];
        for ($i = 0; $i < $header['count']; $i++) {
            $entry = unpack('Cwidth/Cheight', substr(file_get_contents($file), 6 + $i * 16, 2));
            $sizes[] = $entry['width'];
        }

        expect($sizes)->toContain(32);
    });
});

describe('the head of the page', function () {
    it('points to the SVG icon, the PNG and the ico, all served by this application', function () {
        $head = headOf();

        expect($head)->toContain('<link rel="icon" href="'.asset('favicon.svg').'" type="image/svg+xml">')
            ->and($head)->toContain('<link rel="icon" href="'.asset('favicon.ico').'" sizes="32x32">')
            ->and($head)->toContain('<link rel="apple-touch-icon" href="'.asset('apple-touch-icon.png').'">');
    });

    it('has the same icons in every language', function (string $browser) {
        $icons = fn (string $head) => preg_match_all('#<link rel="(?:icon|apple-touch-icon)"[^>]*>#', $head, $found) ? $found[0] : [];

        expect($icons(headOf('/', ['Accept-Language' => $browser])))->toBe($icons(headOf('/', ['Accept-Language' => 'es'])))
            ->and($icons(headOf('/', ['Accept-Language' => $browser])))->toHaveCount(3);
    })->with(['en', 'es']);
});
