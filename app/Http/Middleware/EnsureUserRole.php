<?php

namespace App\Http\Middleware;

use App\Enums\Portal;
use App\Services\MultiFactorSession;
use App\Services\PortalSession;
use App\Support\PerformanceTrace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserRole
{
    public function __construct(private readonly PortalSession $sessions) {}

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  ...$roles
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        $denied = PerformanceTrace::measure('auth.authorize', fn () => $this->authorize($request, $roles));
        if ($denied !== null) {
            return $denied;
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function authorize(Request $request, array $roles): ?Response
    {
        $portal = Portal::forRequest($request);
        $login = $portal->routeName('login');

        $user = $request->user() ?? $this->sessions->restore($request, $portal);
        if (! $user || ! $this->sessions->permitsPortal($request, $portal)) {
            if ($request->expectsJson()) {
                return $this->unauthenticated($login, 'Unauthenticated.');
            }
            return redirect()->guest(route($login))->with('error', 'Please sign in to access this workspace.');
        }

        if (!$user->isActive()) {
            $this->sessions->end($request);
            if ($request->expectsJson()) {
                return $this->unauthenticated($login, 'Unauthenticated.');
            }
            return redirect()->route($login)->with('error', 'Your account is unavailable. Please contact your administrator.');
        }

        $mfa = app(MultiFactorSession::class);
        if ($mfa->hasEnrollment($user) && ! $mfa->isVerified($request, $user)) {
            $this->sessions->end($request);

            if ($request->expectsJson()) {
                return $this->unauthenticated($login, 'Sign in again to complete verification.');
            }

            return redirect()->guest(route($login))->with('error', 'Sign in again to complete verification.');
        }

        if ($this->sessions->state($request, $user) === null) {
            $this->sessions->end($request);

            if ($request->expectsJson()) {
                return $this->unauthenticated($login, 'Sign in again to continue.');
            }

            return redirect()->guest(route($login))->with('error', 'Your session ended. Sign in again to continue.');
        }

        if (!$user->hasRole($roles ?: $portal->roles())) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthorized action for your role.'], 403);
            }
            abort(403, 'You do not have permission to access this workspace.');
        }

        if ($portal === Portal::Admin && ! $user->isAdmin() && ! \App\Support\PageAccess::staffAllowed($user, $request->route()?->getName())) {
            abort(403, 'This page is not included in your staff access.');
        }

        // Browser navigations and form submissions initiated by the user count as activity.
        if ($request->header('Sec-Fetch-Mode') === 'navigate' && $request->header('Sec-Fetch-User') === '?1') {
            $this->sessions->state($request, $user, activity: true);
        }

        return null;
    }

    private function unauthenticated(string $login, string $message): Response
    {
        return response()->json(['message' => $message, 'sign_in' => route($login)], 401)
            ->header('Cache-Control', 'no-store, private');
    }
}
