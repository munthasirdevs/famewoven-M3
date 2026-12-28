<?php

namespace App\Console\Commands;

use App\Models\TemporaryAccessGrant;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CheckExpiredTemporaryAccess extends Command
{
    protected $signature = 'access:check-expired';

    protected $description = 'Enforce temporary access expiry without silent renewal and notify approaching expirations';

    public function handle(): int
    {
        if (! Schema::hasTable('temporary_access_grants')) {
            return self::SUCCESS;
        }

        $revokedCount = 0;
        $notifiedCount = 0;

        // 1. Notify grants approaching expiry within 24 hours (without auto-renewing)
        $approaching = TemporaryAccessGrant::query()
            ->with('user')
            ->whereNull('revoked_at')
            ->whereNull('notified_before_expiry_at')
            ->where('expires_at', '>', now())
            ->where('expires_at', '<=', now()->addHours(24))
            ->get();

        foreach ($approaching as $grant) {
            $grant->notified_before_expiry_at = now();
            $grant->save();
            $notifiedCount++;
            ActivityLogger::log('staff.temporary_access.expiring_soon', "Temporary {$grant->role} access expiring soon for user #{$grant->user_id}.", [
                'grant_id' => $grant->id,
                'user_id' => $grant->user_id,
                'role' => $grant->role,
            ]);
        }

        // 2. Revoke expired temporary grants & re-verify current authority at execution time
        $expired = TemporaryAccessGrant::query()
            ->with('user')
            ->whereNull('revoked_at')
            ->where('expires_at', '<=', now())
            ->get();

        foreach ($expired as $grant) {
            DB::transaction(function () use ($grant, &$revokedCount): void {
                $user = $grant->user;
                $grant->revoked_at = now();
                $grant->revoked_reason = 'expired';
                $grant->save();

                if ($user instanceof User) {
                    $hasOtherActiveSameRole = TemporaryAccessGrant::query()
                        ->where('workspace_id', $grant->workspace_id)
                        ->where('user_id', $user->id)
                        ->where('role', $grant->role)
                        ->whereNull('revoked_at')
                        ->where('expires_at', '>', now())
                        ->exists();

                    if (! $hasOtherActiveSameRole) {
                        $user->memberships()
                            ->where('workspace_id', $grant->workspace_id)
                            ->where('role', $grant->role)
                            ->delete();
                        if ($grant->role === User::ROLE_STAFF) {
                            $user->forceFill(['staff_pages' => null, 'staff_title' => null]);
                        }
                        $user->forceFill(['auth_epoch' => Str::random(48)])->save();
                        $user->unsetRelation('memberships');
                        \App\Models\PortalSessionRecord::query()->where('user_id', $user->id)->delete();
                        if (Schema::hasTable('sessions')) {
                            DB::table('sessions')->where('user_id', $user->id)->delete();
                        }
                    }
                }

                ActivityLogger::log('staff.temporary_access.expired', "Expired temporary {$grant->role} access revoked cleanly for user #{$grant->user_id}.", [
                    'grant_id' => $grant->id,
                    'user_id' => $grant->user_id,
                    'role' => $grant->role,
                ]);
                $revokedCount++;
            });
        }

        $this->info("Temporary access check complete: {$revokedCount} expired grant(s) revoked, {$notifiedCount} approaching notice(s) logged.");

        return self::SUCCESS;
    }
}
