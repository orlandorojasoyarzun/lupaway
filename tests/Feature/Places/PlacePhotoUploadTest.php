<?php

use App\Enums\PlaceStatus;
use App\Enums\PlaceType;
use App\Models\Place;
use App\Models\Service;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * The photo of a place: one, optional, kept apart from the public, and rewritten on the way in, so what the phone
 * wrote into the file, such as where it was taken, never stays.
 */
beforeEach(function () {
    Storage::fake('local');
});

function photoDisk(): Filesystem
{
    return Storage::disk(config('places.photos.disk'));
}

/**
 * What is stored for a place, as the picture it is: [width, height, mime].
 *
 * @return array{0: int, 1: int, 2: string}
 */
function storedPhoto(string $path): array
{
    $size = getimagesizefromstring(photoDisk()->get($path));

    return [$size[0], $size[1], $size['mime']];
}

/**
 * A JPEG of the given size, with what a phone writes into it: a comment, a block of Exif with a text that stands for
 * the position, and the orientation of the camera.
 */
function photoWithSecrets(int $width = 800, int $height = 600, int $orientation = 1, string $name = 'photo.jpg'): UploadedFile
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, $width, $height / 2, imagecolorallocate($image, 200, 30, 30));
    ob_start();
    imagejpeg($image);
    $jpeg = ob_get_clean();

    $tiff = 'MM'.pack('n', 42).pack('N', 8).pack('n', 1).pack('nnN', 0x0112, 3, 1).pack('nn', $orientation, 0).pack('N', 0);
    $exif = "Exif\0\0".$tiff.'SECRET-GPS-POSITION-39.28-72.22';
    $comment = 'SECRET-COMMENT-OF-THE-PHONE';

    $segments = "\xFF\xE1".pack('n', strlen($exif) + 2).$exif."\xFF\xFE".pack('n', strlen($comment) + 2).$comment;

    return UploadedFile::fake()->createWithContent($name, substr($jpeg, 0, 2).$segments.substr($jpeg, 2));
}

/**
 * @return array<string, mixed>
 */
function photoProposalData(array $overrides = []): array
{
    return array_merge([
        'name' => 'Los Coihues',
        'description' => 'Flat gravel pitches next to the river.',
        'type' => 'campsite',
        'latitude' => '-39.2819',
        'longitude' => '-71.9755',
        'services' => ['wifi'],
    ], $overrides);
}

function photoServices(): void
{
    foreach (['wifi', 'drinking-water', 'showers'] as $slug) {
        Service::firstOrCreate(['slug' => $slug]);
    }
}

function photoPropose(array $data, ?User $user = null, string $browser = 'es'): TestResponse
{
    photoServices();

    return test()->actingAs($user ?? User::factory()->create())->withHeaders(['Accept-Language' => $browser])
        ->from(route('places.create'))->post(route('places.store'), $data);
}

function photoPlaceOf(?User $owner = null, PlaceStatus $status = PlaceStatus::Pending): Place
{
    photoServices();

    $place = Place::factory()->ownedBy($owner ?? User::factory()->create())->ofType(PlaceType::Campsite)->at(-39.2819, -71.9755)
        ->create(['name' => 'Los Coihues', 'description' => 'Flat gravel pitches next to the river.']);
    $place->forceFill(['status' => $status])->save();

    return $place->fresh();
}

function photoEdit(Place $place, array $data, ?User $user = null, string $browser = 'es'): TestResponse
{
    $data = array_merge([
        'name' => 'Los Coihues del Sur', 'description' => 'Flat gravel pitches, now with showers.', 'type' => 'wild_spot',
        'latitude' => '-39.3', 'longitude' => '-72.0', 'services' => ['showers'],
    ], $data);

    return test()->actingAs($user ?? $place->owner)->withHeaders(['Accept-Language' => $browser])
        ->from(route('places.edit', $place))->put(route('places.update', $place), $data);
}

