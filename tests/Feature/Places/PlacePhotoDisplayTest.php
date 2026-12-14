<?php

use App\Enums\PlaceStatus;
use App\Models\Place;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * Where the photo of a place is seen: by the moderator, before deciding, and by the owner, in the form of their place.
 */
beforeEach(function () {
    Storage::fake('local');
});

function shownPlace(PlaceStatus $status = PlaceStatus::Pending, bool $withPhoto = true, string $name = 'Los Coihues'): Place
{
    $place = Place::factory()->ownedBy(User::factory()->create())->create(['name' => $name]);
    $place->forceFill(['status' => $status])->save();

    if ($withPhoto) {
        $image = imagecreatetruecolor(8, 6);
        ob_start();
        imagewebp($image);
        $path = config('places.photos.directory').'/shown.webp';
        Storage::disk(config('places.photos.disk'))->put($path, ob_get_clean());
        $place->forceFill(['photo_path' => $path])->save();
    }

    return $place->fresh();
}

function shownReviewMain(Place $place, ?User $as = null, string $browser = 'es'): string
{
    $html = test()->actingAs($as ?? User::factory()->create(['role' => 'moderator']))->withHeaders(['Accept-Language' => $browser])
        ->get(route('moderation.show', $place))->getContent();
    preg_match('#<main.*?</main>#s', $html, $main);

    return $main[0] ?? '';
}

function photoImage(string $html): ?string
{
    preg_match('#<img\b[^>]*\bsrc="[^"]*/photo[^"]*"[^>]*>#', $html, $image);

    return $image[0] ?? null;
}

describe('the page where a moderator decides', function () {
    it('shows the photo of the place, whatever its status, so it is seen before it is decided', function (PlaceStatus $status) {
        $place = shownPlace($status);

        $image = photoImage(shownReviewMain($place));

        expect($image)->not->toBeNull()->and(html_entity_decode($image))->toContain($place->photoUrl());
    })->with([PlaceStatus::Pending, PlaceStatus::Approved, PlaceStatus::Rejected]);

    it('says what the photo is, for those who do not see it, with the name of the place, in their language', function (string $browser, string $alt) {
        $image = photoImage(shownReviewMain(shownPlace(), browser: $browser));

        expect($image)->toContain('alt="'.$alt.'"');
    })->with([['es', 'Foto de Los Coihues'], ['en', 'Photo of Los Coihues']]);

    it('does not run what is in the name of the place', function () {
        $image = photoImage(shownReviewMain(shownPlace(name: 'A "quoted" <b>name</b>')));

        expect($image)->not->toContain('<b>')->and($image)->not->toContain('alt="Foto de A "quoted"');
    });

    it('loads the photo with the page, but only when it is near, so the queue is not slow', function () {
        expect(photoImage(shownReviewMain(shownPlace())))->toContain('loading="lazy"');
    });

    it('says that there is no photo when there is none', function (string $browser, string $text) {
        $main = shownReviewMain(shownPlace(withPhoto: false), browser: $browser);

        expect(photoImage($main))->toBeNull()->and($main)->toContain($text);
    })->with([['es', 'Sin foto'], ['en', 'No photo']]);

    it('can be loaded by the moderator, from the address that the page gives', function () {
        $place = shownPlace();
        $moderator = User::factory()->create(['role' => 'moderator']);

        preg_match('#src="([^"]*)"#', photoImage(shownReviewMain($place, $moderator)), $src);

        test()->actingAs($moderator)->get(html_entity_decode($src[1]))->assertOk();
    });
});

describe('the form to edit a place', function () {
    function editMain(Place $place, string $browser = 'es'): string
    {
        preg_match('#<main.*?</main>#s', test()->actingAs($place->owner)->withHeaders(['Accept-Language' => $browser])->get(route('places.edit', $place))->getContent(), $main);

        return $main[0] ?? '';
    }

    it('shows the photo that the place has now, so the person knows what they are changing or taking away', function () {
        $place = shownPlace();

        $image = photoImage(editMain($place));

        expect($image)->not->toBeNull()->and(html_entity_decode($image))->toContain($place->photoUrl());
    });

    it('says what it is, in the language of the person', function (string $browser, string $alt) {
        expect(photoImage(editMain(shownPlace(), $browser)))->toContain('alt="'.$alt.'"');
    })->with([['es', 'Foto de Los Coihues'], ['en', 'Photo of Los Coihues']]);

    it('shows nothing of the kind when the place has no photo, and nor does the form to propose one', function () {
        expect(photoImage(editMain(shownPlace(withPhoto: false))))->toBeNull();

        preg_match('#<main.*?</main>#s', test()->actingAs(User::factory()->create())->get(route('places.create'))->getContent(), $main);

        expect(photoImage($main[0]))->toBeNull();
    });

    it('can be loaded by the owner, whatever the status of the place', function (PlaceStatus $status) {
        $place = shownPlace($status);

        preg_match('#src="([^"]*)"#', photoImage(editMain($place)), $src);

        test()->actingAs($place->owner)->get(html_entity_decode($src[1]))->assertOk();
    })->with([PlaceStatus::Pending, PlaceStatus::Rejected]);
});
