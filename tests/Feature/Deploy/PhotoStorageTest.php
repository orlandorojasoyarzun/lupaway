<?php

use App\Enums\PlaceStatus;
use App\Models\Place;
use App\Models\Service;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use League\Flysystem\UnableToWriteFile;

/**
 * Where the photos live in production. The disk of the container of Railway is lost with each deploy, so the photos go to a
 * bucket, which speaks S3. What is kept there is as private as it was on the disk: the only door to a photo is the route
 * that asks who is looking.
 */
function bucketSetting(string $name, string $value): mixed
{
    $before = ['getenv' => getenv($name), 'env' => $_ENV[$name] ?? null, 'server' => $_SERVER[$name] ?? null];

    putenv("$name=$value");
    $_ENV[$name] = $_SERVER[$name] = $value;

    try {
        return (require config_path('places.php'))['photos']['disk'];
    } finally {
        $before['getenv'] === false ? putenv($name) : putenv("$name={$before['getenv']}");

        foreach (['env' => '_ENV', 'server' => '_SERVER'] as $key => $global) {
            if ($before[$key] === null) {
                unset($GLOBALS[$global][$name]);
            } else {
                $GLOBALS[$global][$name] = $before[$key];
            }
        }
    }
}

describe('the disk of the photos', function () {
    it('is the private one of the application until it is told another, so the editor and the tests keep their files', function () {
        expect(config('places.photos.disk'))->toBe('local');
    });

    it('is chosen with PLACES_PHOTOS_DISK, and an empty value is the private one', function () {
        expect(bucketSetting('PLACES_PHOTOS_DISK', 's3'))->toBe('s3')
            ->and(bucketSetting('PLACES_PHOTOS_DISK', ''))->toBe('local');
    });

    it('can be the bucket: the driver of S3 is installed and the disk reads the bucket from the environment', function () {
        $disk = config('filesystems.disks.s3');

        expect(class_exists(AwsS3V3Adapter::class))->toBeTrue()
            ->and($disk['driver'])->toBe('s3')
            ->and(array_keys($disk))->toContain('key', 'secret', 'region', 'bucket', 'endpoint', 'use_path_style_endpoint');
    });

    it('makes a failure of the bucket an error that is seen and not a silence, so a photo is never believed kept when it was not', function () {
        expect(config('filesystems.disks.s3.throw'))->toBeTrue();
    });

    it('has its variables in the example of the environment, with a note of what they are for', function () {
        $example = file_get_contents(base_path('.env.example'));

        foreach (['PLACES_PHOTOS_DISK=', 'AWS_ACCESS_KEY_ID=', 'AWS_SECRET_ACCESS_KEY=', 'AWS_DEFAULT_REGION=', 'AWS_BUCKET=', 'AWS_ENDPOINT=', 'AWS_USE_PATH_STYLE_ENDPOINT='] as $variable) {
            expect($example)->toContain($variable);
        }
    });
});

/**
 * A disk of the bucket for a test, and the private one beside it, both kept in memory.
 */
function bucketDisks(): FilesystemAdapter
{
    Storage::fake('local');
    config(['places.photos.disk' => 'bucket']);

    return Storage::fake('bucket');
}

function bucketPropose(array $extra = []): TestResponse
{
    foreach (['wifi'] as $slug) {
        Service::firstOrCreate(['slug' => $slug]);
    }

    return test()->actingAs(User::factory()->create())->from(route('places.create'))->post(route('places.store'), [
        'name' => 'Los Coihues', 'description' => 'Flat gravel pitches next to the river.', 'type' => 'campsite',
        'latitude' => '-39.2819', 'longitude' => '-71.9755', 'services' => ['wifi'],
        'photo' => UploadedFile::fake()->image('photo.jpg', 800, 600),
    ] + $extra);
}

