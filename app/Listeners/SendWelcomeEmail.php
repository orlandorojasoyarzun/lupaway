<?php

namespace App\Listeners;

use App\Models\User;
use App\Notifications\Welcome;
use Illuminate\Auth\Events\Verified;
use Throwable;

class SendWelcomeEmail
{
    /**
     * The first time a person verifies their email. A failure of the mail provider is reported and nothing else: the
     * person is verified either way, and a welcome that did not go out is not worth a page of error.
     */
    public function handle(Verified $event): void
    {
        $user = $event->user;

        if (! $user instanceof User || $user->welcomed_at !== null) {
            return;
        }

        try {
            $user->notify(new Welcome);
            $user->forceFill(['welcomed_at' => now()])->save();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
