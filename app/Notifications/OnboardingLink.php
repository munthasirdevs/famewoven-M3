<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OnboardingLink extends Notification
{
    public function __construct(public readonly string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Verify your Famewoven workspace request')
            ->line('Open the link to verify your email address and continue.')
            ->action('Verify email', $this->url)
            ->line('If you did not expect this email, you can ignore it.');
    }
}
