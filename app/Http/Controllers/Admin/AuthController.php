<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OnboardingStatus;
use App\Enums\Portal;
use App\Exceptions\LoginRestricted;
use App\Http\Controllers\Controller;
use App\Models\OnboardingRequest;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AuthAudit;
use App\Services\LoginThrottle;
use App\Services\MultiFactorSession;
use App\Services\PortalSession;
use App\Services\PortalSignIn;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

class AuthController extends Controller
{
    public function showLogin(Request $request, PortalSession $sessions)
    {
        $portal = Portal::forRequest($request);
        if ($sessions->authenticatedUser($request, $portal)?->hasRole($portal->roles())) {
            return redirect()->route($portal->homeRoute());
        }

        return view('admin.auth.login', ['portal' => $portal->viewData()]);
    }

    public function showPortal(Request $request)
    {
        $portal = Portal::forRequest($request);
        $status = $request->query('status');
        $accessStatus = is_string($status) ? OnboardingStatus::tryFrom($status) : null;

        try {
            $accessRequests = OnboardingRequest::query()
                ->where('workspace_id', Workspace::defaultId())
                ->where('user_id', $request->user()->getKey())
                ->where('purpose', $portal->value)
                ->whereIn('role', $portal->roles())
                ->whereNotNull('verified_at')
                ->when($accessStatus, fn ($query, OnboardingStatus $status) => $query->where('status', $status->value))
                ->latest('verified_at')
                ->latest('id')
                ->limit(5)
                ->get(['status', 'verified_at', 'reviewed_at']);
        } catch (QueryException $error) {
            Log::warning('Dashboard data source unavailable.', [
                'source' => 'portal-access-requests',
                'failure_type' => $error::class,
            ]);
            $accessRequests = null;
        }

        return view('portals.home', [
            'portal' => $portal->viewData(),
            'accessRequests' => $accessRequests,
            'accessStatus' => $accessStatus,
        ]);
    }

    public function login(Request $request, MultiFactorSession $state, PortalSignIn $signIn, LoginThrottle $throttle, PortalSession $sessions, \App\Services\IpSecurityService $ipSecurity)
    {
        $portal = Portal::forRequest($request);
        $request->validate([
            'email' => 'required|email|max:255',
            'password' => 'required|string|max:1024',
            'remember' => 'sometimes|boolean',
        ]);
        $credentials = $request->only('email', 'password');
        $remember = $request->boolean('remember');

        $guard = Auth::guard('web');
        try {
            $validPassword = $throttle->verify($request, $credentials['email'], fn (): bool => $guard->validate($credentials));
        } catch (LoginRestricted $restriction) {
            $ipSecurity->recordAttempt(
                $request,
                $portal,
                (string) $credentials['email'],
                \App\Models\LoginAttempt::STATUS_BLOCKED,
                failureReason: 'throttled'
            );

            return $this->retry($request, $portal, 'Sign-in is temporarily restricted. Try again shortly.', 429, $restriction->retryAfter);
        } catch (Throwable $error) {
            $throttle->reportUnavailable($error);

            return $this->retry($request, $portal, 'Sign-in is temporarily unavailable. Try again shortly.', 503, 60);
        }

        $attemptedUser = $guard->getLastAttempted();

        if ($validPassword) {
            $user = $attemptedUser;
            if ($user instanceof User && $user->isActive() && $user->hasRole($portal->roles())) {
                if (! $ipSecurity->isAllowedLoginIpForUser($user, (string) $request->ip())) {
                    $ipSecurity->recordAttempt(
                        $request,
                        $portal,
                        (string) $credentials['email'],
                        \App\Models\LoginAttempt::STATUS_BLOCKED,
                        $user,
                        'one_ip_mismatch'
                    );
                    AuthAudit::failedSignIn($portal);

                    return redirect()->route($portal->routeName('login'))->withErrors([
                        'email' => 'Sign-in for this account is locked to a different IP address.',
                    ])->withInput($request->only('email', 'remember'));
                }

                if (config('hashing.rehash_on_login', true)) {
                    $guard->getProvider()->rehashPasswordIfRequired($user, $credentials);
                }

                if ($user->requiresMultiFactor() && $state->hasEnrollment($user)) {
                    $sessions->retireRecord($request);
                    $sessions->clearRememberCookie($request);
                    $state->begin($request, $user, $portal, $throttle->origin($request), $remember);
                    $ipSecurity->recordAttempt(
                        $request,
                        $portal,
                        (string) $credentials['email'],
                        \App\Models\LoginAttempt::STATUS_MFA_PENDING,
                        $user
                    );

                    return redirect()->route('mfa.show');
                }

                return $signIn->complete($request, $user, $portal, remember: $remember);
            }
        }

        $failureReason = match (true) {
            ! $validPassword => 'invalid_credentials',
            ! ($attemptedUser instanceof User) => 'unknown_account',
            ! $attemptedUser->isActive() => 'inactive_account',
            default => 'role_mismatch',
        };

        $ipSecurity->recordAttempt(
            $request,
            $portal,
            (string) $credentials['email'],
            \App\Models\LoginAttempt::STATUS_FAILURE,
            $attemptedUser instanceof User ? $attemptedUser : null,
            $failureReason
        );

        AuthAudit::failedSignIn($portal);

        return redirect()->route($portal->routeName('login'))->withErrors([
            'email' => 'These credentials do not match our records or account access is restricted.',
        ])->withInput($request->only('email', 'remember'));
    }

    public function logout(Request $request, PortalSession $sessions)
    {
        $portal = Portal::forRequest($request);
        if (Auth::check()) {
            AuthAudit::signOut($portal, Auth::user());
        }

        $sessions->end($request);

        return redirect()->route($portal->routeName('login'))->with('success', 'You have been signed out.');
    }

    private function retry(Request $request, Portal $portal, string $message, int $status, int $seconds): Response|JsonResponse
    {
        $response = $request->expectsJson()
            ? response()->json(['message' => $message], $status)
            : response()->view('admin.auth.login', ['portal' => $portal->viewData(), 'signInNotice' => $message], $status);

        return $response->header('Retry-After', (string) $seconds)->header('Cache-Control', 'no-store, private');
    }
}
