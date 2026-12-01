<?php

namespace App\Services;

use App\Enums\Portal;
use App\Models\User;
use App\Notifications\MultiFactorSetupCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

class MultiFactorSetupCodes
{
    public function __construct(
        private readonly AuthThrottleStore $store,
        private readonly PasswordRecoveryThrottle $deliveryQuota,
        private readonly LoginThrottle $loginThrottle,
    ) {}

    public function email(Request $request, User $user): bool
    {
        $mailer = config('mail.default');
        $transport = config("mail.mailers.{$mailer}.transport");
        if (! is_string($transport) || in_array($transport, ['log', 'failover', 'roundrobin'], true)
            || ($transport === 'array' && ! app()->runningUnitTests())) {
            return false;
        }

        try {
            if (! $this->deliveryQuota->allows($user->email, $request->ip() ?? 'unknown')) {
                return false;
            }

            $code = $this->newCode();
            $digest = $this->issue($user, $code, $this->sessionBinding($request));
            try {
                Notification::route('mail', $user->email)->notify(new MultiFactorSetupCode($code));
            } catch (TransportExceptionInterface) {
                $this->clearUndelivered($user, $digest);
                Log::warning('A sign-in setup code could not be delivered.', ['user_id' => $user->getKey()]);

                return false;
            }
        } catch (Throwable $error) {
            $this->loginThrottle->reportUnavailable($error);

            return false;
        }

        $request->session()->put('mfa.pending.setup_code', true);

        return true;
    }

    public function issueOperatorCode(User $user): string
    {
        $code = $this->newCode();
        $this->issue($user, $code, null);

        return $code;
    }

    public function verify(Request $request, User $user, #[\SensitiveParameter] string $code): bool
    {
        try {
            $key = $this->key($user);
            $digest = $this->digest($user, $code);
            $binding = $this->sessionBinding($request);
            $portalSlug = $request->session()->get('mfa.pending.portal');
            $portal = is_string($portalSlug) ? Portal::tryFrom($portalSlug) : null;

            return $this->store->mutate([$key], static function (array &$states, int $now) use ($key, $digest, $binding, $portal, $user): bool {
                $challenge = &$states[$key];
                if (($challenge['expires_at'] ?? 0) <= $now) {
                    $challenge = [];

                    return false;
                }

                if ($challenge['session_binding'] !== null && ! hash_equals($challenge['session_binding'], $binding)) {
                    return false;
                }

                if (hash_equals($challenge['digest'], $digest)) {
                    $challenge = [];

                    return true;
                }

                if (--$challenge['attempts'] <= 0) {
                    $challenge = [];
                    AuthAudit::restriction('mfa_setup', 0, $portal, $user);
                }

                return false;
            });
        } catch (Throwable $error) {
            $this->loginThrottle->reportUnavailable($error);
            abort(503, 'Verification is temporarily unavailable. Try again shortly.', ['Retry-After' => '60']);
        }
    }

    private function issue(User $user, #[\SensitiveParameter] string $code, ?string $binding): string
    {
        $key = $this->key($user);
        $digest = $this->digest($user, $code);
        $this->store->mutate([$key], static function (array &$states, int $now) use ($key, $digest, $binding): void {
            $states[$key] = [
                'digest' => $digest,
                'expires_at' => $now + 600,
                'attempts' => 5,
                'session_binding' => $binding,
            ];
        });

        return $digest;
    }

    private function clearUndelivered(User $user, string $digest): void
    {
        $key = $this->key($user);
        $this->store->mutate([$key], static function (array &$states) use ($key, $digest): void {
            if (($states[$key]['digest'] ?? null) === $digest) {
                $states[$key] = [];
            }
        });
    }

    private function digest(User $user, #[\SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', $user->getKey().':'.$user->email.':'.$code, $this->applicationKey());
    }

    private function key(User $user): string
    {
        return hash_hmac('sha256', 'mfa-setup-slot:'.$user->getKey(), $this->applicationKey());
    }

    private function applicationKey(): string
    {
        $key = config('app.key');
        if (! is_string($key) || $key === '') {
            throw new RuntimeException('Authentication verification keys are unavailable.');
        }

        return $key;
    }

    private function sessionBinding(Request $request): string
    {
        $nonce = $request->session()->get('mfa.pending.setup_nonce');
        if (! is_string($nonce) || strlen($nonce) !== 64) {
            throw new RuntimeException('The sign-in setup challenge is unavailable.');
        }

        return hash('sha256', $nonce);
    }

    private function newCode(): string
    {
        return str_pad((string) random_int(0, 99_999_999), 8, '0', STR_PAD_LEFT);
    }
}
