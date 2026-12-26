<?php

namespace App\Events;

use App\Enums\PlaceStatus;
use App\Models\Place;
use Illuminate\Foundation\Events\Dispatchable;

/** The owner changed a place that a moderator had already decided, so it waits for a moderator again. */
class PlaceChanged
{
    use Dispatchable;

    public function __construct(public Place $place, public PlaceStatus $before) {}
}
