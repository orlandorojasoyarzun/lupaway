<?php

namespace App\Notifications;

use App\Models\Place;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** What a moderator is told when somebody proposes a place. Not queued, like the rest: the application runs no worker. */
class NewPlaceToReview extends Notification
{
    public function __construct(public Place $place) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('place_emails.to_review.subject', ['place' => $this->place->name]))
            ->greeting(__('place_emails.greeting', ['name' => $notifiable->name]))
            ->line(__('place_emails.to_review.line', ['owner' => $this->place->owner?->name, 'place' => $this->place->name]))
            ->action(__('place_emails.review'), route('moderation.show', $this->place))
            ->line(__('place_emails.queue', ['url' => route('moderation.index')]));
    }
}
