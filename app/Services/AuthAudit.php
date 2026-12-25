<?php

namespace App\Services;

use App\Enums\Portal;
use App\Models\ActivityLog;
use App\Models\User;

class AuthAudit
{
    public static function signIn(Portal $portal, User $user, bool $mfa, bool $remembered = false, bool $google = false): void
    {
        self::write('auth.login', 'User authenticated successfully', $user, [
            'portal' => $portal->value,
            'role' => $portal === Portal::Admin ? $user->staffRole() : $portal->roles()[0],
            'mfa' => $mfa,
            ...($google ? ['provider' => 'google'] : []),
            ...($remembered ? ['remembered' => true] : []),
        ]);
    }

    public static function failedSignIn(Portal $portal): void
    {
        self::write('auth.failed', 'Sign-in attempt rejected', properties: ['portal' => $portal->value]);
    }

    public static function failedMfa(Portal $portal, User $user): void
    {
        self::write('auth.failed', 'Sign-in rejected during multifactor verification', $user, [
            'portal' => $portal->value,
            'stage' => 'mfa',
        ]);
    }

    public static function signOut(Portal $portal, User $user): void
    {
        self::write('auth.logout', 'User signed out', $user, ['portal' => $portal->value]);
    }

    public static function securityChange(User $user, string $description): void
    {
        self::write('auth.security.changed', $description, $user);
    }

    public static function passkeyEnrolled(User $user, int $methodId): void
    {
        self::write('auth.mfa.enrolled', 'Passkey enrollment verified', $user, ['method_id' => $methodId]);
    }

    public static function mfaRecovery(User $user): void
    {
        self::write('auth.mfa.recovered', 'A single-use account recovery code was used', $user);
    }

    public static function passwordReset(User $user): void
    {
        self::write('auth.password_reset', 'Verified password recovery completed', $user);
    }

    public static function passwordChanged(User $user): void
    {
        self::write('admin.password_update', 'Account password changed', $user);
    }

    public static function sessionsEnded(User $user, bool $all): void
    {
        self::write($all ? 'auth.sessions.ended_all' : 'auth.sessions.ended_one',
            $all ? 'All account sessions were ended' : 'Another session was ended', $user);
    }

    public static function restriction(string $scope, int $seconds, ?Portal $portal = null, ?User $user = null): void
    {
        $description = match ($scope) {
            'password_account_origin' => 'Repeated password failures from one source restricted sign-in for an account',
            'password_unfamiliar_origin' => 'Password failures from multiple sources restricted unfamiliar sign-ins for an account',
            'password_origin' => 'A source reached the password sign-in request limit',
            'password_recovery_account' => 'An account reached the password recovery request limit',
            'password_recovery_origin' => 'A source reached the password recovery request limit',
        };
        $properties = ['scope' => $scope, 'duration_seconds' => $seconds];
        if ($portal !== null) {
            $properties['portal'] = $portal->value;
        }

        self::write('auth.restricted', $description, $user, $properties);
    }

    private static function write(string $event, string $description, ?User $user = null, ?array $properties = null): void
    {
        ActivityLog::create([
            'user_id' => $user?->getKey(),
            'event' => $event,
            'description' => $description,
            'properties' => $properties,
            'created_at' => now(),
        ]);
    }
}
