<?php

namespace App\Notifications;

use App\Enums\PlaceStatus;
use App\Models\Place;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** What a moderator is told when the owner changes a place that was already decided: it is back in the queue. */
class PlaceChangedToReview extends Notification
{
    public function __construct(public Place $place, public PlaceStatus $before) {}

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
            ->subject(__('place_emails.changed.subject', ['place' => $this->place->name]))
            ->greeting(__('place_emails.greeting', ['name' => $notifiable->name]))
            ->line(__('place_emails.changed.line', ['owner' => $this->place->owner?->name, 'place' => $this->place->name]))
            ->line(__("place_emails.changed.before.{$this->before->value}"))
            ->action(__('place_emails.review'), route('moderation.show', $this->place))
            ->line(__('place_emails.queue', ['url' => route('moderation.index')]));
    }
}
