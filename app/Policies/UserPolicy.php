<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Changing what a person can do. Only an administrator does it, and never to themselves: so the last administrator
     * can not take their own role away, and nobody is left to administer.
     */
    public function changeRole(User $user, User $target): bool
    {
        return $user->role->canAdminister() && ! $user->is($target);
    }
}
