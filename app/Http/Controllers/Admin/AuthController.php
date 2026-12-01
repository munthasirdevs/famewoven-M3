<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Enums\Portal;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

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

    /**
     * Display the dark-themed Admin sign-up view.
     */
    public function showRegister()
    {
        if (Auth::check()) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.register');
    }

    /**
     * Handle new user registration with role assignment.
     */
    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        // First user created becomes super_admin if none exists, otherwise default to editor
        $isFirstUser = User::count() === 0;
        $role = $isFirstUser ? User::ROLE_SUPER_ADMIN : User::ROLE_EDITOR;

        $user = DB::transaction(fn () => User::create([
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
            'password' => Hash::make($validated['password']),
            'role' => $role,
            'status' => AccountStatus::Active->value,
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]));

        Auth::login($user);
        $request->session()->regenerate();

        ActivityLogger::log(
            'auth.register',
            "New admin account registered: {$user->name} with role {$user->role}",
            ['role' => $user->role, 'email' => $user->email],
            $user
        );

        return redirect()->route('admin.dashboard')->with('success', "Account created successfully. Welcome to Famewoven Admin, {$user->name}!");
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
