<?php

namespace App\Providers;

use App\Enums\Portal;
use App\Models\CreatorApplication;
use App\Models\NewsletterSubscription;
use App\Models\OnboardingRequest;
use App\Models\StrategyCall;
use App\Models\User;
use App\Models\VisitorTraffic;
use App\Support\DashboardCache;
use App\Support\PerformanceTrace;
use App\View\TracedBladeEngine;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Engines\EngineResolver;
use Laravel\Passkeys\Passkeys;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The portal owns the password, membership and MFA stages of sign-in.
        if (class_exists(Passkeys::class)) {
            Passkeys::ignoreRoutes();
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('performance.trace_requests')) {
            DB::listen(PerformanceTrace::recordQuery(...));
            $this->callAfterResolving('view.engine.resolver', function (EngineResolver $resolver): void {
                $resolver->register('blade', function (): TracedBladeEngine {
                    $engine = new TracedBladeEngine($this->app['blade.compiler'], $this->app['files']);
                    $this->app->terminating($engine->forgetCompiledOrNotExpired(...));

                    return $engine;
                });
            });
        }

        Gate::define('access-finance', static fn (User $user): bool => $user->isActive() && ($user->isAdmin()
            || ($user->hasRole(User::ROLE_STAFF) && $user->hasPage('finance'))));

        Gate::define('view-staff-invoices', static fn (User $user): bool => $user->isActive()
            && $user->staffRole() !== null
            && ($user->isAdmin() || $user->hasPage('invoices')));

        Gate::define('manage-invoice-templates', static fn (User $user): bool => $user->can('view-staff-invoices')
            && ($user->isAdmin() || $user->can('edit-invoice-templates')));

        Gate::define('manage-invoice-drafts', static fn (User $user): bool => $user->can('view-staff-invoices')
            && ($user->isAdmin() || $user->can('edit-invoice-drafts')));

        Gate::define('view-work', static fn (User $user): bool => $user->isActive() && ($user->isAdmin() || ($user->hasRole(User::ROLE_STAFF) && $user->hasPage('projects'))));

        Gate::define('create-work', static fn (User $user): bool => $user->can('view-work')
            && ($user->isAdmin() || $user->hasPage('create-work')));

        Gate::define('approve-any-task-review', static fn (User $user): bool => $user->can('view-work') && $user->isAdmin());

        Gate::define('manage-general-settings', static fn (User $user): bool => $user->isActive() && $user->isAdmin());

        Gate::define('access-god-settings', static fn (User $user): bool => $user->isActive() && $user->isAdmin());

        Gate::define('manage-god-settings', static fn (User $user): bool => $user->can('access-god-settings'));

        foreach ([
            StrategyCall::class,
            CreatorApplication::class,
            NewsletterSubscription::class,
            VisitorTraffic::class,
            OnboardingRequest::class,
            User::class,
        ] as $modelClass) {
            $modelClass::saved(static fn () => DashboardCache::invalidate());
            $modelClass::deleted(static fn () => DashboardCache::invalidate());
        }

        $forceHttps = app()->isProduction() || config('app.force_https', false);
        if ($forceHttps) {
            URL::forceScheme('https');
        }

        ResetPassword::createUrlUsing(static function (User $user, #[\SensitiveParameter] string $token) use ($forceHttps): string {
            $parameters = ['token' => $token, 'email' => $user->getEmailForPasswordReset()];
            $slug = request()->input('portal');
            if (is_string($slug) && Portal::tryFrom($slug)) {
                $parameters['portal'] = $slug;
            }

            $origin = rtrim(config('app.url'), '/');
            if ($forceHttps && str_starts_with($origin, 'http://')) {
                $origin = 'https://'.substr($origin, 7);
            }

            return $origin.route('password.reset', $parameters, false);
        });
    }
}
