<?php

use App\Enums\PlaceStatus;
use App\Models\Place;
use App\Models\User;
use App\Policies\PlacePolicy;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * The page of a place, which is where the map leads: what a traveller needs to decide, for everyone, with no account,
 * when the place is approved.
 */
beforeEach(function () {
    Storage::fake('local');
});

function pgPlace(PlaceStatus $status = PlaceStatus::Approved, array $attributes = [], bool $withPhoto = false, ?User $owner = null): Place
{
    $place = Place::factory()->ownedBy($owner ?? User::factory()->create(['name' => 'Ana Dueña', 'email' => 'ana@example.com']))
        // Created in the opposite order to the alphabet, so only sorting puts them right.
        ->offering('electricity', 'water')
        ->create(array_merge([
            'name' => 'Camping Agroturismo Lupawe',
            'description' => "Sitios planos junto al río.\nDuchas calientes.",
            'type' => 'campsite',
            'latitude' => -39.28191,
            'longitude' => -72.22791,
        ], $attributes));
    $place->forceFill(['status' => $status])->save();

    if ($withPhoto) {
        $image = imagecreatetruecolor(8, 6);
        ob_start();
        imagewebp($image);
        $path = config('places.photos.directory').'/page.webp';
        Storage::disk(config('places.photos.disk'))->put($path, ob_get_clean());
        $place->forceFill(['photo_path' => $path])->save();
    }

    return $place->fresh();
}

function pgPage(Place $place, ?User $as = null, string $browser = 'es'): TestResponse
{
    $client = $as ? test()->actingAs($as) : test();

    return $client->withHeaders(['Accept-Language' => $browser])->get(route('places.show', $place, absolute: false));
}

function pgMain(Place $place, ?User $as = null, string $browser = 'es'): string
{
    preg_match('#<main.*?</main>#s', pgPage($place, $as, $browser)->getContent(), $main);

    return $main[0] ?? '';
}

describe('where it is', function () {
    it('is a GET to /places/{slug}', function () {
        expect(route('places.show', pgPlace(), absolute: false))->toBe('/places/camping-agroturismo-lupawe');
    });

    it('is not found when the place does not exist', function () {
        test()->get('/places/nowhere')->assertNotFound();
    });

    it('does not take the address of the form to propose a place, which is on the same path', function () {
        test()->get('/places/create')->assertRedirect(route('login'));

        test()->actingAs(User::factory()->create())->get('/places/create')->assertOk()->assertSee(route('places.store'), false);
    });

    it('is never given to a place that would take the address of the form, as one called Create', function (string $name) {
        $place = Place::factory()->create(['name' => $name]);

        expect($place->slug)->not->toBe('create')->and($place->slug)->toStartWith('create');
    })->with(['Create', 'create', 'CREATE!', ' Create ']);
});

describe('who sees it', function () {
    it('is everyone, when the place is approved, with no account', function () {
        pgPage(pgPlace())->assertOk();
    });

    it('is also someone who is logged in, whoever they are', function () {
        pgPage(pgPlace(), User::factory()->create())->assertOk();
    });

    it('is only the owner and the moderators, when the place is not approved', function (PlaceStatus $status) {
        $owner = User::factory()->create();
        $place = pgPlace($status, owner: $owner);

        pgPage($place, $owner)->assertOk();
        pgPage($place, User::factory()->create(['role' => 'moderator']))->assertOk();
        pgPage($place, User::factory()->create(['role' => 'admin']))->assertOk();
    })->with([PlaceStatus::Pending, PlaceStatus::Rejected]);

    it('does not exist for anyone else, when the place is not approved: not found, so nothing is given away', function (PlaceStatus $status) {
        $place = pgPlace($status);

        pgPage($place)->assertNotFound();
        pgPage($place, User::factory()->create())->assertNotFound();
    })->with([PlaceStatus::Pending, PlaceStatus::Rejected]);

    it('stops being public at once when an approved place goes back to the queue', function () {
        $place = pgPlace();

        pgPage($place)->assertOk();

        $place->forceFill(['status' => PlaceStatus::Pending])->save();

        pgPage($place)->assertNotFound();
    });

    it('says to the owner and to the moderators, and to nobody else, that it is not public yet', function (string $browser, string $note) {
        $owner = User::factory()->create();
        $place = pgPlace(PlaceStatus::Pending, owner: $owner);

        expect(pgMain($place, $owner, $browser))->toContain($note)
            ->and(pgMain(pgPlace(), null, $browser))->not->toContain($note);
    })->with([
        ['es', 'Este lugar todavía no es público. Solo lo ven quien lo propuso y quienes moderan.'],
        ['en', 'This place is not public yet. Only who proposed it and the moderators see it.'],
    ]);
});

