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
    public function record(User $user, Portal $portal, ?string $userAgent, int $now, int $expiresAt): string
    {
        return $user->getConnection()->transaction(function () use ($user, $portal, $userAgent, $now, $expiresAt): string {
            $current = $this->lockCurrentUser($user);
            $record = $this->records($current)->create([
                'id' => (string) Str::uuid(),
                'user_id' => $current->getKey(),
                'auth_epoch' => $current->auth_epoch,
                'portal' => $portal->value,
                'device_description' => $this->deviceDescription($userAgent),
                'last_activity_at' => $now,
                'expires_at' => $expiresAt,
            ]);

            return $record->getKey();
        });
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

    public function touch(User $user, string $id, int $now, int $expiresAt): bool
    {
        $session = $this->activeRecords($user, $now)->whereKey($this->validId($id));
        $updated = (clone $session)->where('last_activity_at', '<', $now)->update([
            'last_activity_at' => $now,
            'expires_at' => $expiresAt,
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
