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

    public function __construct(private readonly MultiFactorSession $mfa) {}

    public function start(Request $request, User $user, Portal $portal): void
    {
        $now = now()->timestamp;

        $request->session()->put(self::KEY, [
            'user_id' => $user->getKey(),
            'epoch' => (string) $user->auth_epoch,
            'portal' => $portal->value,
            'issued_at' => $now,
            'last_activity_at' => $now,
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
            && (! $user->requiresMultiFactor() || $this->mfa->isVerified($request, $user));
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

    /** @return array{expires_at: int, absolute_expires_at: int, server_time: int, csrf_token: string, user_id: int, session_version: string}|null */
    public function state(Request $request, User $user, bool $activity = false): ?array
    {
        $session = $request->session();
        $marker = $session->get(self::KEY);
        $now = now()->timestamp;

        if (! is_array($marker) || ($marker['user_id'] ?? null) !== $user->getKey()
            || ($marker['epoch'] ?? null) !== (string) $user->auth_epoch
            || ! is_int($marker['issued_at'] ?? null) || ! is_int($marker['last_activity_at'] ?? null)
            || Auth::viaRemember()) {
            return null;
        }

        $idleSeconds = $user->requiresMultiFactor() ? 15 * 60 : 30 * 60;
        $absolute = $marker['issued_at'] + self::ABSOLUTE_SECONDS;
        $idle = $marker['last_activity_at'] + $idleSeconds;

        if ($now >= min($absolute, $idle)) {
            return null;
        }

        if ($activity && $now > $marker['last_activity_at']) {
            $session->put(self::KEY.'.last_activity_at', $now);
            $idle = $now + $idleSeconds;
        }

        return [
            'expires_at' => min($absolute, $idle),
            'absolute_expires_at' => $absolute,
            'server_time' => $now,
            'csrf_token' => $session->token(),
            'user_id' => $user->getKey(),
            'session_version' => (string) $user->auth_epoch,
        ];
    }

    public function end(Request $request): void
    {
        Auth::logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
