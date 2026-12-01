<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Portal;
use App\Exceptions\LoginRestricted;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\LoginThrottle;
use App\Services\MultiFactorSession;
use App\Services\PortalSignIn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Throwable;

class AuthController extends Controller
{
    public function showLogin(Request $request, MultiFactorSession $state)
    {
        $portal = Portal::forRequest($request);
        $user = $request->user();

        if ($user && $user->isActive() && $user->hasRole($portal->roles())
            && (! $user->requiresMultiFactor() || $state->isVerified($request, $user))) {
            return redirect()->route($portal->homeRoute());
        }

        return view('admin.auth.login', ['portal' => $portal->viewData()]);
    }

    public function showPortal(Request $request)
    {
        return view('portals.home', ['portal' => Portal::forRequest($request)->viewData()]);
    }

    public function login(Request $request, MultiFactorSession $state, PortalSignIn $signIn, LoginThrottle $throttle)
    {
        $portal = Portal::forRequest($request);
        $credentials = $request->validate([
            'email' => 'required|email|max:255',
            'password' => 'required|string|max:1024',
        ]);

        $guard = Auth::guard('web');
        try {
            $validPassword = $throttle->verify($request, $credentials['email'], fn (): bool => $guard->validate($credentials));
        } catch (LoginRestricted $restriction) {
            return $this->retry($request, $portal, 'Sign-in is temporarily restricted. Try again shortly.', 429, $restriction->retryAfter);
        } catch (Throwable $error) {
            $throttle->reportUnavailable($error);

            return $this->retry($request, $portal, 'Sign-in is temporarily unavailable. Try again shortly.', 503, 60);
        }

        if ($validPassword) {
            $user = $guard->getLastAttempted();
            if ($user instanceof User && $user->isActive() && $user->hasRole($portal->roles())) {
                if (config('hashing.rehash_on_login', true)) {
                    $guard->getProvider()->rehashPasswordIfRequired($user, $credentials);
                }

                if ($user->requiresMultiFactor()) {
                    $state->begin($request, $user, $portal, $throttle->origin($request));

                    return redirect()->route('mfa.show');
                }

                $remember = $portal === Portal::Admin && $request->boolean('remember');

                return $signIn->complete($request, $user, $portal, $remember);
            }
        }

        ActivityLogger::log('auth.failed', 'Sign-in attempt rejected', ['portal' => $portal->value]);

        return redirect()->route($portal->routeName('login'))->withErrors([
            'email' => 'These credentials do not match our records or account access is restricted.',
        ])->withInput($request->only('email'));
    }

    public function logout(Request $request)
    {
        if (Auth::check()) {
            $user = Auth::user();
            ActivityLogger::log('auth.logout', "User {$user->name} signed out", ['email' => $user->email], $user);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route(Portal::forRequest($request)->routeName('login'))->with('success', 'You have been signed out.');
    }

    private function retry(Request $request, Portal $portal, string $message, int $status, int $seconds): Response|JsonResponse
    {
        $response = $request->expectsJson()
            ? response()->json(['message' => $message], $status)
            : response()->view('admin.auth.login', ['portal' => $portal->viewData(), 'signInNotice' => $message], $status);

        return $response->header('Retry-After', (string) $seconds)->header('Cache-Control', 'no-store, private');
    }
}