describe('the photos when they are in the bucket', function () {
    it('are written there and not in the private disk', function () {
        $bucket = bucketDisks();

        bucketPropose()->assertSessionHasNoErrors();

        $path = Place::firstWhere('name', 'Los Coihues')->photo_path;

        expect($bucket->exists($path))->toBeTrue()->and(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('are served from there, to whoever may see them, through the same door as always', function () {
        $bucket = bucketDisks();
        $bucket->put('place-photos/served.webp', 'webp bytes');
        $place = Place::factory()->create(['name' => 'Los Coihues', 'photo_path' => 'place-photos/served.webp']);
        $place->forceFill(['status' => PlaceStatus::Approved])->save();

        test()->get(route('places.photo', $place))->assertOk()->assertHeader('Content-Type', 'image/webp');
    });

    it('are not reachable by their address in the bucket: nothing is made public', function () {
        $bucket = bucketDisks();

        bucketPropose();

        expect($bucket->getVisibility(Place::firstWhere('name', 'Los Coihues')->photo_path))->toBe('private');
    });

    it('are deleted from there when the place is edited and the photo is replaced', function () {
        $bucket = bucketDisks();
        bucketPropose();
        $place = Place::firstWhere('name', 'Los Coihues');
        $old = $place->photo_path;

        test()->actingAs($place->owner)->from(route('places.edit', $place))->put(route('places.update', $place), [
            'name' => 'Los Coihues', 'description' => 'Flat gravel pitches next to the river.', 'type' => 'campsite',
            'latitude' => '-39.2819', 'longitude' => '-71.9755', 'services' => ['wifi'],
            'photo' => UploadedFile::fake()->image('another.jpg', 800, 600),
        ])->assertSessionHasNoErrors();

        expect($bucket->exists($old))->toBeFalse()->and($bucket->allFiles())->toHaveCount(1);
    });
});

/**
 * The bucket that does not answer: it refuses to write, either saying that it could not or raising the error, which is
 * what the disk of S3 does when it is told to throw.
 */
function bucketThatFails(string $how): void
{
    $real = bucketDisks();
    $mock = Mockery::mock($real)->makePartial();

    $how === 'says no'
        ? $mock->shouldReceive('put')->andReturn(false)
        : $mock->shouldReceive('put')->andThrow(UnableToWriteFile::atLocation('place-photos/x.webp', 'the bucket does not answer'));

    Storage::set('bucket', $mock);
}

describe('when the bucket does not answer', function () {
    it('tells the person on the field of the photo and keeps nothing, so no place points to a photo that is not there', function (string $how) {
        bucketThatFails($how);

        bucketPropose()->assertSessionHasErrors('photo');

        expect(Place::count())->toBe(0);
    })->with(['it says no' => 'says no', 'it raises the error' => 'raises']);

    it('says so in the language of the person', function (string $browser, string $text) {
        bucketThatFails('says no');
        Service::firstOrCreate(['slug' => 'wifi']);

        test()->withHeaders(['Accept-Language' => $browser])->actingAs(User::factory()->create())->from(route('places.create'))
            ->post(route('places.store'), [
                'name' => 'Los Coihues', 'description' => 'Flat gravel pitches next to the river.', 'type' => 'campsite',
                'latitude' => '-39.2819', 'longitude' => '-71.9755', 'services' => ['wifi'],
                'photo' => UploadedFile::fake()->image('photo.jpg', 800, 600),
            ])->assertSessionHasErrors(['photo' => $text]);
    })->with([
        'es' => ['es', 'No pudimos guardar la foto. Inténtalo de nuevo en un momento.'],
        'en' => ['en', 'We could not save the photo. Try again in a moment.'],
    ]);

    it('keeps the photo that the place had when the new one cannot be saved', function () {
        $real = bucketDisks();
        bucketPropose();
        $place = Place::firstWhere('name', 'Los Coihues');
        $old = $place->photo_path;

        $mock = Mockery::mock($real)->makePartial();
        $mock->shouldReceive('put')->andReturn(false);
        Storage::set('bucket', $mock);

        test()->actingAs($place->owner)->from(route('places.edit', $place))->put(route('places.update', $place), [
            'name' => 'Los Coihues del Sur', 'description' => 'Flat gravel pitches next to the river.', 'type' => 'campsite',
            'latitude' => '-39.2819', 'longitude' => '-71.9755', 'services' => ['wifi'],
            'photo' => UploadedFile::fake()->image('another.jpg', 800, 600),
        ])->assertSessionHasErrors('photo');

        expect($place->fresh()->photo_path)->toBe($old)->and($place->fresh()->name)->toBe('Los Coihues')->and($real->exists($old))->toBeTrue();
    });
});
