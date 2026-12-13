<?php

use App\Enums\PlaceStatus;
use App\Enums\RejectionReason;
use App\Models\Place;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Testing\TestResponse;

/**
 * Approving or rejecting a place that waits, who can do it, and what the owner sees of a rejection.
 */
const REASON_CODES = ['duplicate', 'wrong_location', 'not_suitable', 'private_property', 'closed', 'insufficient_info', 'inappropriate_content', 'not_allowed', 'other'];

function reviewer(string $role = 'moderator', string $name = 'Marta Moderadora'): User
{
    return User::factory()->create(['role' => $role, 'name' => $name]);
}

function pendingOf(?User $owner = null, array $attributes = []): Place
{
    return Place::factory()->ownedBy($owner ?? User::factory()->create(['name' => 'Ana Dueña']))->create(array_merge(['name' => 'Los Coihues'], $attributes));
}

function decided(PlaceStatus $status, array $attributes = [], ?User $by = null, ?User $owner = null): Place
{
    $place = pendingOf($owner, $attributes);
    $place->forceFill(['status' => $status, 'reviewed_by' => ($by ?? reviewer())->id, 'reviewed_at' => '2026-12-01 09:00:00'])->save();

    return $place->fresh();
}

function approve(Place $place, ?User $by = null, string $browser = 'es'): TestResponse
{
    return test()->actingAs($by ?? reviewer())->withHeaders(['Accept-Language' => $browser])
        ->from(route('moderation.show', $place))->post(route('moderation.approve', $place));
}

function reject(Place $place, array $data, ?User $by = null, string $browser = 'es'): TestResponse
{
    return test()->actingAs($by ?? reviewer())->withHeaders(['Accept-Language' => $browser])
        ->from(route('moderation.show', $place))->post(route('moderation.reject', $place), $data);
}

function decisionMain(Place $place, ?User $by = null, string $browser = 'es'): string
{
    $html = test()->actingAs($by ?? reviewer())->withHeaders(['Accept-Language' => $browser])->get(route('moderation.show', $place))->getContent();
    preg_match('#<main.*?</main>#s', $html, $main);

    return $main[0] ?? '';
}

function formOf(string $main, string $action): string
{
    preg_match('#<form\b[^>]*action="'.preg_quote($action, '#').'".*?</form>#s', $main, $form);

    return $form[0] ?? '';
}

describe('where they are', function () {
    it('are POSTs to /moderation/places/{slug}/approve and /reject, never a GET', function () {
        $place = pendingOf();

        expect(route('moderation.approve', $place, absolute: false))->toBe('/moderation/places/los-coihues/approve')
            ->and(route('moderation.reject', $place, absolute: false))->toBe('/moderation/places/los-coihues/reject');

        test()->actingAs(reviewer())->get('/moderation/places/los-coihues/approve')->assertStatus(405);
    });
});

describe('who can decide', function () {
    it('is refused to someone who is not logged in, and nothing changes', function (string $action) {
        $place = pendingOf();

        test()->post(route("moderation.$action", $place), ['reason' => 'duplicate'])->assertRedirect(route('login'));

        expect($place->fresh()->status)->toBe(PlaceStatus::Pending);
    })->with(['approve', 'reject']);

    it('is refused to someone who has not verified the email, and nothing changes', function (string $action) {
        $place = pendingOf();
        $user = User::factory()->unverified()->create(['role' => 'moderator']);

        test()->actingAs($user)->post(route("moderation.$action", $place), ['reason' => 'duplicate'])->assertRedirect(route('verification.notice'));

        expect($place->fresh()->status)->toBe(PlaceStatus::Pending);
    })->with(['approve', 'reject']);

    it('is forbidden for a regular user, even the owner, and nothing changes', function (string $action) {
        $place = pendingOf();

        foreach ([User::factory()->create(), $place->owner] as $user) {
            test()->actingAs($user)->post(route("moderation.$action", $place), ['reason' => 'duplicate'])->assertForbidden();
        }

        expect($place->fresh()->status)->toBe(PlaceStatus::Pending);
    })->with(['approve', 'reject']);

    it('is open to a moderator and to an administrator', function (string $role) {
        $place = pendingOf();

        approve($place, reviewer($role))->assertSessionHasNoErrors();

        expect($place->fresh()->status)->toBe(PlaceStatus::Approved);
    })->with(['moderator', 'admin']);

    it('is not found when the place does not exist', function () {
        test()->actingAs(reviewer())->post('/moderation/places/nowhere/approve')->assertNotFound();
    });
});

