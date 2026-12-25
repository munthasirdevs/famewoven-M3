<?php

use App\Http\Middleware\EnforceHttps;
use App\Http\Middleware\EnforceScopedMaintenance;
use App\Http\Middleware\EnsureUserRole;
use App\Http\Middleware\RecordRequestTrace;
use App\Http\Middleware\TrackVisitorTraffic;
use App\Http\Middleware\VerifyPortalRequestForgery;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RecordRequestTrace::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        $middleware->web(
            prepend: [EnforceHttps::class, \App\Http\Middleware\EnforceIpSecurity::class],
            append: [TrackVisitorTraffic::class, EnforceScopedMaintenance::class],
            replace: [PreventRequestForgery::class => VerifyPortalRequestForgery::class],
        );

        $middleware->alias([
            'role' => EnsureUserRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['credential', 'recovery_code', 'new_secret', 'otp', 'code', 'state', 'setup_code']);
    })->create();
