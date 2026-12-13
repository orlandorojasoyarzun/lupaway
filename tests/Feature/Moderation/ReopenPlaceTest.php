<?php

use App\Enums\PlaceStatus;
use App\Models\Place;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * Sending a place that was already decided back to the queue.
 */
function reopener(string $role = 'moderator'): User
{
    return User::factory()->create(['role' => $role, 'name' => 'Marta Moderadora']);
}

function decidedPlace(PlaceStatus $status, ?User $owner = null, array $attributes = []): Place
{
    $place = Place::factory()->ownedBy($owner ?? User::factory()->create(['name' => 'Ana Dueña']))->create(array_merge(['name' => 'Los Coihues'], $attributes));
    $place->forceFill([
        'status' => $status,
        'rejection_reason' => $status === PlaceStatus::Rejected ? 'closed' : null,
        'rejection_comment' => $status === PlaceStatus::Rejected ? 'It is shut.' : null,
        'reviewed_by' => reopener()->id,
        'reviewed_at' => '2026-12-01 09:00:00',
    ])->save();

    return $place->fresh();
}

function reopen(Place $place, ?User $by = null, string $browser = 'es'): TestResponse
{
    return test()->actingAs($by ?? reopener())->withHeaders(['Accept-Language' => $browser])
        ->from(route('moderation.show', $place))->post(route('moderation.reopen', $place));
}

function reopenMain(Place $place, ?User $by = null): string
{
    $html = test()->actingAs($by ?? reopener())->withHeaders(['Accept-Language' => 'es'])->get(route('moderation.show', $place))->getContent();
    preg_match('#<main.*?</main>#s', $html, $main);

    return $main[0] ?? '';
}

describe('where it is', function () {
    it('is a POST to /moderation/places/{slug}/reopen, never a GET', function () {
        $place = decidedPlace(PlaceStatus::Approved);

        expect(route('moderation.reopen', $place, absolute: false))->toBe('/moderation/places/los-coihues/reopen');

        test()->actingAs(reopener())->get('/moderation/places/los-coihues/reopen')->assertStatus(405);
    });
});

describe('who can send a place back', function () {
    it('is refused to someone who is not logged in, and nothing changes', function () {
        $place = decidedPlace(PlaceStatus::Approved);

        test()->post(route('moderation.reopen', $place))->assertRedirect(route('login'));

        expect($place->fresh()->status)->toBe(PlaceStatus::Approved);
    });

    it('is forbidden for a regular user, even the owner, and nothing changes', function () {
        $place = decidedPlace(PlaceStatus::Rejected);

        foreach ([User::factory()->create(), $place->owner] as $user) {
            test()->actingAs($user)->post(route('moderation.reopen', $place))->assertForbidden();
        }

        expect($place->fresh()->status)->toBe(PlaceStatus::Rejected);
    });

    it('is open to a moderator and to an administrator', function (string $role) {
        $place = decidedPlace(PlaceStatus::Approved);

        reopen($place, reopener($role))->assertSessionHasNoErrors();

        expect($place->fresh()->status)->toBe(PlaceStatus::Pending);
    })->with(['moderator', 'admin']);

    it('is refused to a moderator for a place they proposed, so another pair of eyes decides again', function () {
        $moderator = reopener();
        $place = decidedPlace(PlaceStatus::Rejected, $moderator);

        test()->actingAs($moderator)->post(route('moderation.reopen', $place))->assertForbidden();

        expect($place->fresh()->status)->toBe(PlaceStatus::Rejected);
    });

    it('is open to an administrator for a place they proposed', function () {
        $admin = reopener('admin');
        $place = decidedPlace(PlaceStatus::Rejected, $admin);

        reopen($place, $admin)->assertSessionHasNoErrors();

        expect($place->fresh()->status)->toBe(PlaceStatus::Pending);
    });

    it('is not found when the place does not exist', function () {
        test()->actingAs(reopener())->post('/moderation/places/nowhere/reopen')->assertNotFound();
    });
});