describe('approving', function () {
    it('makes the place public and writes down who decided and when', function () {
        Carbon::setTestNow('2026-12-14 10:00:00');
        $place = pendingOf();
        $moderator = reviewer();

        approve($place, $moderator)->assertSessionHasNoErrors();

        $saved = $place->fresh();

        expect($saved->status)->toBe(PlaceStatus::Approved)
            ->and($saved->reviewed_by)->toBe($moderator->id)
            ->and($saved->reviewed_at->toDateTimeString())->toBe('2026-12-14 10:00:00')
            ->and(Place::approved()->whereKey($place->id)->exists())->toBeTrue();

        Carbon::setTestNow();
    });

    it('leaves no trace of an old rejection', function () {
        $place = pendingOf();
        $place->forceFill(['rejection_reason' => 'duplicate', 'rejection_comment' => 'Old comment'])->save();

        approve($place);

        expect($place->fresh()->rejection_reason)->toBeNull()->and($place->fresh()->rejection_comment)->toBeNull();
    });

    it('leads to the queue and says which place was approved, in their language, once', function (string $browser, string $locale) {
        $place = pendingOf();

        $response = approve($place, browser: $browser);

        $response->assertRedirect(route('moderation.index'));

        test()->followRedirects($response)->assertSeeText(trans('moderation.approved', ['name' => 'Los Coihues'], $locale));

        test()->actingAs(reviewer())->withHeaders(['Accept-Language' => $browser])->get('/moderation')->assertDontSeeText(trans('moderation.approved', ['name' => 'Los Coihues'], $locale));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('takes the place out of the queue', function () {
        $place = pendingOf();

        approve($place);

        $html = test()->actingAs(reviewer())->get('/moderation')->getContent();

        expect(preg_match_all('#<li\b#', $html))->toBe(0);
    });

    it('is refused when someone already decided, and the first decision stays', function (PlaceStatus $status) {
        $first = reviewer('moderator', 'First moderator');
        $place = decided($status, by: $first);

        approve($place, reviewer())->assertSessionHasErrors(['decision' => trans('moderation.already_decided', [], 'es')])->assertRedirect(route('moderation.show', $place));

        $saved = $place->fresh();

        expect($saved->status)->toBe($status)->and($saved->reviewed_by)->toBe($first->id);
    })->with([PlaceStatus::Approved, PlaceStatus::Rejected]);
});

describe('rejecting', function () {
    it('keeps the reason and the comment, and writes down who decided and when', function () {
        Carbon::setTestNow('2026-12-14 10:00:00');
        $place = pendingOf();
        $moderator = reviewer();

        reject($place, ['reason' => 'wrong_location', 'comment' => 'The pin is 3 km away.'], $moderator)->assertSessionHasNoErrors();

        $saved = $place->fresh();

        expect($saved->status)->toBe(PlaceStatus::Rejected)
            ->and($saved->rejection_reason)->toBe(RejectionReason::WrongLocation)
            ->and($saved->rejection_comment)->toBe('The pin is 3 km away.')
            ->and($saved->reviewed_by)->toBe($moderator->id)
            ->and($saved->reviewed_at->toDateTimeString())->toBe('2026-12-14 10:00:00')
            ->and(Place::approved()->whereKey($place->id)->exists())->toBeFalse();

        Carbon::setTestNow();
    });

    it('accepts every reason of the list, and only those', function (string $code) {
        $place = pendingOf();

        reject($place, ['reason' => $code, 'comment' => 'Because.'])->assertSessionHasNoErrors();

        expect($place->fresh()->rejection_reason->value)->toBe($code);
    })->with(REASON_CODES);

    it('leads to the queue and says which place was rejected, in their language, once', function (string $browser, string $locale) {
        $place = pendingOf();

        $response = reject($place, ['reason' => 'duplicate'], browser: $browser);

        $response->assertRedirect(route('moderation.index'));

        test()->followRedirects($response)->assertSeeText(trans('moderation.rejected', ['name' => 'Los Coihues'], $locale));

        test()->actingAs(reviewer())->withHeaders(['Accept-Language' => $browser])->get('/moderation')->assertDontSeeText(trans('moderation.rejected', ['name' => 'Los Coihues'], $locale));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('needs a reason from the list, and changes nothing without it', function (array $data) {
        $place = pendingOf();

        reject($place, $data)->assertSessionHasErrors('reason')->assertRedirect(route('moderation.show', $place));

        expect($place->fresh()->status)->toBe(PlaceStatus::Pending)->and($place->fresh()->rejection_reason)->toBeNull();
    })->with([
        'no reason' => [[]],
        'an empty reason' => [['reason' => '']],
        'a reason that is not in the list' => [['reason' => 'i_do_not_like_it']],
        'a reason that is not text' => [['reason' => ['duplicate']]],
    ]);

    it('has a comment that is optional, trimmed, and left empty when it is only spaces', function (?string $sent, ?string $saved) {
        $place = pendingOf();

        reject($place, ['reason' => 'duplicate', 'comment' => $sent])->assertSessionHasNoErrors();

        expect($place->fresh()->rejection_comment)->toBe($saved);
    })->with([
        'none' => [null, null],
        'empty' => ['', null],
        'only spaces' => ['   ', null],
        'with spaces around' => ['  Already in the map.  ', 'Already in the map.'],
    ]);

    it('needs a comment when the reason is Other, because the list does not say it', function (?string $comment) {
        $place = pendingOf();

        reject($place, ['reason' => 'other', 'comment' => $comment])->assertSessionHasErrors('comment');

        expect($place->fresh()->status)->toBe(PlaceStatus::Pending);
    })->with(['none' => [null], 'empty' => [''], 'only spaces' => ['    ']]);

    it('accepts Other with a comment', function () {
        $place = pendingOf();

        reject($place, ['reason' => 'other', 'comment' => 'The place is a private garden.'])->assertSessionHasNoErrors();

        expect($place->fresh()->status)->toBe(PlaceStatus::Rejected);
    });

    it('limits the comment to 500 characters', function () {
        $place = pendingOf();

        reject($place, ['reason' => 'duplicate', 'comment' => str_repeat('c', 501)])->assertSessionHasErrors('comment');

        expect($place->fresh()->status)->toBe(PlaceStatus::Pending);

        reject($place, ['reason' => 'duplicate', 'comment' => str_repeat('c', 500)])->assertSessionHasNoErrors();

        expect($place->fresh()->rejection_comment)->toBe(str_repeat('c', 500));
    });

    it('refuses a comment that is not text', function () {
        $place = pendingOf();

        reject($place, ['reason' => 'duplicate', 'comment' => ['x']])->assertSessionHasErrors('comment');
    });

    it('names the fields as people do, in their language', function (string $browser, string $locale) {
        $messages = reject(pendingOf(), [], browser: $browser)->baseResponse->getSession()->get('errors')['default']['messages'];

        expect($messages['reason'][0])->toContain(trans('validation.attributes.reason', [], $locale));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('is refused when someone already decided, and the first decision stays', function () {
        $first = reviewer('moderator', 'First moderator');
        $place = decided(PlaceStatus::Approved, by: $first);

        reject($place, ['reason' => 'duplicate'])->assertSessionHasErrors(['decision' => trans('moderation.already_decided', [], 'es')]);

        expect($place->fresh()->status)->toBe(PlaceStatus::Approved)->and($place->fresh()->reviewed_by)->toBe($first->id);
    });

    it('ignores the status, the owner and the reviewer that could come with the request', function () {
        $place = pendingOf();
        $other = User::factory()->create();

        reject($place, ['reason' => 'duplicate', 'status' => 'approved', 'user_id' => $other->id, 'reviewed_by' => $other->id]);

        $saved = $place->fresh();

        expect($saved->status)->toBe(PlaceStatus::Rejected)
            ->and($saved->user_id)->toBe($place->user_id)
            ->and($saved->reviewed_by)->not->toBe($other->id);
    });
});

describe('the places of the one who decides', function () {
    it('can not be decided by a moderator, who must leave it to someone else', function (string $action) {
        $moderator = reviewer();
        $place = pendingOf($moderator);

        test()->actingAs($moderator)->post(route("moderation.$action", $place), ['reason' => 'duplicate'])->assertForbidden();

        expect($place->fresh()->status)->toBe(PlaceStatus::Pending);
    })->with(['approve', 'reject']);

    it('can be decided by an administrator, so a team of one can use the flow', function () {
        $admin = reviewer('admin');
        $place = pendingOf($admin);

        approve($place, $admin)->assertSessionHasNoErrors();

        expect($place->fresh()->status)->toBe(PlaceStatus::Approved);
    });

    it('can be decided by a moderator when they belong to someone else, or to nobody', function () {
        $orphan = Place::factory()->withoutOwner()->create();

        approve($orphan)->assertSessionHasNoErrors();

        expect($orphan->fresh()->status)->toBe(PlaceStatus::Approved);
    });
});

describe('the rule to decide, on its own', function () {
    it('is never for a regular user, not even for the place they proposed', function () {
        $user = User::factory()->create();

        expect($user->can('decide', pendingOf()))->toBeFalse()
            ->and($user->can('decide', pendingOf($user)))->toBeFalse();
    });

    it('is for a moderator on the places of other people and of nobody, and not on their own', function () {
        $moderator = reviewer();

        expect($moderator->can('decide', pendingOf()))->toBeTrue()
            ->and($moderator->can('decide', Place::factory()->withoutOwner()->create()))->toBeTrue()
            ->and($moderator->can('decide', pendingOf($moderator)))->toBeFalse();
    });

    it('is for an administrator on every place, their own included', function () {
        $admin = reviewer('admin');

        expect($admin->can('decide', pendingOf()))->toBeTrue()
            ->and($admin->can('decide', pendingOf($admin)))->toBeTrue();
    });
});

describe('the page of a place that waits', function () {
    it('has a button to approve, that sends a POST with a token, in their language', function (string $browser, string $locale) {
        $place = pendingOf();
        $form = formOf(decisionMain($place, browser: $browser), route('moderation.approve', $place));

        expect($form)->toMatch('#^<form method="POST"[^>]*>(?:(?!</form>).)*name="_token"#s')
            ->and($form)->toMatch('#<button\b[^>]*type="submit"[^>]*>\s*'.preg_quote(e(trans('moderation.approve', [], $locale)), '#').'\s*</button>#');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('has the form to reject, with the reasons of the list in a dropdown, in their language and in order', function (string $browser, string $locale) {
        $place = pendingOf();
        $form = formOf(decisionMain($place, browser: $browser), route('moderation.reject', $place));

        expect($form)->toMatch('#name="_token"#')
            ->and($form)->toMatch('#<label\b[^>]*\bfor="reason"[^>]*>\s*'.preg_quote(e(trans('moderation.reason', [], $locale)), '#').'\s*</label>#');

        preg_match('#<select\b(?=[^>]*\bname="reason")(?=[^>]*\bid="reason")(?=[^>]*\brequired\b)[^>]*>(.*?)</select>#s', $form, $select);

        expect($select)->not->toBeEmpty();

        preg_match_all('#<option\b[^>]*\bvalue="([^"]*)"[^>]*>\s*(.*?)\s*</option>#s', $select[1], $options, PREG_SET_ORDER);

        $listed = collect($options)->mapWithKeys(fn ($option) => [$option[1] => html_entity_decode($option[2])]);

        expect($listed->keys()->all())->toBe(['', ...REASON_CODES])
            ->and($listed->first())->toBe(trans('moderation.reason_placeholder', [], $locale))
            ->and($listed->except('')->all())->toBe(collect(REASON_CODES)->mapWithKeys(fn ($code) => [$code => trans("rejection_reasons.$code", [], $locale)])->all());
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('has a comment that is not required, with a limit and a hint, and the button to reject', function (string $browser, string $locale) {
        $place = pendingOf();
        $form = formOf(decisionMain($place, browser: $browser), route('moderation.reject', $place));

        expect($form)->toMatch('#<textarea\b(?=[^>]*\bname="comment")(?=[^>]*\bid="comment")(?=[^>]*\bmaxlength="500")[^>]*>#')
            ->and($form)->not->toMatch('#<textarea\b[^>]*\brequired\b#')
            ->and($form)->toMatch('#<label\b[^>]*\bfor="comment"[^>]*>\s*'.preg_quote(e(trans('moderation.comment', [], $locale)), '#').'\s*</label>#')
            ->and($form)->toContain(e(trans('moderation.comment_hint', [], $locale)))
            ->and($form)->toMatch('#<button\b[^>]*type="submit"[^>]*>\s*'.preg_quote(e(trans('moderation.reject', [], $locale)), '#').'\s*</button>#');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('gives back what the moderator wrote, with the error next to the field, when it was refused', function () {
        $place = pendingOf();

        $page = test()->followRedirects(reject($place, ['reason' => 'other', 'comment' => '']));

        $page->assertSee('id="comment-error"', false);

        $page = test()->followRedirects(reject($place, ['reason' => 'duplicate', 'comment' => str_repeat('c', 501)]));

        expect($page->getContent())->toMatch('#<option\b[^>]*value="duplicate"[^>]*\bselected\b#')
            ->and($page->getContent())->toContain(str_repeat('c', 501));
    });

    it('shows the error when someone decided first, in their language', function (string $browser, string $locale) {
        $place = decided(PlaceStatus::Approved);

        test()->followRedirects(approve($place, browser: $browser))->assertSeeText(trans('moderation.already_decided', [], $locale));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('has no buttons for a moderator who proposed the place, and says why', function () {
        $moderator = reviewer();
        $place = pendingOf($moderator);
        $main = decisionMain($place, $moderator);

        expect($main)->not->toContain(route('moderation.approve', $place))->not->toContain(route('moderation.reject', $place))
            ->and($main)->toContain(e(trans('moderation.own_place', [], 'es')));
    });

    it('has the buttons for an administrator who proposed it', function () {
        $admin = reviewer('admin');
        $place = pendingOf($admin);
        $main = decisionMain($place, $admin);

        expect($main)->toContain(route('moderation.approve', $place))->toContain(route('moderation.reject', $place))
            ->and($main)->not->toContain(e(trans('moderation.own_place', [], 'es')));
    });
});

describe('the page of a place that was decided', function () {
    it('has no buttons, and says who decided and when, in their language', function (PlaceStatus $status, string $browser, string $locale) {
        $place = decided($status, by: reviewer('moderator', 'Marta Moderadora'));
        $main = decisionMain($place, browser: $browser);

        expect($main)->not->toContain(route('moderation.approve', $place))->not->toContain(route('moderation.reject', $place))
            ->and($main)->toContain(e(trans('moderation.decided_by', ['name' => 'Marta Moderadora', 'date' => Carbon::parse('2026-12-01')->locale($locale)->isoFormat('LL')], $locale)));
    })->with(function () {
        foreach ([PlaceStatus::Approved, PlaceStatus::Rejected] as $status) {
            yield "$status->value, Spanish" => [$status, 'es', 'es'];
            yield "$status->value, English" => [$status, 'en', 'en'];
        }
    });

    it('shows the reason and the comment of a rejection, in their language, escaped', function (string $browser, string $locale) {
        $place = decided(PlaceStatus::Rejected);
        $place->forceFill(['rejection_reason' => 'not_suitable', 'rejection_comment' => '<script>alert(1)</script> Too narrow.'])->save();

        $main = decisionMain($place, browser: $browser);

        expect($main)->toContain(e(trans('rejection_reasons.not_suitable', [], $locale)))
            ->toContain(e('<script>alert(1)</script> Too narrow.'))
            ->not->toContain('<script>alert(1)</script>');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('says that the account of whoever decided is gone, when it was deleted', function () {
        $moderator = reviewer();
        $place = decided(PlaceStatus::Approved, by: $moderator);

        $moderator->delete();

        $saved = $place->fresh();

        expect($saved->reviewed_by)->toBeNull()->and($saved->status)->toBe(PlaceStatus::Approved)
            ->and(decisionMain($saved, reviewer('admin')))->toContain(e(trans('moderation.decided_by', ['name' => trans('moderation.no_owner', [], 'es'), 'date' => Carbon::parse('2026-12-01')->locale('es')->isoFormat('LL')], 'es')));
    });
});

describe('what the owner sees of a rejection', function () {
    function rejectedForOwner(array $attributes = []): Place
    {
        $place = decided(PlaceStatus::Rejected, ['name' => 'Los Coihues']);
        $place->forceFill(array_merge(['rejection_reason' => 'wrong_location', 'rejection_comment' => 'The pin is 3 km away.'], $attributes))->save();

        return $place->fresh();
    }

    function ownerMain(Place $place, string $uri, string $browser = 'es'): string
    {
        $html = test()->actingAs($place->owner)->withHeaders(['Accept-Language' => $browser])->get($uri)->getContent();
        preg_match('#<main.*?</main>#s', $html, $main);

        return $main[0] ?? '';
    }

    it('is the reason and the comment in the list of their places, in their language', function (string $browser, string $locale) {
        $place = rejectedForOwner();
        $main = ownerMain($place, '/my-places', $browser);

        expect($main)->toContain(e(trans('places.mine.rejected_because', ['reason' => trans('rejection_reasons.wrong_location', [], $locale)], $locale)))
            ->toContain('The pin is 3 km away.');
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('is the reason alone when the moderator wrote no comment', function () {
        $place = rejectedForOwner(['rejection_comment' => null]);

        expect(ownerMain($place, '/my-places'))->toContain(e(trans('places.mine.rejected_because', ['reason' => trans('rejection_reasons.wrong_location', [], 'es')], 'es')));
    });

    it('is not shown for a place that waits or is approved', function (PlaceStatus $status) {
        $place = rejectedForOwner();
        $place->forceFill(['status' => $status])->save();

        expect(ownerMain($place->fresh(), '/my-places'))->not->toContain(e(trans('places.mine.rejected_because', ['reason' => trans('rejection_reasons.wrong_location', [], 'es')], 'es')));
    })->with([PlaceStatus::Pending, PlaceStatus::Approved]);

    it('is written escaped, never as code', function () {
        $place = rejectedForOwner(['rejection_comment' => '<b>Bold</b>']);

        expect(ownerMain($place, '/my-places'))->not->toContain('<b>Bold</b>')->toContain(e('<b>Bold</b>'));
    });

    it('is also over the form to edit the place, with a hint to correct it and send it again, in their language', function (string $browser, string $locale) {
        $place = rejectedForOwner();
        $main = ownerMain($place, route('places.edit', $place, absolute: false), $browser);

        expect($main)->toContain(e(trans('places.mine.rejected_because', ['reason' => trans('rejection_reasons.wrong_location', [], $locale)], $locale)))
            ->toContain('The pin is 3 km away.')
            ->toContain(e(trans('places.edit.rejected_hint', [], $locale)));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('is not over the form of a place that was not rejected', function () {
        $place = pendingOf();

        expect(ownerMain($place, route('places.edit', $place, absolute: false)))->not->toContain(e(trans('places.edit.rejected_hint', [], 'es')));
    });

    it('is cleared when the owner corrects the place and sends it again', function () {
        $place = rejectedForOwner();

        test()->actingAs($place->owner)->from(route('places.edit', $place))->put(route('places.update', $place), [
            'name' => 'Los Coihues', 'description' => 'Better described now.', 'type' => 'campsite', 'latitude' => '-39.3', 'longitude' => '-72.0',
        ])->assertSessionHasNoErrors();

        $saved = $place->fresh();

        expect($saved->status)->toBe(PlaceStatus::Pending)
            ->and($saved->rejection_reason)->toBeNull()
            ->and($saved->rejection_comment)->toBeNull()
            ->and($saved->reviewed_by)->toBeNull()
            ->and($saved->reviewed_at)->toBeNull();
    });
});

describe('the reasons of the list', function () {
    it('are exactly these, in this order, so the dropdown and the records mean the same', function () {
        expect(array_map(fn (RejectionReason $reason) => $reason->value, RejectionReason::cases()))->toBe(REASON_CODES);
    });

    it('are named in every language, written for people, and different between languages', function (string $code) {
        foreach (['es', 'en'] as $locale) {
            expect(trans("rejection_reasons.$code", [], $locale))->not->toBe("rejection_reasons.$code");
        }

        expect(trans("rejection_reasons.$code", [], 'es'))->not->toBe(trans("rejection_reasons.$code", [], 'en'));
    })->with(REASON_CODES);

    it('only ask for an explanation when the reason is Other', function () {
        foreach (RejectionReason::cases() as $reason) {
            expect($reason->requiresComment())->toBe($reason === RejectionReason::Other);
        }
    });
});

describe('the texts of the decision', function () {
    it('exist in every language, written for people', function (string $key) {
        foreach (['es', 'en'] as $locale) {
            expect(trans($key, ['name' => 'X', 'reason' => 'Y', 'date' => 'Z'], $locale))->not->toBe($key);
        }

        expect(trans($key, ['name' => 'X', 'reason' => 'Y', 'date' => 'Z'], 'es'))->not->toBe(trans($key, ['name' => 'X', 'reason' => 'Y', 'date' => 'Z'], 'en'));
    })->with([
        'moderation.approve', 'moderation.reject', 'moderation.reason', 'moderation.reason_placeholder', 'moderation.comment',
        'moderation.comment_hint', 'moderation.approved', 'moderation.rejected', 'moderation.already_decided', 'moderation.own_place',
        'moderation.decided_by', 'places.mine.rejected_because', 'places.edit.rejected_hint', 'validation.attributes.reason',
        'validation.attributes.comment',
    ]);
});