function photoEditForm(Place $place, string $browser = 'es'): string
{
    preg_match('#<main.*?</main>#s', test()->actingAs($place->owner)->withHeaders(['Accept-Language' => $browser])->get(route('places.edit', $place))->getContent(), $main);

    return $main[0] ?? '';
}

/**
 * A file that is really on the disk, as the browser sends it: its kind is read from what is inside, not from its name,
 * which the fake files of the framework guess from the name.
 */
function realUpload(string $content, string $name): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'photo');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, null, null, true);
}

function proposalWith(mixed $photo, array $overrides = []): array
{
    return photoProposalData(['photo' => $photo] + $overrides);
}

function editWith(mixed $photo, array $overrides = []): array
{
    return ['photo' => $photo] + $overrides;
}

function placeWithPhoto(?User $owner = null): Place
{
    $place = photoPlaceOf($owner);
    $path = config('places.photos.directory').'/old-photo.webp';
    photoDisk()->put($path, 'old photo');
    $place->forceFill(['photo_path' => $path])->save();

    return $place->fresh();
}

function savedPlace(): Place
{
    return Place::query()->where('name', 'Los Coihues')->firstOrFail();
}

describe('proposing a place with a photo', function () {
    it('keeps the photo, in the private place for photos, and the place knows where', function () {
        photoPropose(proposalWith(photoWithSecrets()))->assertSessionHasNoErrors();

        $path = savedPlace()->photo_path;

        expect($path)->toStartWith(config('places.photos.directory').'/')
            ->and($path)->toEndWith('.webp')
            ->and(photoDisk()->exists($path))->toBeTrue()
            ->and(config('places.photos.disk'))->toBe('local');
    });

    it('is not needed: a proposal without a photo is saved as always, with nothing stored', function () {
        photoPropose(photoProposalData())->assertSessionHasNoErrors();

        expect(savedPlace()->photo_path)->toBeNull()->and(photoDisk()->allFiles())->toBe([]);
    });

    it('does not keep the name that the file had, nor lets the request say where it goes', function () {
        photoPropose(proposalWith(photoWithSecrets(name: 'casa-de-ana-secreta.jpg'), ['photo_path' => 'place-photos/chosen-by-me.webp']));

        $path = savedPlace()->photo_path;

        expect($path)->not->toContain('secreta')->and($path)->not->toContain('chosen-by-me')
            ->and(basename($path))->toMatch('/^[0-9a-z]{20,}\.webp$/i');
    });

    it('gives each photo a name of its own', function () {
        photoPropose(proposalWith(photoWithSecrets()));
        photoPropose(proposalWith(photoWithSecrets(), ['name' => 'El Bosque']));

        expect(Place::query()->pluck('photo_path')->unique())->toHaveCount(2);
    });

    it('never reads the path from the request, with or without a photo', function () {
        photoPropose(photoProposalData(['photo_path' => '../../.env']));

        expect(savedPlace()->photo_path)->toBeNull();
    });
});

