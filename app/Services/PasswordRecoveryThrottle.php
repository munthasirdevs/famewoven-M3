<?php

namespace App\Services;

use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PasswordRecoveryThrottle
{
    private const ACCOUNT_WINDOW = 15 * 60;

    private const SOURCE_WINDOW = 60 * 60;

    public function __construct(private readonly AuthThrottleStore $store) {}

    public function allows(string $email, string $ip): bool
    {
        try {
            $secret = config('app.key');
            if (! is_string($secret) || $secret === '') {
                throw new RuntimeException('Missing authentication throttle key.');
            }

            $recipient = Str::lower(trim($email));
            $source = $this->sourceIdentifier($ip);
            $accountKey = hash_hmac('sha256', 'recovery:account:'.$recipient, $secret);
            $sourceKey = hash_hmac('sha256', 'recovery:source:'.$source, $secret);

            return $this->store->mutate([$accountKey, $sourceKey], static function (array &$states, int $now) use ($accountKey, $sourceKey): bool {
                $accountAttempts = self::recentAttempts($states[$accountKey]['attempts'] ?? [], $now - self::ACCOUNT_WINDOW);
                $sourceAttempts = self::recentAttempts($states[$sourceKey]['attempts'] ?? [], $now - self::SOURCE_WINDOW);

                if (count($accountAttempts) >= config('auth_throttle.recovery_account_limit', 3)
                    || count($sourceAttempts) >= config('auth_throttle.recovery_source_limit', 10)) {
                    return false;
                }

                if ($accountAttempts !== [] && $now - max($accountAttempts) < config('auth_throttle.recovery_spacing', 60)) {
                    return false;
                }

                $states[$accountKey]['attempts'] = [...$accountAttempts, $now];
                $states[$sourceKey]['attempts'] = [...$sourceAttempts, $now];

                return true;
            });
        } catch (Throwable $error) {
            app(LoginThrottle::class)->reportUnavailable($error);

            return false;
        }
    }

    private static function recentAttempts(array $attempts, int $cutoff): array
    {
        return array_values(array_filter($attempts, static fn (int $attempt): bool => $attempt > $cutoff));
    }

    private function sourceIdentifier(string $ip): string
    {
        $ip = trim($ip);
        $address = filter_var($ip, FILTER_VALIDATE_IP) ? inet_pton($ip) : false;
        if ($address === false) {
            return 'unavailable';
        }

        if (strlen($address) === 16 && str_starts_with($address, str_repeat("\0", 10)."\xff\xff")) {
            $address = substr($address, 12);
        }

        return bin2hex($address);
    }
}
