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
        private readonly MultiFactorSession $mfa,
        private readonly IpSecurityService $ipSecurity,
    ) {}

    public function complete(
        Request $request,
        User $user,
        Portal $portal,
        bool $verified = false,
        bool $remember = false,
    ): RedirectResponse {
        abort_unless($user->isActive() && $user->hasRole($portal->roles()), 403);
        abort_if($user->requiresMultiFactor() && $this->mfa->hasEnrollment($user) && ! $verified, 403);

        $ip = IpSecurityService::normalizeIp($request->ip());
        abort_unless($ip && $this->ipSecurity->isAllowedLoginIpForUser($user, $ip)
            && ($portal !== Portal::Admin || $request->is('admin/*') || $this->ipSecurity->isAllowedForAdmin($ip)), 403);

        try {
            $this->throttle->completedSignIn($request, $user->email);
        } catch (Throwable $error) {
            $this->throttle->reportUnavailable($error);
            abort(503, 'Sign-in is temporarily unavailable. Try again shortly.', ['Retry-After' => '60']);
        }

        $this->sessions->retireRecord($request);
        Auth::login($user);
        $request->session()->regenerate();
        $this->sessions->start($request, $user, $portal, $remember, $verified);
        $request->session()->forget('mfa');
        if ($verified) {
            $this->mfa->markVerified($request, $user);
        }

        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();
        AuthAudit::signIn($portal, $user, $verified);
        $this->ipSecurity->recordAttempt(
            $request,
            $portal,
            (string) $user->email,
            \App\Models\LoginAttempt::STATUS_SUCCESS,
            $user
        );

        $destination = $request->session()->pull('url.intended');
        $portalUrl = url($portal->value);
        if (! is_string($destination) || ($destination !== $portalUrl && ! str_starts_with($destination, $portalUrl.'/'))) {
            $destination = route($portal->homeRoute());
        }

        return redirect()->to($destination)->with('success', "Welcome back, {$user->name}.");
    }
}