describe('what is done to the photo on the way in', function () {
    it('is stored as WebP, whatever it was', function (string $name) {
        photoPropose(proposalWith(UploadedFile::fake()->image($name, 800, 600)));

        expect(storedPhoto(savedPlace()->photo_path)[2])->toBe('image/webp');
    })->with(['a.jpg', 'a.png', 'a.webp']);

    it('is stored even when it is a PNG with a palette of colours, as the pictures of a screen often are', function () {
        $image = imagecreate(800, 600);
        imagecolorallocate($image, 255, 255, 255);
        ob_start();
        imagepng($image);

        photoPropose(proposalWith(realUpload(ob_get_clean(), 'screen.png')))->assertSessionHasNoErrors();

        expect(storedPhoto(savedPlace()->photo_path))->toBe([800, 600, 'image/webp']);
    });

    it('is made smaller when it is big, with the same proportions, and the longest side is not over the limit', function () {
        photoPropose(proposalWith(UploadedFile::fake()->image('big.jpg', 3000, 2000)));

        [$width, $height] = storedPhoto(savedPlace()->photo_path);

        expect($width)->toBe(1600)->and($height)->toBe(1067);
    });

    it('is made smaller by its height when it is the longer side', function () {
        photoPropose(proposalWith(UploadedFile::fake()->image('tall.jpg', 2000, 3000)));

        [$width, $height] = storedPhoto(savedPlace()->photo_path);

        expect($height)->toBe(1600)->and($width)->toBe(1067);
    });

    it('is never made bigger', function () {
        photoPropose(proposalWith(UploadedFile::fake()->image('small.jpg', 800, 600)));

        expect(array_slice(storedPhoto(savedPlace()->photo_path), 0, 2))->toBe([800, 600]);
    });

    it('loses what the phone wrote in it: the comment, the Exif and so the position', function () {
        photoPropose(proposalWith(photoWithSecrets()));

        $bytes = photoDisk()->get(savedPlace()->photo_path);

        expect($bytes)->not->toContain('SECRET-GPS-POSITION')
            ->and($bytes)->not->toContain('SECRET-COMMENT')
            ->and($bytes)->not->toContain('Exif');
    });

    it('is turned the way the camera said before that is forgotten, so it is not kept on its side', function () {
        // A phone held upright saves a landscape picture and says "turn it a quarter": it is 800 by 600 and must end up 600 by 800.
        photoPropose(proposalWith(photoWithSecrets(800, 600, orientation: 6)));

        expect(array_slice(storedPhoto(savedPlace()->photo_path), 0, 2))->toBe([600, 800]);
    });

    it('is turned the right way: the top of the picture ends up on the side that the camera said', function (int $orientation, array $redQuarters) {
        // The top half of the test picture is red and the bottom half is black.
        photoPropose(proposalWith(photoWithSecrets(800, 600, orientation: $orientation)));

        $image = imagecreatefromstring(photoDisk()->get(savedPlace()->photo_path));
        [$width, $height] = [imagesx($image), imagesy($image)];

        $isRed = function (int $x, int $y) use ($image): bool {
            $colour = imagecolorsforindex($image, imagecolorat($image, $x, $y));

            return $colour['red'] > 120 && $colour['green'] < 100;
        };

        // One point in the middle of each quarter, away from the line where the red meets the black.
        $quarters = [
            'top left' => [intdiv($width, 4), intdiv($height, 4)],
            'top right' => [intdiv($width * 3, 4), intdiv($height, 4)],
            'bottom left' => [intdiv($width, 4), intdiv($height * 3, 4)],
            'bottom right' => [intdiv($width * 3, 4), intdiv($height * 3, 4)],
        ];

        $red = array_keys(array_filter($quarters, fn (array $point) => $isRed(...$point)));

        expect($red)->toBe($redQuarters);
    })->with([
        'as it is' => [1, ['top left', 'top right']],
        'a half turn' => [3, ['bottom left', 'bottom right']],
        'a quarter to the right, as a phone held upright' => [6, ['top right', 'bottom right']],
        'a quarter to the left' => [8, ['top left', 'bottom left']],
    ]);

    it('is not turned when the camera said nothing', function () {
        photoPropose(proposalWith(photoWithSecrets(800, 600, orientation: 1)));

        expect(array_slice(storedPhoto(savedPlace()->photo_path), 0, 2))->toBe([800, 600]);
    });
});

