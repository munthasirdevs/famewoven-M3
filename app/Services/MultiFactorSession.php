<?php

namespace App\Services;

use App\Enums\Portal;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MultiFactorSession
{
    public function begin(Request $request, User $user, Portal $portal, ?string $passwordOrigin, bool $remember = false): void
    {
        if (Auth::check()) {
            Auth::logout();
        }

        $request->session()->regenerate(true);
        $request->session()->forget(['mfa', 'portal_session', 'google', 'security_change']);
        $request->session()->put('mfa.pending', [
            'user_id' => $user->getKey(),
            'portal' => $portal->value,
            'expires_at' => now()->addMinutes(10)->timestamp,
            'password_fingerprint' => self::passwordFingerprint($user),
            'email_fingerprint' => hash('sha256', $user->email),
            'auth_epoch' => (string) $user->auth_epoch,
            'password_origin' => $passwordOrigin,
            'provider' => $passwordOrigin === null ? 'google' : 'password',
            'ip_address' => IpSecurityService::normalizeIp($request->ip()),
            'remember' => $remember,
        ]);
    }

    public function portal(Request $request): Portal
    {
        $value = $request->session()->get('mfa.pending.portal');

        return (is_string($value) ? Portal::tryFrom($value) : null) ?? Portal::Admin;
    }

    public function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get('mfa.pending');
        if (! is_array($pending) || ($pending['expires_at'] ?? 0) <= now()->timestamp || empty($pending['user_id'])
            || ! isset($pending['ip_address']) || $pending['ip_address'] !== IpSecurityService::normalizeIp($request->ip())) {
            return null;
        }

        $user = User::query()->find($pending['user_id']);
        if (! $user?->isActive() || ! $this->hasEnrollment($user)
            || (($pending['provider'] ?? null) === 'google' && (! GoogleIdentity::enabled() || ! $user->google_subject_hash))
            || ! $user->hasRole($this->portal($request)->roles())
            || ($pending['auth_epoch'] ?? null) !== (string) $user->auth_epoch
            || ($pending['email_fingerprint'] ?? null) !== hash('sha256', $user->email)
            || ! $this->hasMatchingPassword($pending, $user)) {
            return null;
        }

        return $user;
    }

    public function markVerified(Request $request, User $user): void
    {
        $request->session()->put('mfa.verified', [
            'user_id' => $user->getKey(),
            'password_fingerprint' => self::passwordFingerprint($user),
        ]);
    }

    public function isVerified(Request $request, User $user): bool
    {
        $proof = $request->session()->get('mfa.verified');

        return is_array($proof) && ($proof['user_id'] ?? null) === $user->getKey()
            && $this->hasMatchingPassword($proof, $user);
    }

    public function hasEnrollment(User $user): bool
    {
        return $this->hasAuthenticator($user) || $this->hasPasskey($user);
    }

    public function hasAuthenticator(User $user): bool
    {
        return $user->getRawOriginal('authenticator_secret') !== null;
    }

    public function hasPasskey(User $user): bool
    {
        return $user->securityMethods()->where('type', 'passkey')->whereNull('revoked_at')
            ->whereNotNull('credential_record')->whereNotNull('verified_at')->exists();
    }

    public static function passwordFingerprint(User $user): string
    {
        return hash('sha256', $user->getAuthPassword());
    }

    private function hasMatchingPassword(array $state, User $user): bool
    {
        $fingerprint = $state['password_fingerprint'] ?? null;

        return is_string($fingerprint) && hash_equals(self::passwordFingerprint($user), $fingerprint);
    }
}
