<?php

namespace App\Providers;

use App\Services\PortalSessionRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class SecurityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('public-forms', function (Request $request) {
            return Limit::perMinute(max(1, (int) config('security.rate_limits.public_forms_per_minute', 10)))
                ->by((string) $request->ip());
        });

        RateLimiter::for('telemetry-events', function (Request $request) {
            return Limit::perMinute(max(10, (int) config('security.rate_limits.telemetry_per_minute', 60)))
                ->by((string) $request->ip());
        });

        RateLimiter::for('admin-reauth', function (Request $request) {
            return Limit::perMinute(max(1, (int) config('security.rate_limits.admin_reauth_per_minute', 6)))
                ->by(($request->user()?->getKey() ?? 'guest').'|'.$request->ip());
        });

        RateLimiter::for('password-update', function (Request $request) {
            return Limit::perMinute(max(1, (int) config('security.rate_limits.password_update_per_minute', 6)))
                ->by(($request->user()?->getKey() ?? 'guest').'|'.$request->ip());
        });

        RateLimiter::for('staff-invite', function (Request $request) {
            return Limit::perMinute(max(1, (int) config('security.rate_limits.staff_invite_per_minute', 15)))
                ->by(($request->user()?->getKey() ?? 'guest').'|'.$request->ip());
        });

        View::composer('portals.security', function ($view): void {
            $user = request()->user();
            if (! $user) {
                $view->with('sessionDetails', []);

                return;
            }

            $details = collect(app(PortalSessionRegistry::class)->sessionsForUser($user))
                ->keyBy('id')
                ->all();

            $view->with('sessionDetails', $details);
        });
    }
}
