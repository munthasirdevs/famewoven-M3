<?php

namespace App\Http\Middleware;

use App\Enums\Portal;
use App\Services\MultiFactorSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserRole
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  ...$roles
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        $portal = Portal::forRequest($request);
        $login = $portal->routeName('login');

        if (!Auth::check()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
            return redirect()->guest(route($login))->with('error', 'Please sign in to access this workspace.');
        }

        $user = Auth::user();

        if (!$user->isActive()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
            return redirect()->route($login)->with('error', 'Your account is unavailable. Please contact your administrator.');
        }

        if ($user->requiresMultiFactor() && ! app(MultiFactorSession::class)->isVerified($request, $user)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Sign in again to complete verification.'], 401);
            }

            return redirect()->guest(route($login))->with('error', 'Sign in again to complete verification.');
        }

        if (!$user->hasRole($roles ?: $portal->roles())) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthorized action for your role.'], 403);
            }
            abort(403, 'You do not have permission to access this workspace.');
        }

        return $next($request);
    }
}
