<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Portal;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function showLogin(Request $request)
    {
        $portal = Portal::forRequest($request);
        $user = $request->user();

        if ($user && $user->isActive() && $user->hasRole($portal->roles())) {
            return redirect()->route($portal->homeRoute());
        }

        return view('admin.auth.login', ['portal' => $portal->viewData()]);
    }

    public function showPortal(Request $request)
    {
        return view('portals.home', ['portal' => Portal::forRequest($request)->viewData()]);
    }

    public function login(Request $request)
    {
        $portal = Portal::forRequest($request);
        $credentials = $request->validate([
            'email' => 'required|email|max:255',
            'password' => 'required|string|max:1024',
        ]);

        $remember = $portal === Portal::Admin && $request->boolean('remember');
        $allowsPortal = fn (User $user): bool => $user->isActive() && $user->hasRole($portal->roles());

        if (Auth::attemptWhen($credentials, $allowsPortal, $remember)) {
            $user = Auth::user();

            $user->update([
                'last_login_at' => now(),
                'last_login_ip' => $request->ip(),
            ]);

            $request->session()->regenerate();

            ActivityLogger::log(
                'auth.login',
                'User authenticated successfully',
                ['portal' => $portal->value, 'role' => $portal === Portal::Admin ? $user->staffRole() : $portal->roles()[0]],
                $user
            );

            $destination = $request->session()->pull('url.intended');
            $portalUrl = url($portal->value);
            if (! is_string($destination) || ($destination !== $portalUrl && ! str_starts_with($destination, $portalUrl.'/'))) {
                $destination = route($portal->homeRoute());
            }

            return redirect()->to($destination)->with('success', "Welcome back, {$user->name}.");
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
}
