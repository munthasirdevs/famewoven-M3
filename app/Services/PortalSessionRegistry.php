<?php

namespace App\Services;

use App\Enums\Portal;
use App\Models\PortalSessionRecord;
use App\Models\User;
use App\Models\VisitorTraffic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class PortalSessionRegistry
{
    public function record(
        User $user,
        Portal $portal,
        ?string $userAgent,
        int $now,
        int $expiresAt,
        ?string $ipAddress = null,
        ?string $country = null,
        ?string $currentSessionId = null,
        #[\SensitiveParameter] ?string $rememberToken = null,
        bool $mfaVerified = false,
    ): string {
        $meta = $this->deviceMetadata($userAgent);
        $cleanIp = $ipAddress !== null && trim($ipAddress) !== ''
            ? Str::limit(trim($ipAddress), 45, '')
            : null;
        $cleanCountry = $country !== null && trim($country) !== ''
            ? Str::limit(trim($country), 80, '')
            : null;

        [$recordId, $replacedCount] = $user->getConnection()->transaction(function () use (
            $user,
            $portal,
            $userAgent,
            $now,
            $expiresAt,
            $meta,
            $cleanIp,
            $cleanCountry,
            $currentSessionId,
            $rememberToken,
            $mfaVerified,
        ): array {
            $current = $this->lockCurrentUser($user);
            $records = $this->records($current);
            $singleDevice = config('security.single_device_login', true);

            if (! $singleDevice) {
                $records->where(fn (Builder $query) => $query->whereNull('ip_address')->orWhere('ip_address', '!=', $cleanIp));
            }

            $replacedCount = (clone $records)->where('expires_at', '>', $now)->count();
            $records->delete();

            if ($singleDevice && \Illuminate\Support\Facades\Schema::hasTable('sessions')) {
                \Illuminate\Support\Facades\DB::table('sessions')
                    ->where('user_id', $current->getKey())
                    ->when(
                        $currentSessionId !== null && $currentSessionId !== '',
                        static fn ($q) => $q->where('id', '!=', $currentSessionId)
                    )
                    ->delete();
            }

            $record = $this->records($current)->create([
                'id' => (string) Str::uuid(),
                'user_id' => $current->getKey(),
                'auth_epoch' => $current->auth_epoch,
                'portal' => $portal->value,
                'device_description' => $this->deviceDescription($userAgent),
                'ip_address' => $cleanIp,
                'device_name' => $meta['device_name'],
                'browser' => $meta['browser'],
                'os' => $meta['os'],
                'country' => $cleanCountry,
                'created_at' => $now,
                'last_activity_at' => $now,
                'expires_at' => $expiresAt,
                'remember_token_hash' => $rememberToken === null ? null : $this->rememberTokenHash($current, $rememberToken),
                'mfa_verified' => $mfaVerified,
            ]);

            return [$record->getKey(), $replacedCount];
        });

        if ($replacedCount > 0) {
            ActivityLogger::log(
                'auth.session.replaced',
                "Replaced {$replacedCount} previous active session(s) for {$user->email} under the sign-in policy.",
                [
                    'portal' => $portal->value,
                    'replaced_count' => $replacedCount,
                    'ip_address' => $cleanIp,
                    'device_name' => $meta['device_name'],
                    'browser' => $meta['browser'],
                    'os' => $meta['os'],
                ],
                $user
            );
        }

        return $recordId;
    }

    /**
     * @return array{device_name: string, browser: string, os: string}
     */
    public function deviceMetadata(?string $userAgent): array
    {
        $deviceType = \App\Models\VisitorTraffic::detectDeviceType($userAgent);

        return [
            'device_name' => $deviceType === 'unknown' ? 'Desktop / Unknown' : ucfirst($deviceType),
            'browser' => \App\Models\VisitorTraffic::detectBrowser($userAgent),
            'os' => \App\Models\VisitorTraffic::detectOs($userAgent),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function sessionsForUser(User $user): array
    {
        $now = now()->timestamp;

        return PortalSessionRecord::query()
            ->where('user_id', $user->getKey())
            ->where('auth_epoch', $user->auth_epoch)
            ->where('expires_at', '>', $now)
            ->orderByDesc('last_activity_at')
            ->get()
            ->map(static function (PortalSessionRecord $record): array {
                $parts = explode(' · ', (string) $record->device_description);

                return [
                    'id' => $record->getKey(),
                    'portal' => $record->portal,
                    'device_description' => $record->device_description,
                    'device_name' => $record->device_name ?: 'Desktop / Unknown',
                    'browser' => $record->browser ?: ($parts[0] ?? 'Unknown browser'),
                    'os' => $record->os ?: ($parts[1] ?? 'Unknown OS'),
                    'ip_address' => $record->ip_address,
                    'masked_ip' => IpSecurityService::maskIp($record->ip_address),
                    'country' => $record->country,
                    'login_at' => $record->created_at ?? $record->last_activity_at,
                    'last_activity_at' => $record->last_activity_at,
                    'expires_at' => $record->expires_at,
                ];
            })
            ->all();
    }

    public function revokeForUserByAdmin(User $target, string $sessionRecordId, User $actor): bool
    {
        $record = PortalSessionRecord::query()
            ->where('id', $sessionRecordId)
            ->where('user_id', $target->getKey())
            ->first();

        if (! $record) {
            return false;
        }

        $target->getConnection()->transaction(function () use ($target, $record): void {
            $locked = $this->lockCurrentUser($target);
            $remaining = $this->records($locked)
                ->where('id', '!=', $record->getKey())
                ->where('expires_at', '>', now()->timestamp)
                ->count();

            $record->delete();

            // Single-device or no remaining active records -> wipe DB sessions and rotate auth_epoch for instant logout across all session drivers.
            if ($remaining === 0) {
                if (\Illuminate\Support\Facades\Schema::hasTable('sessions')) {
                    \Illuminate\Support\Facades\DB::table('sessions')
                        ->where('user_id', $locked->getKey())
                        ->delete();
                }
                $locked->forceFill(['auth_epoch' => Str::random(48)])->save();
                $target->auth_epoch = $locked->auth_epoch;
            }
        });

        ActivityLogger::log(
            'staff.session.terminated',
            "Administrator {$actor->email} terminated an active session for {$target->email}.",
            [
                'target_user_id' => $target->getKey(),
                'session_record_id' => $sessionRecordId,
                'portal' => $record->portal,
                'target_ip' => $record->ip_address,
            ],
            $actor
        );

        return true;
    }

    /** @return Collection<int, PortalSessionRecord> */
    public function active(User $user, int $now): Collection
    {
        return $this->activeRecords($user, $now)->orderByDesc('last_activity_at')->orderBy('id')->get();
    }

    public function current(User $user, string $id, int $now): ?PortalSessionRecord
    {
        return $this->activeRecords($user, $now)->whereKey($this->validId($id))->first();
    }

    public function remembered(?string $cookie, int $now): ?PortalSessionRecord
    {
        if ($cookie === null) {
            return null;
        }

        [$id, $token] = array_pad(explode('.', $cookie, 2), 2, '');
        if (! Str::isUuid($id) || preg_match('/\A[A-Za-z0-9]{64}\z/', $token) !== 1) {
            return null;
        }

        $record = PortalSessionRecord::query()->with('user')->whereKey($id)
            ->whereNotNull('remember_token_hash')->where('expires_at', '>', $now)->first();
        $user = $record?->user;

        return $user && $user->isActive() && $record->auth_epoch === $user->auth_epoch
            && hash_equals($record->remember_token_hash, $this->rememberTokenHash($user, $token))
            ? $record
            : null;
    }

    public function touch(User $user, string $id, int $now): bool
    {
        $session = $this->activeRecords($user, $now)->whereKey($this->validId($id));
        $updated = (clone $session)->where('last_activity_at', '<', $now)->update([
            'last_activity_at' => $now,
        ]);

        return $updated === 1 || $session->exists();
    }

    public function revoke(User $user, string $id, int $now): bool
    {
        return $user->getConnection()->transaction(function () use ($user, $id, $now): bool {
            if ($this->activeRecords($user, $now)->whereKey($this->validId($id))->delete() !== 1) {
                return false;
            }

            AuthAudit::sessionsEnded($user, all: false);

            return true;
        });
    }

    public function end(User $user, string $id): void
    {
        $this->records($user)->whereKey($this->validId($id))->delete();
    }

    public function revokeAll(User $user): void
    {
        $user->getConnection()->transaction(function () use ($user): void {
            $current = $this->lockCurrentUser($user);
            $current->auth_epoch = Str::random(48);
            $current->save();
            $this->records($current)->delete();
            AuthAudit::sessionsEnded($current, all: true);
        });
    }

    public function purgeExpired(int $now): int
    {
        return PortalSessionRecord::query()->where('expires_at', '<=', $now)->delete();
    }

    private function validId(string $id): ?string
    {
        return Str::isUuid($id) ? $id : null;
    }

    private function rememberTokenHash(User $user, #[\SensitiveParameter] string $token): string
    {
        return hash_hmac('sha256', $user->getAuthPassword(), $token);
    }

    /** @return Builder<PortalSessionRecord> */
    private function records(User $user): Builder
    {
        return PortalSessionRecord::on($user->getConnectionName())->where('user_id', $user->getKey());
    }

    /** @return Builder<PortalSessionRecord> */
    private function activeRecords(User $user, int $now): Builder
    {
        return $this->records($user)
            ->where('auth_epoch', $user->auth_epoch)
            ->where('expires_at', '>', $now)
            ->whereHas('user', fn (Builder $account) => $account->where('auth_epoch', $user->auth_epoch));
    }

    private function lockCurrentUser(User $user): User
    {
        $current = $user->newModelQuery()->lockForUpdate()->findOrFail($user->getKey());
        abort_unless($current->isActive() && $current->auth_epoch === $user->auth_epoch, 403);

        return $current;
    }

    private function deviceDescription(?string $userAgent): string
    {
        if ($userAgent === null || trim($userAgent) === '') {
            return 'Unknown device';
        }

        $device = VisitorTraffic::detectDeviceType($userAgent);
        if ($device === 'bot') {
            return 'Automated browser';
        }

        $browser = VisitorTraffic::detectBrowser($userAgent);
        $system = VisitorTraffic::detectOs($userAgent);
        $system = str_starts_with($system, 'Windows') ? 'Windows' : $system;
        $knownBrowser = ! in_array($browser, ['Other', 'Unknown'], true);
        $knownSystem = ! in_array($system, ['Other', 'Unknown'], true);

        return match (true) {
            $knownBrowser && $knownSystem => "{$browser} on {$system} ({$device})",
            $knownBrowser => "{$browser} ({$device})",
            $knownSystem => "{$system} ({$device})",
            $device === 'mobile' => 'Mobile device',
            $device === 'tablet' => 'Tablet',
            default => 'Unknown device',
        };
    }
}
