<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MultiFactorSetupCode extends Notification
{
    public function __construct(#[\SensitiveParameter] public readonly string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Secure your Famewoven account')
            ->line('Enter this code in the tab where you started signing in.')
            ->line($this->code)
            ->line('If you did not request this code, you can ignore this email.');
    }
}
