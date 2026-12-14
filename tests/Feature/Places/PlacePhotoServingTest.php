<?php

use App\Enums\PlaceStatus;
use App\Models\Place;
use App\Models\User;
use App\Policies\PlacePolicy;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * Seeing the photo of a place. It is kept on a private disk and served by a route that asks who is looking: the photo of
 * an approved place is for everyone, the photo of any other is for the owner and the moderators, and for nobody else.
 */
beforeEach(function () {
    Storage::fake('local');
});

function servedBytes(): string
{
    $image = imagecreatetruecolor(8, 6);
    ob_start();
    imagewebp($image);

    return ob_get_clean();
}

function servedPlace(PlaceStatus $status = PlaceStatus::Approved, ?User $owner = null, bool $withPhoto = true): Place
{
    $place = Place::factory()->ownedBy($owner ?? User::factory()->create())->create(['name' => 'Los Coihues']);
    $place->forceFill(['status' => $status])->save();

    if ($withPhoto) {
        $path = config('places.photos.directory').'/served.webp';
        Storage::disk(config('places.photos.disk'))->put($path, servedBytes());
        $place->forceFill(['photo_path' => $path])->save();
    }

    return $place->fresh();
}

function servedPhoto(Place $place, ?User $as = null, string $query = ''): TestResponse
{
    $client = $as ? test()->actingAs($as) : test();

    return $client->get(route('places.photo', $place, absolute: false).$query);
}

describe('where it is', function () {
    it('is a GET to /places/{slug}/photo, and nothing else', function () {
        $place = servedPlace();

        expect(route('places.photo', $place, absolute: false))->toBe('/places/los-coihues/photo');

        test()->post('/places/los-coihues/photo')->assertStatus(405);
    });

    it('is not found when the place does not exist', function () {
        test()->get('/places/nowhere/photo')->assertNotFound();
    });
});

