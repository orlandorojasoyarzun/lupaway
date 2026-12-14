<?php

namespace App\Policies;

use App\Enums\PlaceStatus;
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

    /**
     * Seeing a place, and so its photo. An approved place is for everyone, with no account; one that is not approved is for
     * its owner, who sent it, and for the moderators, who must see it to decide. For anyone else it does not exist. The user
     * can be nobody: someone who is not logged in is also asking.
     */
    public function view(?User $user, Place $place): bool
    {
        if ($place->status === PlaceStatus::Approved) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        return $user->role->canModerate() || ($place->user_id !== null && $place->user_id === $user->id);
    }

    public function viewPhoto(?User $user, Place $place): bool
    {
        return $this->view($user, $place);
    }
}
