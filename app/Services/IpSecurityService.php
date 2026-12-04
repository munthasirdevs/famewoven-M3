<?php

namespace App\Services;

use App\Enums\Portal;
use App\Models\ActivityLog;
use App\Models\IpRule;
use App\Models\LoginAttempt;
use App\Models\User;
use App\Models\VisitorTraffic;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

class IpSecurityService
{
    public static function normalizeIp(?string $ip): ?string
    {
        if ($ip === null || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        return inet_ntop(inet_pton($ip));
    }

    /**
     * @return array{ip_address: string, device_name: string, browser: string, os: string, country: ?string, user_agent: ?string}
     */
    public function metadata(Request $request): array
    {
        $ua = $request->userAgent();
        $ip = trim((string) ($request->ip() ?: '0.0.0.0'));
        $deviceType = VisitorTraffic::detectDeviceType($ua);

        return [
            'ip_address' => Str::limit($ip !== '' ? $ip : '0.0.0.0', 45, ''),
            'device_name' => $deviceType === 'unknown' ? 'Desktop / Unknown' : ucfirst($deviceType),
            'browser' => VisitorTraffic::detectBrowser($ua),
            'os' => VisitorTraffic::detectOs($ua),
            'country' => $this->resolveCountry($request),
            'user_agent' => $ua !== null && trim($ua) !== ''
                ? Str::limit((string) preg_replace('/[\r\n\t]+/', ' ', trim($ua)), 255, '')
                : null,
        ];
    }

    public function resolveCountry(Request $request): ?string
    {
        if (! config('security.trust_country_headers', true)) {
            return null;
        }

        foreach ((array) config('security.country_headers', ['CF-IPCountry', 'X-AppEngine-Country', 'X-Geo-Country']) as $header) {
            $raw = $request->headers->get((string) $header);
            if (! is_string($raw)) {
                continue;
            }
            $clean = strtoupper(trim((string) preg_replace('/[^A-Za-z0-9 \-]/', '', $raw)));
            if ($clean === '' || in_array($clean, ['XX', 'ZZ', 'UNKNOWN', 'T1'], true)) {
                continue;
            }

            return Str::limit($clean, 80, '');
        }

        return null;
    }

    public static function maskIp(?string $ip): string
    {
        $ip = trim((string) $ip);
        if ($ip === '') {
            return 'Unavailable';
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $parts = explode('.', $ip);
            $parts[3] = '*';

            return implode('.', $parts);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $segments = explode(':', $ip);
            $visible = array_slice($segments, 0, 3);

            return implode(':', $visible).':*:*';
        }

        return 'Masked';
    }

    public function isBlockedIp(string $ip): ?string
    {
        $ip = trim($ip);
        if ($ip === '') {
            return null;
        }

        foreach ((array) config('security.ip_blocklist', []) as $rule) {
            if (is_string($rule) && $rule !== '' && $this->matchesIpOrCidr($ip, $rule)) {
                return 'Blocked by configured security IP blocklist.';
            }
        }

        try {
            $rules = IpRule::query()
                ->active()
                ->where('rule_type', IpRule::TYPE_BLOCK)
                ->get(['ip_address', 'reason']);

            foreach ($rules as $rule) {
                if ($this->matchesIpOrCidr($ip, (string) $rule->ip_address)) {
                    return $rule->reason ?: 'Blocked by workspace IP security policy.';
                }
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    public function isAllowedForAdmin(string $ip): bool
    {
        $ip = trim($ip);
        $allowlist = array_values(array_filter(
            (array) config('security.admin_ip_allowlist', []),
            static fn ($entry): bool => is_string($entry) && $entry !== ''
        ));

        try {
            $dbAllowed = IpRule::query()
                ->active()
                ->where('rule_type', IpRule::TYPE_ALLOW)
                ->whereIn('scope', [IpRule::SCOPE_ALL, IpRule::SCOPE_ADMIN])
                ->pluck('ip_address')
                ->all();
            $allowlist = array_values(array_unique([...$allowlist, ...$dbAllowed]));
        } catch (Throwable) {
            // Keep config-derived allowlist when DB unavailable.
        }

        if ($allowlist === []) {
            return true;
        }

        foreach ($allowlist as $pattern) {
            if ($this->matchesIpOrCidr($ip, (string) $pattern)) {
                return true;
            }
        }

        return false;
    }

    public function recordAttempt(
        Request $request,
        Portal $portal,
        string $email,
        string $status,
        ?User $user = null,
        ?string $failureReason = null
    ): ?LoginAttempt {
        $meta = $this->metadata($request);
        $normalizedEmail = Str::lower(Str::limit(trim($email), 255, ''));

        $attempt = null;
        try {
            if (Schema::hasTable('login_attempts')) {
                $attempt = LoginAttempt::query()->create([
                    'user_id' => $user?->getKey(),
                    'portal' => $portal->value,
                    'email' => $normalizedEmail,
                    'ip_address' => $meta['ip_address'],
                    'device_name' => $meta['device_name'],
                    'browser' => $meta['browser'],
                    'os' => $meta['os'],
                    'country' => $meta['country'],
                    'status' => $status,
                    'failure_reason' => $failureReason !== null ? Str::limit($failureReason, 120, '') : null,
                    'user_agent' => $meta['user_agent'],
                    'created_at' => now(),
                ]);
            }
        } catch (Throwable) {
            return null;
        }

        if (in_array($status, [LoginAttempt::STATUS_FAILURE, LoginAttempt::STATUS_BLOCKED], true)) {
            $this->detectSuspiciousActivity($meta['ip_address'], $normalizedEmail, $portal);
        }

        return $attempt;
    }

    private function detectSuspiciousActivity(string $ip, string $email, Portal $portal): void
    {
        try {
            if (! Schema::hasTable('login_attempts')) {
                return;
            }

            $windowMinutes = max(1, (int) config('security.suspicious_ip.window_minutes', 10));
            $windowStart = now()->subMinutes($windowMinutes);

            $failures = LoginAttempt::query()
                ->where('ip_address', $ip)
                ->whereIn('status', [LoginAttempt::STATUS_FAILURE, LoginAttempt::STATUS_BLOCKED])
                ->where('created_at', '>=', $windowStart);

            $failureCount = (clone $failures)->count();
            $distinctEmails = (clone $failures)->where('email', '!=', '')->distinct('email')->count('email');

            $failureThreshold = max(2, (int) config('security.suspicious_ip.failure_threshold', 8));
            $emailThreshold = max(2, (int) config('security.suspicious_ip.distinct_email_threshold', 5));

            if ($failureCount >= $failureThreshold || $distinctEmails >= $emailThreshold) {
                $alreadyAlerted = Schema::hasTable('activity_logs') && ActivityLog::query()
                    ->where('event', 'security.suspicious_ip')
                    ->where('ip_address', $ip)
                    ->where('created_at', '>=', $windowStart)
                    ->exists();

                if (! $alreadyAlerted) {
                    $reason = $distinctEmails >= $emailThreshold
                        ? "Credential stuffing pattern ({$distinctEmails} distinct accounts targeted)"
                        : "Brute-force failure spike ({$failureCount} failed logins)";

                    ActivityLogger::log(
                        'security.suspicious_ip',
                        "Suspicious IP activity detected from {$ip}: {$reason}.",
                        [
                            'ip_address' => $ip,
                            'portal' => $portal->value,
                            'latest_email' => $email,
                            'failure_count' => $failureCount,
                            'distinct_emails' => $distinctEmails,
                            'window_minutes' => $windowMinutes,
                        ]
                    );

                    $this->recordOperationalAlert(
                        "Suspicious authentication spike from {$ip}",
                        "{$reason} in the last {$windowMinutes} minutes on {$portal->value} portal."
                    );
                }
            }

            if (
                config('security.suspicious_ip.auto_block_enabled', false)
                && $failureCount >= max(5, (int) config('security.suspicious_ip.auto_block_failure_threshold', 50))
                && Schema::hasTable('ip_rules')
            ) {
                $hasRule = IpRule::query()
                    ->active()
                    ->where('rule_type', IpRule::TYPE_BLOCK)
                    ->where('ip_address', $ip)
                    ->exists();

                if (! $hasRule) {
                    IpRule::query()->create([
                        'ip_address' => $ip,
                        'rule_type' => IpRule::TYPE_BLOCK,
                        'scope' => IpRule::SCOPE_ALL,
                        'reason' => 'Automated temporary block after repeated authentication failures.',
                        'expires_at' => now()->addMinutes(max(5, (int) config('security.suspicious_ip.auto_block_minutes', 60))),
                        'created_at' => now(),
                    ]);
                }
            }
        } catch (Throwable) {
            // Never break auth flow due to alert/telemetry side-effect failure.
        }
    }

    private function recordOperationalAlert(string $title, string $details): void
    {
        if (! Schema::hasTable('operational_alerts') || ! Schema::hasTable('workspaces')) {
            return;
        }

        $workspaceId = DB::table('workspaces')->where('slug', Workspace::DEFAULT_SLUG)->value('id');
        if ($workspaceId === null) {
            return;
        }

        DB::table('operational_alerts')->insert([
            'id' => (string) Str::uuid(),
            'workspace_id' => $workspaceId,
            'category' => 'security_ip',
            'severity' => 'warning',
            'title' => Str::limit($title, 180, ''),
            'details' => $details,
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function isAllowedLoginIpForUser(User $user, string $ip): bool
    {
        $boundIp = is_string($user->allowed_login_ip) ? trim($user->allowed_login_ip) : '';
        if ($boundIp === '') {
            return true;
        }

        $candidate = trim($ip);
        if ($candidate === '') {
            return false;
        }

        return $this->matchesIpOrCidr($candidate, $boundIp);
    }

    public function matchesIpOrCidr(string $ip, string $pattern): bool
    {
        if ($ip === $pattern) {
            return true;
        }

        try {
            return IpUtils::checkIp($ip, $pattern);
        } catch (Throwable) {
            return false;
        }
    }
}
