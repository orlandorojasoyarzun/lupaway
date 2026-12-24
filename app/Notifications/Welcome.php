<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * What a person is told once their email is verified. It is not queued on purpose: the application runs no worker, so a
 * queued email would never leave.
 */
class Welcome extends Notification
{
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
            ->subject(__('welcome.subject'))
            ->greeting(__('welcome.greeting', ['name' => $notifiable->name]))
            ->line(__('welcome.what'))
            ->line(__('welcome.review'))
            ->action(__('welcome.map'), route('home'))
            ->line(__('welcome.propose', ['url' => route('places.create')]))
            ->line(__('welcome.contact', ['email' => config('legal.email')]));
    }
}
