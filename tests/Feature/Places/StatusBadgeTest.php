<?php

use App\Enums\PlaceStatus;
use App\Models\Place;
use App\Models\User;

/**
 * The status of a place is a small label with its own colour: green, amber and red, soft ones with a thin edge,
 * and the word stays, so the colour is never the only thing that says it.
 */
function badgeStatuses(): array
{
    return [
        'pending' => [PlaceStatus::Pending, 'En revisión', 'pending'],
        'approved' => [PlaceStatus::Approved, 'Aprobada', 'approved'],
        'rejected' => [PlaceStatus::Rejected, 'Rechazada', 'rejected'],
    ];
}

function badgePlace(PlaceStatus $status, User $owner): Place
{
    $place = Place::factory()->ownedBy($owner)->create(['name' => 'Place Under Badge']);
    $place->forceFill(['status' => $status])->save();

    return $place;
}

/**
 * The label that carries the word, as the page draws it.
 */
function badgeOn(string $uri, User $as, string $word): string
{
    preg_match('#<main.*?</main>#s', test()->actingAs($as)->withHeaders(['Accept-Language' => 'es'])->get($uri)->getContent(), $main);
    preg_match('#<span\b[^>]*>\s*'.preg_quote($word, '#').'\s*</span>#u', $main[0] ?? '', $badge);

    return $badge[0] ?? '';
}

describe('the label of the status of a place', function () {
    it('has the colour of its status, soft, with a thin edge, rounded, in every view where the status is seen', function (PlaceStatus $status, string $word, string $name, string $view) {
        $owner = User::factory()->create();
        $staff = User::factory()->create(['role' => 'moderator']);
        $place = badgePlace($status, $owner);

        [$as, $uri] = match ($view) {
            'my places' => [$owner, '/my-places'],
            'all places' => [$staff, '/moderation/places'],
            'the decision' => [$staff, '/moderation/places/'.$place->slug],
        };

        $badge = badgeOn($uri, $as, $word);

        expect($badge)->not->toBe('')
            ->and($badge)->toMatch('#\btext-status-'.$name.'\b#')
            ->and($badge)->toMatch('#\bbg-status-'.$name.'-bg\b#')
            ->and($badge)->toMatch('#\bborder\b#')
            ->and($badge)->toMatch('#\bborder-status-'.$name.'-line\b#')
            ->and($badge)->toMatch('#\brounded-full\b#');
    })->with(function () {
        foreach (badgeStatuses() as $key => [$status, $word, $name]) {
            foreach (['my places', 'all places', 'the decision'] as $view) {
                yield "$key in $view" => [$status, $word, $name, $view];
            }
        }
    });

    it('does not wear the colour of another status', function () {
        $owner = User::factory()->create();
        badgePlace(PlaceStatus::Approved, $owner);

        $badge = badgeOn('/my-places', $owner, 'Aprobada');

        expect($badge)->not->toContain('status-pending')->and($badge)->not->toContain('status-rejected');
    });

    it('writes its classes whole in the template, because Tailwind reads it as text and does not find the ones that are put together', function (string $name) {
        $source = file_get_contents(resource_path('views/components/places/status.blade.php'));

        foreach (["text-status-$name", "bg-status-$name-bg", "border-status-$name-line"] as $class) {
            expect($source)->toContain($class);
        }
    })->with(['approved', 'pending', 'rejected']);
});
