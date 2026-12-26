<?php

namespace App\Listeners;

use App\Events\PlaceApproved;
use App\Events\PlaceRejected;
use App\Models\Place;
use App\Notifications\PlaceNotPublished;
use App\Notifications\PlacePublished;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Tells the person who proposed a place what a moderator decided. A place without an owner, because the account was
 * deleted, has nobody to tell. A failure of the mail provider is reported and nothing else: the decision stands.
 */
class NotifyOwner
{
    public function handleApproved(PlaceApproved $event): void
    {
        $this->tell($event->place, new PlacePublished($event->place));
    }

    public function handleRejected(PlaceRejected $event): void
    {
        $this->tell($event->place, new PlaceNotPublished($event->place, $event->reason, $event->comment));
    }

    private function tell(Place $place, Notification $notification): void
    {
        $owner = $place->owner;

        if ($owner === null) {
            return;
        }

        try {
            $owner->notify($notification);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