describe('sending it back', function () {
    it('puts an approved place back in the queue, so it is not public any more', function () {
        $place = decidedPlace(PlaceStatus::Approved);

        reopen($place);

        expect($place->fresh()->status)->toBe(PlaceStatus::Pending)
            ->and(Place::query()->approved()->count())->toBe(0);
    });

    it('puts a rejected place back and forgets the decision: reason, comment, who and when', function () {
        $place = decidedPlace(PlaceStatus::Rejected);

        reopen($place);

        $saved = $place->fresh();

        expect($saved->status)->toBe(PlaceStatus::Pending)
            ->and($saved->rejection_reason)->toBeNull()
            ->and($saved->rejection_comment)->toBeNull()
            ->and($saved->reviewed_by)->toBeNull()
            ->and($saved->reviewed_at)->toBeNull();
    });

    it('changes nothing else of the place', function () {
        $place = decidedPlace(PlaceStatus::Approved, null, ['description' => 'Flat gravel.', 'latitude' => -39.2819, 'longitude' => -71.9755]);

        reopen($place);

        $saved = $place->fresh();

        expect($saved->only(['name', 'slug', 'description', 'type', 'latitude', 'longitude', 'user_id']))
            ->toEqual($place->only(['name', 'slug', 'description', 'type', 'latitude', 'longitude', 'user_id']));
    });

    it('does not touch the other places', function () {
        $other = decidedPlace(PlaceStatus::Approved, null, ['name' => 'Otro']);
        $place = decidedPlace(PlaceStatus::Approved);

        reopen($place);

        expect($other->fresh()->status)->toBe(PlaceStatus::Approved);
    });

    it('goes back to the list with a message that names the place', function () {
        $place = decidedPlace(PlaceStatus::Approved, null, ['name' => 'Los Coihues']);

        reopen($place)->assertRedirect(route('moderation.places'))->assertSessionHas('moderation_reopened', 'Los Coihues');
    });

    it('shows the message once in the list, in the language of the browser', function (string $browser, string $text) {
        $place = decidedPlace(PlaceStatus::Approved, null, ['name' => 'Los Coihues']);
        $moderator = reopener();

        test()->actingAs($moderator)->withHeaders(['Accept-Language' => $browser])->post(route('moderation.reopen', $place));

        test()->actingAs($moderator)->withHeaders(['Accept-Language' => $browser])->get(route('moderation.places'))->assertSee($text, false);
    })->with([['es', '«Los Coihues» volvió a la cola.'], ['en', '“Los Coihues” is back in the queue.']]);

    it('puts the place in the queue, with the places that wait', function () {
        $place = decidedPlace(PlaceStatus::Approved);

        reopen($place);

        test()->actingAs(reopener())->get('/moderation')->assertSee('Los Coihues');
    });

    it('sends the owner a place that is under review again, with no reason left to show', function () {
        $place = decidedPlace(PlaceStatus::Rejected);

        reopen($place);

        test()->actingAs($place->owner)->get('/my-places')->assertSee('En revisión')->assertDontSee('It is shut.');
    });
});

describe('a place that already waits', function () {
    it('is not changed, and the person is told', function () {
        $place = decidedPlace(PlaceStatus::Approved);
        $place->forceFill(['status' => PlaceStatus::Pending, 'reviewed_by' => null, 'reviewed_at' => null])->save();

        reopen($place)
            ->assertRedirect(route('moderation.show', $place))
            ->assertSessionHasErrors(['decision' => 'Este lugar ya espera revisión.']);

        expect($place->fresh()->status)->toBe(PlaceStatus::Pending);
    });
});

describe('the button on the page of the place', function () {
    it('is on a decided place, for someone who can decide it', function (PlaceStatus $status) {
        $place = decidedPlace($status);

        expect(reopenMain($place))->toContain('action="'.route('moderation.reopen', $place).'"')->toContain('Devolver a la cola');
    })->with([PlaceStatus::Approved, PlaceStatus::Rejected]);

    it('is not on a place that waits', function () {
        $place = decidedPlace(PlaceStatus::Approved);
        $place->forceFill(['status' => PlaceStatus::Pending])->save();

        expect(reopenMain($place))->not->toContain('moderation/places/los-coihues/reopen');
    });

    it('is not shown to a moderator on a place they proposed', function () {
        $moderator = reopener();
        $place = decidedPlace(PlaceStatus::Approved, $moderator);

        expect(reopenMain($place, $moderator))->not->toContain('/reopen');
    });

    it('is shown to an administrator on a place they proposed', function () {
        $admin = reopener('admin');
        $place = decidedPlace(PlaceStatus::Approved, $admin);

        expect(reopenMain($place, $admin))->toContain('/reopen');
    });

    it('is a form with the token against forged requests', function () {
        $place = decidedPlace(PlaceStatus::Approved);

        preg_match('#<form\b[^>]*action="[^"]*/reopen".*?</form>#s', reopenMain($place), $form);

        expect($form[0] ?? '')->toContain('name="_token"')->toContain('method="POST"');
    });
});