describe('what it says', function () {
    it('has the name, the type and the services, in the language of the person', function (string $browser, string $type, array $services) {
        $main = pgMain(pgPlace(), null, $browser);

        expect($main)->toMatch('#<h1\b[^>]*>\s*Camping Agroturismo Lupawe\s*</h1>#')->and($main)->toContain($type);

        foreach ($services as $service) {
            expect($main)->toContain($service);
        }
    })->with([
        ['es', 'Camping', ['Agua potable', 'Electricidad']],
        ['en', 'Campsite', ['Drinking water', 'Electricity']],
    ]);

    it('has the services in alphabetical order, as a list', function () {
        preg_match_all('#<li\b[^>]*>\s*(.*?)\s*</li>#s', pgMain(pgPlace()), $items);

        expect(array_map('trim', $items[1]))->toBe(['Agua potable', 'Electricidad']);
    });

    it('says that there are no services when there are none', function () {
        $place = Place::factory()->create(['name' => 'Sin Nada']);
        $place->forceFill(['status' => PlaceStatus::Approved])->save();

        expect(pgMain($place))->toContain('Sin servicios')->and(pgMain($place, browser: 'en'))->toContain('No services');
    });

    it('has the description, with its lines kept', function () {
        $main = pgMain(pgPlace());

        expect($main)->toContain("Sitios planos junto al río.\nDuchas calientes.")
            ->and($main)->toMatch('#<p\b[^>]*\bwhitespace-pre-line\b[^>]*>\s*Sitios planos#');
    });

    it('has where it is, and a link to see it on the map that opens apart and gives the page away to nobody', function () {
        $main = pgMain(pgPlace());

        expect($main)->toContain('-39.28191, -72.22791')
            ->and($main)->toContain('href="https://www.openstreetmap.org/?mlat=-39.28191&amp;mlon=-72.22791#map=16/-39.28191/-72.22791"')
            ->and($main)->toMatch('#<a\b(?=[^>]*openstreetmap\.org)(?=[^>]*target="_blank")(?=[^>]*rel="noopener noreferrer")[^>]*>#');
    });

    it('does not run what a stranger wrote in the name or in the description', function () {
        $place = pgPlace(attributes: ['name' => 'A <script>alert(1)</script> place', 'description' => '<img src=x onerror=alert(1)>']);

        $html = pgPage($place)->getContent();

        expect($html)->not->toContain('<script>alert(1)')->and($html)->not->toContain('<img src=x onerror')
            ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
    });

    it('does not say who proposed it, nor who decided, to anyone', function () {
        $place = pgPlace();
        $place->forceFill(['reviewed_by' => User::factory()->create(['name' => 'Marta Moderadora'])->id, 'reviewed_at' => now()])->save();

        $html = pgPage($place)->getContent();

        foreach (['Ana Dueña', 'ana@example.com', 'Marta Moderadora', 'user_id'] as $secret) {
            expect($html)->not->toContain($secret);
        }
    });

    it('has a way back to the map', function (string $browser, string $text) {
        expect(pgMain(pgPlace(), null, $browser))->toMatch('#<a\b[^>]*href="'.preg_quote(route('home'), '#').'"[^>]*>(?:(?!</a>).)*'.preg_quote($text, '#').'#s');
    })->with([['es', 'Volver al mapa'], ['en', 'Back to the map']]);
});

describe('the photo', function () {
    it('is shown when the place has one, large, with what it is for those who do not see it', function (string $browser, string $alt) {
        $place = pgPlace(withPhoto: true);

        preg_match('#<img\b[^>]*\bsrc="[^"]*/photo[^"]*"[^>]*>#', pgMain($place, null, $browser), $image);

        expect($image[0] ?? null)->not->toBeNull()
            ->and(html_entity_decode($image[0]))->toContain($place->photoUrl())
            ->and($image[0])->toContain('alt="'.$alt.'"');
    })->with([['es', 'Foto de Camping Agroturismo Lupawe'], ['en', 'Photo of Camping Agroturismo Lupawe']]);

    it('can be loaded by whoever sees the page of an approved place', function () {
        $place = pgPlace(withPhoto: true);

        test()->get($place->photoUrl())->assertOk();
    });

    it('is not shown, and nothing is said about it, when the place has none', function () {
        $main = pgMain(pgPlace());

        expect($main)->not->toMatch('#<img\b#')->and($main)->not->toContain('Sin foto');
    });
});

describe('what the search engines and the browser read', function () {
    it('has the name of the place in the title of the page', function () {
        expect(pgPage(pgPlace())->getContent())->toContain('<title>Camping Agroturismo Lupawe | '.config('app.name').'</title>');
    });

    it('has the start of the description as the description of the page, in one line and short enough to be shown whole', function () {
        $place = pgPlace(attributes: ['description' => str_repeat("Sitios planos junto al río.\n", 20)]);

        preg_match('#<meta name="description" content="([^"]*)">#', pgPage($place)->getContent(), $found);
        $description = html_entity_decode($found[1]);

        expect($description)->toStartWith('Sitios planos junto al río. Sitios planos')->and($description)->not->toContain("\n")
            ->and(mb_strlen($description))->toBeLessThanOrEqual(160);
    });
});

describe('the rule to see a place, on its own', function () {
    it('is the same as the one for its photo: everyone for an approved place, and for the others only the owner and the moderators', function () {
        $policy = new PlacePolicy;
        $owner = User::factory()->make(['id' => 10]);
        $stranger = User::factory()->make(['id' => 11, 'role' => 'user']);
        $moderator = User::factory()->make(['id' => 12, 'role' => 'moderator']);

        $approved = Place::factory()->make(['user_id' => 10]);
        $approved->forceFill(['status' => PlaceStatus::Approved]);
        $waiting = Place::factory()->make(['user_id' => 10]);
        $waiting->forceFill(['status' => PlaceStatus::Pending]);

        expect($policy->view(null, $approved))->toBeTrue()
            ->and($policy->view($stranger, $approved))->toBeTrue()
            ->and($policy->view(null, $waiting))->toBeFalse()
            ->and($policy->view($stranger, $waiting))->toBeFalse()
            ->and($policy->view($owner, $waiting))->toBeTrue()
            ->and($policy->view($moderator, $waiting))->toBeTrue();
    });
});
