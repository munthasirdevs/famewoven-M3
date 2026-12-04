<?php

namespace App\Services;

use App\Enums\Portal;
use App\Models\PortalSessionRecord;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class PortalSession
{
    private const KEY = 'portal_session';

    private const STANDARD_MINUTES = 7 * 24 * 60;

    private const REMEMBER_MINUTES = 30 * 24 * 60;

    private const LEGACY_SECONDS = 8 * 60 * 60;

    public function __construct(
        private readonly MultiFactorSession $mfa,
        private readonly PortalSessionRegistry $registry,
        private readonly IpSecurityService $ipSecurity,
    ) {}

    public function start(Request $request, User $user, Portal $portal, bool $remember = false, bool $mfaVerified = false): void
    {
        $now = now()->timestamp;
        $expiry = $now + ($remember ? self::REMEMBER_MINUTES : self::STANDARD_MINUTES) * 60;
        $token = $remember ? Str::random(64) : null;
        $id = $this->registry->record(
            $user,
            $portal,
            $request->userAgent(),
            $now,
            $expiry,
            IpSecurityService::normalizeIp($request->ip()),
            $this->ipSecurity->resolveCountry($request),
            $request->session()->getId(),
            $token,
            $mfaVerified,
        );

        $this->setMarker($request, $user, $portal, $id, $now, $expiry, $remember);
        if ($token === null) {
            $this->clearRememberCookie($request);
        } else {
            $this->queueRememberCookie($request, "$id.$token", self::REMEMBER_MINUTES);
        }
    }

    public function restore(Request $request, ?Portal $portal = null): ?User
    {
        if (! $request->isMethodSafe() || $request->session()->hasAny([self::KEY, 'mfa.pending'])) {
            return null;
        }

        $cookie = $this->rememberCookie($request);
        if ($cookie === null) {
            return null;
        }

        $now = now()->timestamp;
        $record = $this->registry->remembered($cookie, $now);
        $storedPortal = $record ? Portal::tryFrom($record->portal) : null;
        if ($storedPortal && $portal && $storedPortal !== $portal) {
            return null;
        }

        if (! $record || ! $storedPortal || ! $this->isRecordIpAllowed($request, $record, $record->user)
            || ! $record->user->hasRole($storedPortal->roles())
            || (! $record->mfa_verified && $record->user->requiresMultiFactor() && $this->mfa->hasEnrollment($record->user))
            || ! $this->registry->touch($record->user, $record->getKey(), $now)) {
            $this->clearRememberCookie($request);

            return null;
        }

        $user = $record->user;
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget('mfa');
        if ($record->mfa_verified) {
            $this->mfa->markVerified($request, $user);
        }

        $this->setMarker($request, $user, $storedPortal, $record->getKey(), $record->created_at, $record->expires_at, true);
        AuthAudit::signIn($storedPortal, $user, $record->mfa_verified, remembered: true);

        return $user;
    }

    private function setMarker(Request $request, User $user, Portal $portal, string $id, int $issuedAt, int $expiry, bool $remember): void
    {
        $request->session()->put(self::KEY, [
            'record_id' => $id,
            'user_id' => $user->getKey(),
            'epoch' => (string) $user->auth_epoch,
            'portal' => $portal->value,
            'issued_at' => $issuedAt,
            'expires_at' => $expiry,
            'remembered' => $remember,
        ]);
    }

    public function portal(Request $request): Portal
    {
        $value = $request->session()->get(self::KEY.'.portal');

        return (is_string($value) ? Portal::tryFrom($value) : null) ?? Portal::Admin;
    }

    public function hasCurrentAccess(Request $request, User $user): bool
    {
        return $user->isActive() && $user->hasRole($this->portal($request)->roles())
            && (! $user->requiresMultiFactor() || ! $this->mfa->hasEnrollment($user) || $this->mfa->isVerified($request, $user));
    }

    public function permitsPortal(Request $request, Portal $portal): bool
    {
        return ! $request->session()->get(self::KEY.'.remembered', false) || $this->portal($request) === $portal;
    }

    public function authenticatedUser(Request $request, ?Portal $portal = null): ?User
    {
        $user = $request->user() ?? ($portal ? $this->restore($request, $portal) : null);

        if ($user && (! $this->hasCurrentAccess($request, $user) || $this->state($request, $user) === null)) {
            $this->end($request);

            return null;
        }

        return $portal && ! $this->permitsPortal($request, $portal) ? null : $user;
    }

    public function recordId(Request $request): ?string
    {
        $id = $request->session()->get(self::KEY.'.record_id');

        return is_string($id) ? $id : null;
    }

    /** @return array{expires_at: int, absolute_expires_at: int, server_time: int, csrf_token: string, user_id: int, session_version: string}|null */
    public function state(Request $request, User $user, bool $activity = false): ?array
    {
        $session = $request->session();
        $marker = $session->get(self::KEY);
        $now = now()->timestamp;
        $id = $this->recordId($request);

        if (! $id || ! is_array($marker) || ($marker['user_id'] ?? null) !== $user->getKey()
            || ($marker['epoch'] ?? null) !== (string) $user->auth_epoch
            || ! is_int($marker['issued_at'] ?? null)
            || Auth::viaRemember()) {
            return null;
        }

        $absolute = $marker['expires_at'] ?? ($marker['issued_at'] + self::LEGACY_SECONDS);
        if ($now >= $absolute) {
            return null;
        }

        $record = $this->registry->current($user, $id, $now);
        if ($record === null || $record->portal !== $this->portal($request)->value) {
            return null;
        }

        if (! $this->isRecordIpAllowed($request, $record, $user)) {
            ActivityLogger::log(
                'auth.session.ip_mismatch',
                "Terminated session for {$user->email} due to IP change ({$record->ip_address} -> {$request->ip()}).",
                ['expected_ip' => $record->ip_address, 'actual_ip' => $request->ip()],
                $user
            );

            return null;
        }

        $expiry = min($absolute, $record->expires_at);
        if ($activity && $now > $record->last_activity_at && ! $this->registry->touch($user, $id, $now)) {
            return null;
        }

        return [
            'expires_at' => $expiry,
            'absolute_expires_at' => $absolute,
            'server_time' => $now,
            'csrf_token' => $session->token(),
            'user_id' => $user->getKey(),
            'session_version' => (string) $user->auth_epoch,
        ];
    }

    public function end(Request $request): void
    {
        $this->retireRecord($request);
        $this->clearRememberCookie($request);
        Auth::logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    public function retireRecord(Request $request): void
    {
        $id = $this->recordId($request);
        if ($id && ($user = $request->user())) {
            $this->registry->end($user, $id);

            return;
        }

        $record = $this->registry->remembered($this->rememberCookie($request), now()->timestamp);
        if ($record && $this->isRecordIpAllowed($request, $record, $record->user)) {
            $this->registry->end($record->user, $record->getKey());
        }
    }

    private function isRecordIpAllowed(Request $request, PortalSessionRecord $record, User $user): bool
    {
        $ip = IpSecurityService::normalizeIp($request->ip());

        return $ip !== null && $ip === IpSecurityService::normalizeIp($record->ip_address)
            && $this->ipSecurity->isAllowedLoginIpForUser($user, $ip)
            && ($record->portal !== Portal::Admin->value || $request->is('admin', 'admin/*') || $this->ipSecurity->isAllowedForAdmin($ip));
    }

    private function rememberCookieName(): string
    {
        return config('session.cookie').'-remember';
    }

    private function rememberCookie(Request $request): ?string
    {
        $cookie = $request->cookie($this->rememberCookieName());

        return is_string($cookie) ? $cookie : null;
    }

    public function clearRememberCookie(Request $request): void
    {
        if ($request->cookies->has($this->rememberCookieName())) {
            $this->queueRememberCookie($request, '', -1);
        }
    }

    private function queueRememberCookie(Request $request, #[\SensitiveParameter] string $value, int $minutes): void
    {
        Cookie::queue(Cookie::make(
            $this->rememberCookieName(),
            $value,
            $minutes,
            config('session.path'),
            config('session.domain'),
            $request->secure() || config('session.secure'),
            sameSite: 'lax',
        ));
    }
}
