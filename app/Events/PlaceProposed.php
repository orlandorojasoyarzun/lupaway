<?php

namespace App\Events;

use App\Models\Place;
use Illuminate\Foundation\Events\Dispatchable;

/** A person proposed a place, and it waits for a moderator. */
class PlaceProposed
{
    use Dispatchable;

    public function __construct(public Place $place) {}
}
