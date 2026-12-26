<?php

namespace App\Listeners;

use App\Enums\UserRole;
use App\Events\PlaceChanged;
use App\Events\PlaceProposed;
use App\Models\Place;
use App\Models\User;
use App\Notifications\NewPlaceToReview;
use App\Notifications\PlaceChangedToReview;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Tells every moderator and administrator that a place waits for them, except the person who proposed or changed it,
 * since another person has to decide. Each one gets their own email, and a failure of the mail provider is reported and
 * nothing else: the place is saved either way.
 */
class NotifyModerators
{
    public function handleProposed(PlaceProposed $event): void
    {
        $this->tell($event->place, new NewPlaceToReview($event->place));
    }

    public function handleChanged(PlaceChanged $event): void
    {
        $this->tell($event->place, new PlaceChangedToReview($event->place, $event->before));
    }

    private function tell(Place $place, Notification $notification): void
    {
        $place->loadMissing('owner');

        $moderators = User::query()
            ->whereIn('role', array_map(fn (UserRole $role) => $role->value, array_filter(UserRole::cases(), fn (UserRole $role) => $role->canModerate())))
            ->when($place->user_id, fn ($query, $owner) => $query->whereKeyNot($owner))
            ->get();

        foreach ($moderators as $moderator) {
            try {
                $moderator->notify($notification);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
