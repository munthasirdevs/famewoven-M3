<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Mail\Transport\LogTransport;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mailer\Transport\RoundRobinTransport;
use Throwable;

class PasswordChangedNotice extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct()
    {
        $this->onConnection('database');
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->mailer($this->deliveryMailer())
            ->subject('Your Famewoven password was changed')
            ->line('The password for your Famewoven workspace account was changed.')
            ->line('If you did not make this change, contact your workspace administrator immediately.');
    }

    private function deliveryMailer(): string
    {
        $mailer = config('mail.default');

        try {
            $transport = is_string($mailer) ? Mail::mailer($mailer)->getSymfonyTransport() : null;
        } catch (Throwable) {
            $transport = null;
        }

        if ($transport === null || $transport instanceof LogTransport || $transport instanceof RoundRobinTransport
            || ($transport instanceof ArrayTransport && ! app()->runningUnitTests())) {
            throw new RuntimeException('Password change notification delivery is unavailable.');
        }

        return $mailer;
    }
}
