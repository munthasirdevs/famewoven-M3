<?php

namespace App\Services;

use App\Enums\Portal;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

class PortalSignIn
{
    public function __construct(
        private readonly LoginThrottle $throttle,
        private readonly PortalSession $sessions,
    ) {}

    public function complete(
        Request $request,
        User $user,
        Portal $portal,
        bool $verified = false,
    ): RedirectResponse {
        abort_unless($user->isActive() && $user->hasRole($portal->roles()), 403);
        abort_if($user->requiresMultiFactor() && ! $verified, 403);

        try {
            $this->throttle->completedSignIn($request, $user->email);
        } catch (Throwable $error) {
            $this->throttle->reportUnavailable($error);
            abort(503, 'Sign-in is temporarily unavailable. Try again shortly.', ['Retry-After' => '60']);
        }

        $this->sessions->retireRecord($request);
        Auth::login($user);
        $request->session()->regenerate();
        $this->sessions->start($request, $user, $portal);
        $request->session()->forget('mfa');
        if ($verified) {
            $request->session()->put('mfa.verified', [
                'user_id' => $user->getKey(),
                'password_fingerprint' => MultiFactorSession::passwordFingerprint($user),
            ]);
        }

        $user->update(['last_login_at' => now(), 'last_login_ip' => $request->ip()]);
        ActivityLogger::log('auth.login', 'User authenticated successfully', [
            'portal' => $portal->value,
            'role' => $portal === Portal::Admin ? $user->staffRole() : $portal->roles()[0],
            'mfa' => $verified,
        ], $user);

        $destination = $request->session()->pull('url.intended');
        $portalUrl = url($portal->value);
        if (! is_string($destination) || ($destination !== $portalUrl && ! str_starts_with($destination, $portalUrl.'/'))) {
            $destination = route($portal->homeRoute());
        }

        return redirect()->to($destination)->with('success', "Welcome back, {$user->name}.");
    }
}
