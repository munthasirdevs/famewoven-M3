<?php

namespace App\Jobs;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Notifications\PortalPasswordReset;
use App\Services\PasswordRecoveryTransactions;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Password;
use RuntimeException;
use SensitiveParameter;
use Throwable;

class SendPasswordRecoveryLink implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        #[SensitiveParameter] private readonly string $email,
        private readonly ?string $portal = null,
    ) {
        $this->onConnection('database');
    }

    public function backoff(): int
    {
        $broker = config('auth.defaults.passwords');

        return max(0, (int) config("auth.passwords.{$broker}.throttle", 60)) + 1;
    }

    public function handle(PasswordRecoveryTransactions $transactions): void
    {
        $mailer = config('mail.default');
        $transport = is_string($mailer) ? config("mail.mailers.{$mailer}.transport") : null;
        if (! is_string($transport) || in_array($transport, ['log', 'failover', 'roundrobin'], true)
            || ($transport === 'array' && ! app()->runningUnitTests())) {
            return;
        }

        try {
            $delivery = $transactions->locked($this->email, function (): ?array {
                $delivery = null;

                Password::sendResetLink([
                    'email' => $this->email,
                    'status' => AccountStatus::Active->value,
                    static fn (Builder $query) => $query->whereNotNull('email_verified_at'),
                ], static function (User $user, #[SensitiveParameter] string $token) use (&$delivery): void {
                    $delivery = [$user, $token];
                });

                return $delivery;
            });

            if ($delivery !== null) {
                [$user, $token] = $delivery;
                $user->notifyNow(new PortalPasswordReset($token, $this->portal));
            }
        } catch (Throwable) {
            throw new RuntimeException('Password recovery delivery could not be completed.');
        }
    }
}
