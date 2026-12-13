<?php

namespace App\Policies;

use App\Models\Place;
use App\Models\User;

class PlacePolicy
{
    /**
     * Approving or rejecting a place. Moderators do not decide the places they proposed themselves, so a second pair of
     * eyes always sees them; an administrator does, so that a team of one can still publish.
     */
    public function decide(User $user, Place $place): bool
    {
        return $user->role->canModerate()
            && ($place->user_id !== $user->id || $user->role->canAdminister());
    }
}