describe('a photo that is refused', function () {
    it('is not a picture, a picture of a kind that is not offered, too big, too small or too large, and nothing is saved', function (callable $make, string $why) {
        photoPropose(proposalWith($make()))->assertRedirect(route('places.create'))->assertSessionHasErrors('photo');

        expect(Place::count())->toBe(0)->and(photoDisk()->allFiles())->toBe([]);
    })->with([
        'text with the name of a picture' => [fn () => UploadedFile::fake()->createWithContent('a.jpg', '<?php echo 1;'), 'text'],
        'a script that says it is a picture' => [fn () => UploadedFile::fake()->createWithContent('a.png', '<?php system($_GET["c"]);'), 'script'],
        'a real script with the name of a picture' => [fn () => realUpload('<?php system($_GET["c"]);', 'a.png'), 'real script'],
        'a real text with the name of a picture' => [fn () => realUpload('just words', 'a.jpg'), 'real text'],
        'an SVG, which can carry a script' => [fn () => UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="500" height="400"><script>alert(1)</script></svg>'), 'svg'],
        'a GIF' => [fn () => UploadedFile::fake()->image('a.gif', 800, 600), 'gif'],
        'over the weight' => [fn () => UploadedFile::fake()->image('a.jpg', 800, 600)->size(5121), 'heavy'],
        'a little narrow' => [fn () => UploadedFile::fake()->image('a.jpg', 399, 300), 'narrow'],
        'a little short' => [fn () => UploadedFile::fake()->image('a.jpg', 400, 299), 'short'],
        'too wide' => [fn () => UploadedFile::fake()->image('a.jpg', 8001, 400), 'wide'],
        'too tall' => [fn () => UploadedFile::fake()->image('a.jpg', 400, 8001), 'tall'],
        'a list of files' => [fn () => [UploadedFile::fake()->image('a.jpg', 800, 600)], 'list'],
        'a word' => [fn () => 'not-a-file', 'word'],
    ]);

    it('says one thing about the photo and not several', function () {
        $response = photoPropose(proposalWith(realUpload('<?php echo 1;', 'a.jpg')));

        expect($response->baseResponse->getSession()->get('errors')['default']['messages']['photo'])->toHaveCount(1);
    });

    it('is accepted at the limits: the weight, the smallest and the biggest', function (callable $make) {
        photoPropose(proposalWith($make()))->assertSessionHasNoErrors();

        expect(savedPlace()->photo_path)->not->toBeNull();
    })->with([
        'at the weight' => [fn () => UploadedFile::fake()->image('a.jpg', 800, 600)->size(5120)],
        'the smallest' => [fn () => UploadedFile::fake()->image('a.jpg', 400, 300)],
        'the widest' => [fn () => UploadedFile::fake()->image('a.jpg', 8000, 400)],
    ]);

    it('looks like a picture but cannot be read as one, and that is said instead of failing', function () {
        // The signature and the header of a PNG, and nothing else: its size can be read, its image can not.
        $header = substr(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAZAAAAEsCAIAAABi1XKVAAAA'), 0, 33);

        photoPropose(proposalWith(UploadedFile::fake()->createWithContent('a.png', $header)))->assertSessionHasErrors('photo');

        expect(Place::count())->toBe(0)->and(photoDisk()->allFiles())->toBe([]);
    });

    it('leaves nothing stored when the proposal is refused for another reason', function () {
        photoPropose(proposalWith(photoWithSecrets(), ['name' => '']))->assertSessionHasErrors('name');

        expect(Place::count())->toBe(0)->and(photoDisk()->allFiles())->toBe([]);
    });

    it('leaves nothing stored when the person already has the five that can wait', function () {
        $user = User::factory()->create();
        Place::factory()->count(5)->ownedBy($user)->create();

        photoPropose(proposalWith(photoWithSecrets()), $user)->assertSessionHasErrors('limit');

        expect(photoDisk()->allFiles())->toBe([]);
    });

    it('is said in the language of the person, with the limits that count', function (string $browser, callable $make, string $message) {
        photoPropose(proposalWith($make()), browser: $browser)->assertSessionHasErrors(['photo' => $message]);
    })->with([
        'es not a picture' => ['es', fn () => realUpload('<?php echo 1;', 'a.jpg'), 'La foto debe ser una imagen JPG, PNG o WebP.'],
        'en not a picture' => ['en', fn () => realUpload('<?php echo 1;', 'a.jpg'), 'The photo must be a JPG, PNG or WebP image.'],
        'es heavy' => ['es', fn () => UploadedFile::fake()->image('a.jpg', 800, 600)->size(6000), 'La foto pesa demasiado: el máximo es 5 MB.'],
        'en heavy' => ['en', fn () => UploadedFile::fake()->image('a.jpg', 800, 600)->size(6000), 'The photo is too heavy: the most is 5 MB.'],
        'es small' => ['es', fn () => UploadedFile::fake()->image('a.jpg', 300, 200), 'La foto debe medir al menos 400 × 300 píxeles y no más de 8000 × 8000.'],
        'en small' => ['en', fn () => UploadedFile::fake()->image('a.jpg', 300, 200), 'The photo must be at least 400 × 300 pixels and no more than 8000 × 8000.'],
        'es unreadable' => ['es', fn () => UploadedFile::fake()->createWithContent('a.png', substr(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAZAAAAEsCAIAAABi1XKVAAAA'), 0, 33)), 'No pudimos leer la foto. Prueba con otra.'],
        'en unreadable' => ['en', fn () => UploadedFile::fake()->createWithContent('a.png', substr(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAZAAAAEsCAIAAABi1XKVAAAA'), 0, 33)), 'We could not read the photo. Try another one.'],
    ]);
});

describe('when the place can not be saved after the photo was written', function () {
    it('takes the new photo away again when proposing, so no file is left that nothing points to', function () {
        Place::creating(fn () => throw new RuntimeException('the database failed'));

        $user = User::factory()->create();
        photoServices();

        expect(fn () => test()->withoutExceptionHandling()->actingAs($user)->post(route('places.store'), proposalWith(photoWithSecrets())))
            ->toThrow(RuntimeException::class);

        expect(photoDisk()->allFiles())->toBe([]);
    });

    it('takes the new photo away again when editing, and keeps the old one', function () {
        $place = placeWithPhoto();
        Place::updating(fn () => throw new RuntimeException('the database failed'));

        expect(fn () => test()->withoutExceptionHandling()->actingAs($place->owner)->put(route('places.update', $place), editWith(photoWithSecrets()) + [
            'name' => 'Los Coihues del Sur', 'description' => 'Flat gravel pitches, now with showers.', 'type' => 'wild_spot',
            'latitude' => '-39.3', 'longitude' => '-72.0',
        ]))->toThrow(RuntimeException::class);

        expect(photoDisk()->allFiles())->toBe([$place->photo_path]);
    });
});

describe('editing a place that has a photo', function () {
    it('adds one to a place that had none, and the place goes back to the queue as with any change', function () {
        $place = photoPlaceOf(status: PlaceStatus::Approved);

        photoEdit($place, editWith(photoWithSecrets()))->assertSessionHasNoErrors();

        $saved = $place->fresh();

        expect($saved->photo_path)->not->toBeNull()->and(photoDisk()->exists($saved->photo_path))->toBeTrue()
            ->and($saved->status)->toBe(PlaceStatus::Pending);
    });

    it('replaces the photo, and the old file is deleted so nothing is left behind', function () {
        $place = placeWithPhoto();
        $old = $place->photo_path;

        photoEdit($place, editWith(photoWithSecrets()))->assertSessionHasNoErrors();

        $new = $place->fresh()->photo_path;

        expect($new)->not->toBe($old)->and(photoDisk()->exists($new))->toBeTrue()->and(photoDisk()->exists($old))->toBeFalse()
            ->and(photoDisk()->allFiles())->toHaveCount(1);
    });

    it('keeps the photo when the form sends none', function () {
        $place = placeWithPhoto();

        photoEdit($place, [])->assertSessionHasNoErrors();

        expect($place->fresh()->photo_path)->toBe($place->photo_path)->and(photoDisk()->exists($place->photo_path))->toBeTrue();
    });

    it('takes the photo away when the person asks, and the file with it', function () {
        $place = placeWithPhoto();

        photoEdit($place, ['remove_photo' => '1'])->assertSessionHasNoErrors();

        expect($place->fresh()->photo_path)->toBeNull()->and(photoDisk()->allFiles())->toBe([]);
    });

    it('takes the new one, not nothing, when the person asks to remove it and also sends another', function () {
        $place = placeWithPhoto();

        photoEdit($place, editWith(photoWithSecrets(), ['remove_photo' => '1']));

        $saved = $place->fresh();

        expect($saved->photo_path)->not->toBeNull()->and(photoDisk()->exists($saved->photo_path))->toBeTrue()
            ->and(photoDisk()->allFiles())->toHaveCount(1);
    });

    it('is fine to ask to remove a photo that is not there', function () {
        $place = photoPlaceOf();

        photoEdit($place, ['remove_photo' => '1'])->assertSessionHasNoErrors();

        expect($place->fresh()->photo_path)->toBeNull();
    });

    it('refuses anything that is not a yes or a no in the box to remove it, and changes nothing', function () {
        $place = placeWithPhoto();

        photoEdit($place, ['remove_photo' => 'whatever'])->assertSessionHasErrors('remove_photo');

        expect($place->fresh()->photo_path)->toBe($place->photo_path);
    });

    it('keeps the old photo, and its file, when the new one is refused', function () {
        $place = placeWithPhoto();

        photoEdit($place, editWith(UploadedFile::fake()->createWithContent('a.jpg', 'text')))->assertSessionHasErrors('photo');

        expect($place->fresh()->photo_path)->toBe($place->photo_path)->and(photoDisk()->exists($place->photo_path))->toBeTrue();
    });

    it('leaves nothing stored when the change is refused for another reason', function () {
        $place = placeWithPhoto();

        photoEdit($place, editWith(photoWithSecrets(), ['name' => '']))->assertSessionHasErrors('name');

        expect(photoDisk()->allFiles())->toBe([$place->photo_path]);
    });

    it('never reads the path from the request', function () {
        $place = placeWithPhoto();

        photoEdit($place, ['photo_path' => 'place-photos/chosen-by-me.webp']);

        expect($place->fresh()->photo_path)->toBe($place->photo_path);
    });

    it('does not let anyone else put a photo on a place that is not theirs, and nothing is stored', function () {
        $place = photoPlaceOf();

        photoEdit($place, editWith(photoWithSecrets()), User::factory()->create())->assertNotFound();

        expect($place->fresh()->photo_path)->toBeNull()->and(photoDisk()->allFiles())->toBe([]);
    });
});

describe('the forms', function () {
    function createFormHtml(string $browser = 'es'): string
    {
        preg_match('#<main.*?</main>#s', test()->actingAs(User::factory()->create())->withHeaders(['Accept-Language' => $browser])->get(route('places.create'))->getContent(), $main);

        return $main[0];
    }

    it('are sent as files, in the form to propose and in the form to edit', function () {
        expect(createFormHtml())->toMatch('#<form\b[^>]*enctype="multipart/form-data"#')
            ->and(photoEditForm(photoPlaceOf()))->toMatch('#<form\b[^>]*enctype="multipart/form-data"#');
    });

    it('ask for the photo with a field of files that offers only what is accepted and is not required', function (string $browser, string $label, string $hint) {
        $html = createFormHtml($browser);

        expect($html)->toMatch('#<input\b(?=[^>]*\btype="file")(?=[^>]*\bname="photo")(?=[^>]*\baccept="image/jpeg,image/png,image/webp")(?![^>]*\brequired\b)[^>]*>#')
            ->and($html)->toMatch('#<label\b[^>]*for="photo"[^>]*>\s*'.preg_quote($label, '#').'\s*</label>#')
            ->and($html)->toContain($hint);
    })->with([
        'es' => ['es', 'Foto', 'Opcional. JPG, PNG o WebP, hasta 5 MB. Quitamos los datos ocultos de la foto, como el lugar donde se tomó.'],
        'en' => ['en', 'Photo', 'Optional. JPG, PNG or WebP, up to 5 MB. We remove the hidden data of the photo, such as where it was taken.'],
    ]);

    it('have a button of their own for the photo, in the language of the page, because the one of the browser speaks the language of the browser', function (string $browser, string $button, string $none) {
        $html = createFormHtml($browser);

        // The real field stays, hidden from the eye but still reachable with the keyboard and by a screen reader; the
        // button is its label, which opens it with the mouse and the finger, with no script.
        expect($html)->toMatch('#<input\b(?=[^>]*\btype="file")(?=[^>]*\bname="photo")(?=[^>]*\bclass="[^"]*\bsr-only\b)[^>]*>#')
            ->and($html)->toMatch('#<label\b(?=[^>]*\bfor="photo")(?=[^>]*\baria-hidden="true")[^>]*>\s*'.preg_quote($button, '#').'\s*</label>#')
            ->and($html)->toMatch('#<span\b(?=[^>]*\bid="photo-name")(?=[^>]*\bhidden\b)(?=[^>]*\baria-live="polite")(?=[^>]*\bdata-none="'.preg_quote($none, '#').'")[^>]*>#');
    })->with([
        'es' => ['es', 'Elegir foto', 'Ninguna foto elegida'],
        'en' => ['en', 'Choose photo', 'No photo chosen'],
    ]);

    it('draw the button of the photo as the button to send: the same green, the same letters and the same hover', function () {
        $html = createFormHtml();

        preg_match('#<label\b(?=[^>]*\bfor="photo")(?=[^>]*\baria-hidden="true")[^>]*\bclass="([^"]*)"#', $html, $photo);
        preg_match('#<button\b[^>]*type="submit"[^>]*\bclass="([^"]*)"#', $html, $submit);

        $photoClasses = explode(' ', $photo[1]);

        foreach (['bg-accent', 'text-on-accent', 'hover:bg-accent/90', 'font-medium'] as $class) {
            expect($submit[1])->toContain($class);
            expect($photoClasses)->toContain($class);
        }

        expect($photoClasses)->not->toContain('text-accent')->not->toContain('border-accent');
    });

    it('mark the button of the photo with a red ring, and keep its green, when the photo was refused', function () {
        photoServices();

        $page = test()->actingAs(User::factory()->create())->followingRedirects()->from(route('places.create'))
            ->post(route('places.store'), proposalWith(realUpload('just words', 'a.jpg')))->getContent();

        preg_match('#<label\b(?=[^>]*\bfor="photo")(?=[^>]*\baria-hidden="true")[^>]*\bclass="([^"]*)"#', $page, $photo);

        expect(explode(' ', $photo[1]))->toContain('ring-danger')->toContain('bg-accent');
    });

    it('do not mark the button of the photo when nothing was refused', function () {
        preg_match('#<label\b(?=[^>]*\bfor="photo")(?=[^>]*\baria-hidden="true")[^>]*\bclass="([^"]*)"#', createFormHtml(), $photo);

        expect(explode(' ', $photo[1]))->not->toContain('ring-danger');
    });

    it('offer to remove the photo only in the form of a place that has one', function () {
        expect(photoEditForm(placeWithPhoto()))->toMatch('#<input\b(?=[^>]*\btype="checkbox")(?=[^>]*\bname="remove_photo")[^>]*>#')
            ->and(photoEditForm(photoPlaceOf()))->not->toContain('remove_photo')
            ->and(createFormHtml())->not->toContain('remove_photo');
    });

    it('say it in the language of the person', function (string $browser, string $text) {
        expect(photoEditForm(placeWithPhoto(), $browser))->toMatch('#<label\b[^>]*for="remove_photo"[^>]*>\s*'.preg_quote($text, '#').'\s*</label>#');
    })->with([['es', 'Quitar la foto'], ['en', 'Remove the photo']]);
});