describe('the photo of an approved place', function () {
    it('is for everyone, with no account', function () {
        $place = servedPlace();

        servedPhoto($place)->assertOk();
    });

    it('is the picture that was kept, as an image that the browser shows and does not download', function () {
        $response = servedPhoto(servedPlace());

        expect($response->headers->get('Content-Type'))->toBe('image/webp')
            ->and($response->headers->get('Content-Disposition'))->not->toContain('attachment')
            ->and($response->streamedContent() ?: $response->getContent())->toBe(servedBytes());
    });

    it('is declared as what it is, so the browser does not decide otherwise', function () {
        expect(servedPhoto(servedPlace())->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    });

    it('may be kept by the browser for a while, because everybody may see it and the address changes with the photo', function () {
        $cache = servedPhoto(servedPlace())->headers->get('Cache-Control');

        expect($cache)->toContain('public')->toMatch('/max-age=\d+/');
    });

    it('is also for someone who is logged in, whoever they are', function () {
        servedPhoto(servedPlace(), User::factory()->create())->assertOk();
    });

    it('is served whatever the mark of the version at the end of the address says', function () {
        servedPhoto(servedPlace(), query: '?v=anything')->assertOk();
    });
});

describe('the photo of a place that is not approved', function () {
    it('is for the owner, so they see what they sent, even when the email is not verified', function (PlaceStatus $status) {
        $owner = User::factory()->unverified()->create();

        servedPhoto(servedPlace($status, $owner), $owner)->assertOk();
    })->with([PlaceStatus::Pending, PlaceStatus::Rejected]);

    it('is for a moderator and for an administrator, so they see it before they decide', function (string $role, PlaceStatus $status) {
        servedPhoto(servedPlace($status), User::factory()->create(['role' => $role]))->assertOk();
    })->with([
        ['moderator', PlaceStatus::Pending], ['moderator', PlaceStatus::Rejected],
        ['admin', PlaceStatus::Pending], ['admin', PlaceStatus::Rejected],
    ]);

    it('is not kept by anyone but the browser of who is looking', function (PlaceStatus $status) {
        $owner = User::factory()->create();
        $cache = servedPhoto(servedPlace($status, $owner), $owner)->headers->get('Cache-Control');

        expect($cache)->toContain('private')->not->toContain('public');
    })->with([PlaceStatus::Pending, PlaceStatus::Rejected]);

    it('does not exist for anyone else: not found, and not "forbidden", so nothing is given away', function (PlaceStatus $status) {
        $place = servedPlace($status);

        servedPhoto($place, User::factory()->create())->assertNotFound();
        servedPhoto($place)->assertNotFound();
    })->with([PlaceStatus::Pending, PlaceStatus::Rejected]);

    it('is not shown to someone who is not logged in by sending them to log in, which would say that it exists', function () {
        servedPhoto(servedPlace(PlaceStatus::Pending))->assertNotFound();
    });

    it('stops being public at once when an approved place goes back to the queue', function () {
        $place = servedPlace();

        servedPhoto($place)->assertOk();

        $place->forceFill(['status' => PlaceStatus::Pending])->save();

        servedPhoto($place)->assertNotFound();
    });

    it('is not shown to someone who knows the address and the mark of the version but has no right to see it', function () {
        $place = servedPlace(PlaceStatus::Pending);

        servedPhoto($place, User::factory()->create(), '?v='.substr(sha1($place->photo_path), 0, 10))->assertNotFound();
    });
});

describe('a place with no photo to show', function () {
    it('is not found, whoever asks, and whatever its status', function (PlaceStatus $status) {
        $place = servedPlace($status, withPhoto: false);

        servedPhoto($place, $place->owner)->assertNotFound();
        servedPhoto($place)->assertNotFound();
    })->with([PlaceStatus::Approved, PlaceStatus::Pending]);

    it('is not found when the place says it has one but the file is not there', function () {
        $place = servedPlace();
        Storage::disk(config('places.photos.disk'))->delete($place->photo_path);

        servedPhoto($place)->assertNotFound();
    });
});

describe('the address of the photo', function () {
    it('is none when the place has no photo', function () {
        expect(servedPlace(withPhoto: false)->photoUrl())->toBeNull();
    });

    it('is the route of the photo with a mark of the version, so a new photo is not shown from a copy of the old one', function () {
        $place = servedPlace();

        expect($place->photoUrl())->toBe(route('places.photo', $place).'?v='.substr(sha1($place->photo_path), 0, 10));
    });

    it('stays the same while the photo is the same, and changes when the photo changes', function () {
        $place = servedPlace();
        $before = $place->photoUrl();

        expect($place->fresh()->photoUrl())->toBe($before);

        $place->forceFill(['photo_path' => config('places.photos.directory').'/another.webp'])->save();

        expect($place->photoUrl())->not->toBe($before);
    });

    it('does not say where the file is kept', function () {
        $place = servedPlace();

        expect($place->photoUrl())->not->toContain($place->photo_path)->not->toContain('place-photos');
    });
});

describe('the rule to see a photo, on its own', function () {
    it('lets everyone see the one of an approved place, and the others only the owner and the moderators', function () {
        $policy = new PlacePolicy;
        $owner = User::factory()->make(['id' => 10]);
        $stranger = User::factory()->make(['id' => 11, 'role' => 'user']);
        $moderator = User::factory()->make(['id' => 12, 'role' => 'moderator']);
        $admin = User::factory()->make(['id' => 13, 'role' => 'admin']);

        $approved = Place::factory()->make(['user_id' => 10]);
        $approved->forceFill(['status' => PlaceStatus::Approved]);
        $pending = Place::factory()->make(['user_id' => 10]);
        $pending->forceFill(['status' => PlaceStatus::Pending]);

        expect($policy->viewPhoto(null, $approved))->toBeTrue()
            ->and($policy->viewPhoto($stranger, $approved))->toBeTrue()
            ->and($policy->viewPhoto(null, $pending))->toBeFalse()
            ->and($policy->viewPhoto($stranger, $pending))->toBeFalse()
            ->and($policy->viewPhoto($owner, $pending))->toBeTrue()
            ->and($policy->viewPhoto($moderator, $pending))->toBeTrue()
            ->and($policy->viewPhoto($admin, $pending))->toBeTrue();
    });

    it('is not for the owner of a place that has no owner any more', function () {
        $orphan = Place::factory()->withoutOwner()->make();
        $orphan->forceFill(['status' => PlaceStatus::Pending]);

        expect((new PlacePolicy)->viewPhoto(User::factory()->make(['id' => 5, 'role' => 'user']), $orphan))->toBeFalse();
    });
});
