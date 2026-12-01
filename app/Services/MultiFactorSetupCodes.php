<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\MultiFactorSetupCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class MultiFactorSetupCodes
{
    public function email(Request $request, User $user): bool
    {
        $mailer = config('mail.default');
        $transport = config("mail.mailers.{$mailer}.transport");
        if (! is_string($transport) || in_array($transport, ['log', 'failover', 'roundrobin'], true)
            || ($transport === 'array' && ! app()->runningUnitTests())) {
            return false;
        }

        return (bool) RateLimiter::attempt('mfa-setup-mail:'.$user->getKey(), 1, function () use ($request, $user): bool {
            $code = $this->newCode();
            try {
                Notification::route('mail', $user->email)->notify(new MultiFactorSetupCode($code));
            } catch (TransportExceptionInterface) {
                Log::warning('A sign-in setup code could not be delivered.', ['user_id' => $user->getKey()]);

                return false;
            }

            $request->session()->put('mfa.pending.setup_code', $this->record($user, $code));

            return true;
        }, 60);
    }

    public function issueOperatorCode(User $user): string
    {
        $code = $this->newCode();
        $key = $this->operatorKey($user);
        Cache::lock($key.':lock', 10)->block(3, fn () => Cache::put($key, $this->record($user, $code), now()->addMinutes(10)));

        return $code;
    }

    public function verify(Request $request, User $user, #[\SensitiveParameter] string $code): bool
    {
        $sessionKey = 'mfa.pending.setup_code';
        $emailed = $request->session()->get($sessionKey);
        if (is_array($emailed)) {
            if ($this->matches($emailed, $user, $code)) {
                $request->session()->forget($sessionKey);

                return true;
            }

            if ($emailed['expires_at'] <= now()->timestamp || --$emailed['attempts'] < 1) {
                $request->session()->forget($sessionKey);
            } else {
                $request->session()->put($sessionKey, $emailed);
            }
        }

        $key = $this->operatorKey($user);

        return Cache::lock($key.':lock', 10)->block(3, function () use ($key, $user, $code): bool {
            $issued = Cache::get($key);
            if (! is_array($issued)) {
                return false;
            }
            if ($this->matches($issued, $user, $code)) {
                Cache::forget($key);

                return true;
            }

            if ($issued['expires_at'] <= now()->timestamp || --$issued['attempts'] < 1) {
                Cache::forget($key);
            } else {
                Cache::put($key, $issued, $issued['expires_at'] - now()->timestamp);
            }

            return false;
        });
    }

    private function matches(array $record, User $user, #[\SensitiveParameter] string $code): bool
    {
        return $record['attempts'] > 0 && $record['expires_at'] > now()->timestamp
            && hash_equals($record['digest'], $this->digest($user, $code));
    }

    private function record(User $user, #[\SensitiveParameter] string $code): array
    {
        return ['digest' => $this->digest($user, $code), 'expires_at' => now()->addMinutes(10)->timestamp, 'attempts' => 5];
    }

    private function digest(User $user, #[\SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', $user->getKey().':'.$user->email.':'.$code, (string) config('app.key'));
    }

    private function operatorKey(User $user): string
    {
        return 'mfa-operator-setup:'.$user->getKey();
    }

    private function newCode(): string
    {
        return str_pad((string) random_int(0, 99_999_999), 8, '0', STR_PAD_LEFT);
    }
}
