<?php

namespace App\Services;

use App\Enums\Portal;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PortalSession
{
    private const KEY = 'portal_session';

    private const ABSOLUTE_SECONDS = 8 * 60 * 60;

    public function __construct(
        private readonly MultiFactorSession $mfa,
        private readonly PortalSessionRegistry $registry,
    ) {}

    public function start(Request $request, User $user, Portal $portal): void
    {
        $now = now()->timestamp;
        $country = app(IpSecurityService::class)->resolveCountry($request);
        $sessionId = $request->hasSession() ? $request->session()->getId() : null;
        $id = $this->registry->record(
            $user,
            $portal,
            $request->userAgent(),
            $now,
            $now + $this->idleSeconds($user),
            $request->ip(),
            $country,
            $sessionId
        );

        $request->session()->put(self::KEY, [
            'record_id' => $id,
            'user_id' => $user->getKey(),
            'epoch' => (string) $user->auth_epoch,
            'portal' => $portal->value,
            'issued_at' => $now,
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

    public function authenticatedUser(Request $request): ?User
    {
        $user = $request->user();

        if ($user && (! $this->hasCurrentAccess($request, $user) || $this->state($request, $user) === null)) {
            $this->end($request);

            return null;
        }

        return $user;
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

        $absolute = $marker['issued_at'] + self::ABSOLUTE_SECONDS;
        if ($now >= $absolute) {
            return null;
        }

        $record = $this->registry->current($user, $id, $now);
        if ($record === null) {
            return null;
        }

        if (config('security.single_ip_session', true)
            && is_string($record->ip_address)
            && $record->ip_address !== ''
            && is_string($request->ip())
            && $request->ip() !== ''
            && $request->ip() !== $record->ip_address
        ) {
            ActivityLogger::log(
                'auth.session.ip_mismatch',
                "Terminated session for {$user->email} due to IP change ({$record->ip_address} -> {$request->ip()}).",
                ['expected_ip' => $record->ip_address, 'actual_ip' => $request->ip()],
                $user
            );

            return null;
        }

        $idleSeconds = $this->idleSeconds($user);
        $expiry = min($absolute, $record->expires_at, $record->last_activity_at + $idleSeconds);
        if ($now >= $expiry) {
            return null;
        }

        if ($activity && $now > $record->last_activity_at) {
            $expiry = min($absolute, $now + $idleSeconds);
            if (! $this->registry->touch($user, $id, $now, $expiry)) {
                return null;
            }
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
        Auth::logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    public function retireRecord(Request $request): void
    {
        $id = $this->recordId($request);
        if ($id && ($user = $request->user())) {
            $this->registry->end($user, $id);
        }
    }

    private function idleSeconds(User $user): int
    {
        return $user->requiresMultiFactor() ? 15 * 60 : 30 * 60;
    }
}
