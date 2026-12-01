<?php

use App\Http\Middleware\EnforceHttps;
use App\Http\Middleware\EnsureUserRole;
use App\Http\Middleware\TrackVisitorTraffic;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(
            prepend: [EnforceHttps::class],
            append: [TrackVisitorTraffic::class],
        );

        $middleware->alias([
            'role' => EnsureUserRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['credential', 'setup_code', 'recovery_code']);
    })->create();
