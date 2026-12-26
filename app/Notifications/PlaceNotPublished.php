<?php

namespace App\Notifications;

use App\Enums\RejectionReason;
use App\Models\Place;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * What the person is told when a moderator rejects their place: the reason, the comment if there is one, and that
 * changing the place sends it to review again. It does not say who rejected it.
 */
class PlaceNotPublished extends Notification
{
    public function __construct(public Place $place, public RejectionReason $reason, public ?string $comment) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject(__('place_emails.rejected.subject', ['place' => $this->place->name]))
            ->greeting(__('place_emails.greeting', ['name' => $notifiable->name]))
            ->line(__('place_emails.rejected.line', ['place' => $this->place->name]))
            ->line(__('place_emails.rejected.reason', ['reason' => $this->reason->label()]));

        if ($this->comment !== null && $this->comment !== '') {
            $message->line(__('place_emails.rejected.comment', ['comment' => $this->comment]));
        }

        return $message
            ->line(__('place_emails.rejected.again'))
            ->action(__('place_emails.rejected.action'), route('places.edit', $this->place));
    }
}
