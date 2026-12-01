<?php

namespace App\Services;

use App\Enums\Portal;
use App\Exceptions\LoginRestricted;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class LoginThrottle
{
    private const VIOLATION_WINDOW = 86400;

    private const LEASE_DURATION = 30;

    private const ORIGIN_NOTICE_INTERVAL = 60;

    public function __construct(private readonly AuthThrottleStore $store) {}

    public function verify(Request $request, string $email, Closure $checkPassword): bool
    {
        $origin = $this->origin($request);
        $portal = $request->route() ? Portal::forRequest($request) : null;
        $this->spendOriginRequest($origin, $portal);

        [$accountKey, $pairKey] = $this->keys($email, $origin);
        $ticket = bin2hex(random_bytes(16));
        $this->reserve($accountKey, $pairKey, $origin, $ticket);

        $valid = $checkPassword();
        $this->recordOutcome($accountKey, $pairKey, $origin, $ticket, $valid, $portal);

        return $valid;
    }

    public function origin(Request $request): string
    {
        $network = $request->ip();
        $binary = is_string($network) && filter_var($network, FILTER_VALIDATE_IP) ? inet_pton($network) : false;
        if (is_string($binary) && strlen($binary) === 16 && str_starts_with($binary, str_repeat("\0", 10)."\xff\xff")) {
            $binary = substr($binary, 12);
        }

        return $this->key('login-origin', $binary === false ? 'unknown-source' : $binary);
    }

    public function completedSignIn(Request $request, string $email): void
    {
        $currentOrigin = $this->origin($request);
        $initialOrigin = $request->session()->get('mfa.pending.password_origin');
        if (! is_string($initialOrigin) || preg_match('/\A[a-f0-9]{64}\z/', $initialOrigin) !== 1) {
            $initialOrigin = $currentOrigin;
        }

        [$accountKey, $pairKey] = $this->keys($email, $initialOrigin);
        $this->store->mutate([$accountKey, $pairKey], function (array &$states, int $now) use ($accountKey, $pairKey, $initialOrigin, $currentOrigin): void {
            $states[$pairKey]['failures'] = [];
            $states[$pairKey]['delay_until'] = 0;

            $known = array_filter($states[$accountKey]['verified_origins'] ?? [], fn (int $until): bool => $until > $now);
            $known[$initialOrigin] = $now + self::VIOLATION_WINDOW;
            $known[$currentOrigin] = $now + self::VIOLATION_WINDOW;
            $states[$accountKey]['verified_origins'] = array_slice($known, -32, preserve_keys: true);
        });
    }

    public function reportUnavailable(Throwable $error): void
    {
        try {
            if (Cache::store('file')->add('authentication-throttle-unavailable', true, 60)) {
                Log::critical('Password verification service unavailable.', ['failure_type' => $error::class]);
            }
        } catch (Throwable) {
            error_log('Password verification service unavailable.');
        }
    }

    private function spendOriginRequest(string $origin, ?Portal $portal): void
    {
        [$retryAfter, $alert] = $this->store->mutate([$origin], static function (array &$states, int $now) use ($origin, $portal): array {
            $requests = array_values(array_filter($states[$origin]['requests'] ?? [], fn (int $at): bool => $at > $now - 60));
            if (count($requests) >= config('auth_throttle.password_origin_limit', 30)) {
                $until = $requests[0] + 60;
                $alert = ($states[$origin]['last_notice_until'] ?? 0) <= $now;
                if ($alert) {
                    $states[$origin]['last_notice_until'] = $now + self::ORIGIN_NOTICE_INTERVAL;
                    AuthAudit::restriction('password_origin', $until - $now, $portal);
                }

                return [$until - $now, $alert];
            }

            $requests[] = $now;
            $states[$origin]['requests'] = $requests;

            return [0, false];
        });

        if ($alert) {
            Log::warning('Password requests exceeded the source limit.');
        }
        if ($retryAfter > 0) {
            throw new LoginRestricted($retryAfter);
        }
    }

    private function reserve(string $accountKey, string $pairKey, string $origin, string $ticket): void
    {
        $this->store->mutate([$accountKey, $pairKey], function (array &$states, int $now) use ($accountKey, $pairKey, $origin, $ticket): void {
            $pair = &$states[$pairKey];
            $account = &$states[$accountKey];
            $trusted = ($account['verified_origins'][$origin] ?? 0) > $now;
            $until = max($pair['blocked_until'] ?? 0, $pair['delay_until'] ?? 0, $trusted ? 0 : ($account['blocked_until'] ?? 0));
            if ($until > $now) {
                throw new LoginRestricted($until - $now);
            }

            $pairFailures = $this->pairFailures($pair, $now);
            $pairLeases = $this->liveLeases($pair, $now);
            $boundary = count($pairFailures) < 3 ? 3 : 5;
            if (count($pairFailures) + count($pairLeases) >= $boundary) {
                throw new LoginRestricted(1);
            }

            $accountFailures = $this->accountFailures($account, $now);
            $accountLeases = $this->liveLeases($account, $now);
            $sources = array_merge(array_column($accountFailures, 'origin'), array_column($accountLeases, 'origin'));
            if (! $trusted && count($accountFailures) + count($accountLeases) >= $this->accountLimit() && count(array_unique($sources)) > 1) {
                throw new LoginRestricted(1);
            }

            $lease = ['until' => $now + self::LEASE_DURATION, 'origin' => $origin];
            $pairLeases[$ticket] = $lease;
            $accountLeases[$ticket] = $lease;
            $pair['leases'] = $pairLeases;
            $pair['failures'] = $pairFailures;
            $pair['violations'] = $this->recentViolations($pair, $now);
            $account['leases'] = $accountLeases;
            $account['failures'] = $accountFailures;
        });
    }

    private function recordOutcome(string $accountKey, string $pairKey, string $origin, string $ticket, bool $valid, ?Portal $portal): void
    {
        $events = $this->store->mutate([$accountKey, $pairKey], function (array &$states, int $now) use ($accountKey, $pairKey, $origin, $ticket, $valid, $portal): array {
            $pair = &$states[$pairKey];
            $account = &$states[$accountKey];
            $pairLeases = $this->liveLeases($pair, $now);
            $accountLeases = $this->liveLeases($account, $now);
            if (! isset($pairLeases[$ticket], $accountLeases[$ticket])) {
                throw new RuntimeException('The password verification reservation expired.');
            }
            unset($pairLeases[$ticket], $accountLeases[$ticket]);
            $pair['leases'] = $pairLeases;
            $account['leases'] = $accountLeases;

            if ($valid) {
                return [];
            }

            $events = array_merge($this->pairFailure($pair, $now), $this->accountFailure($account, $origin, $now));
            foreach ($events as [$kind, $seconds]) {
                AuthAudit::restriction('password_'.$kind, $seconds, $portal);
            }

            return $events;
        });

        foreach ($events as [$kind, $seconds]) {
            Log::warning('Password verification temporarily restricted.', ['scope' => $kind, 'duration_seconds' => $seconds]);
        }
    }

    private function pairFailure(array &$pair, int $now): array
    {
        if (($pair['blocked_until'] ?? 0) > $now) {
            return [];
        }

        $failures = $this->pairFailures($pair, $now);
        $failures[] = $now;
        if (count($failures) === 3) {
            $pair['delay_until'] = $now + config('auth_throttle.password_short_delay', 1);
        }
        if (count($failures) < 5) {
            $pair['failures'] = $failures;

            return [];
        }

        $violations = $this->recentViolations($pair, $now);
        $duration = $violations === [] ? 300 : 600;
        $violations[] = $now;
        $pair['blocked_until'] = $now + $duration;
        $pair['violations'] = $violations;
        $pair['delay_until'] = 0;
        $pair['failures'] = [];

        return [['account_origin', $duration]];
    }

    private function accountFailure(array &$account, string $origin, int $now): array
    {
        if (($account['blocked_until'] ?? 0) > $now) {
            return [];
        }

        $failures = $this->accountFailures($account, $now);
        $failures[] = ['at' => $now, 'origin' => $origin];
        $limit = $this->accountLimit();
        if (count($failures) < $limit || count(array_unique(array_column($failures, 'origin'))) < 2) {
            $account['failures'] = array_slice($failures, -$limit);

            return [];
        }

        $account['blocked_until'] = $now + 300;
        $account['failures'] = [];

        return [['unfamiliar_origin', 300]];
    }

    private function pairFailures(array $state, int $now): array
    {
        $cutoff = $now - config('auth_throttle.password_failure_window', 900);

        return array_values(array_filter($state['failures'] ?? [], fn (int $at): bool => $at > $cutoff));
    }

    private function accountFailures(array $state, int $now): array
    {
        $cutoff = $now - config('auth_throttle.password_failure_window', 900);

        return array_values(array_filter($state['failures'] ?? [], fn (array $entry): bool => $entry['at'] > $cutoff));
    }

    private function liveLeases(array $state, int $now): array
    {
        return array_filter($state['leases'] ?? [], fn (array $lease): bool => $lease['until'] > $now);
    }

    private function recentViolations(array $pair, int $now): array
    {
        return array_values(array_filter($pair['violations'] ?? [], fn (int $at): bool => $at > $now - self::VIOLATION_WINDOW));
    }

    private function keys(string $email, string $origin): array
    {
        $normalized = Str::lower(trim($email));

        return [$this->key('login-account', $normalized), $this->key('login-pair', $normalized."\0".$origin)];
    }

    private function accountLimit(): int
    {
        return config('auth_throttle.password_account_limit', 20);
    }

    private function key(string $purpose, string $value): string
    {
        $key = config('app.key');
        if (! is_string($key) || $key === '') {
            throw new RuntimeException('Authentication rate limit keys are unavailable.');
        }

        return hash_hmac('sha256', $purpose."\0".$value, $key);
    }
}
