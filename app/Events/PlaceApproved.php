<?php

namespace App\Events;

use App\Models\Place;
use Illuminate\Foundation\Events\Dispatchable;

/** A moderator approved a place that waited, and it is public now. */
class PlaceApproved
{
    use Dispatchable;

    public function __construct(public Place $place) {}
}
