<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class SecurityMethodChanged extends Notification
{
    public function __construct(private readonly string $change) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your Famewoven sign-in settings changed')
            ->line($this->change)
            ->line('If you did not make this change, reset your password and contact your workspace administrator immediately.');
    }
}
