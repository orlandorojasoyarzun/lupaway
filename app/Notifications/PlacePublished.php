<?php

namespace App\Notifications;

use App\Models\Place;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** What the person is told when a moderator approves their place. It does not say who approved it. */
class PlacePublished extends Notification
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
            ->subject(__('place_emails.published.subject', ['place' => $this->place->name]))
            ->greeting(__('place_emails.greeting', ['name' => $notifiable->name]))
            ->line(__('place_emails.published.line', ['place' => $this->place->name]))
            ->action(__('place_emails.published.action'), route('places.show', $this->place));
    }
}
