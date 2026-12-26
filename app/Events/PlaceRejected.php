<?php

namespace App\Events;

use App\Enums\RejectionReason;
use App\Models\Place;
use Illuminate\Foundation\Events\Dispatchable;

/** A moderator rejected a place that waited, with the reason and, if there is one, a comment for its owner. */
class PlaceRejected
{
    use Dispatchable;

    public function __construct(public Place $place, public RejectionReason $reason, public ?string $comment) {}
}
