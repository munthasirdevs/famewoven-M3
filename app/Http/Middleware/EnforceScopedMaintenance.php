<?php

namespace App\Http\Middleware;

use App\Services\GodSettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceScopedMaintenance
{
    public function __construct(
        private readonly GodSettingsService $god
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $gate = $this->god->evaluateMaintenanceGate($request);
        if (! $gate['blocked']) {
            $state = \App\Support\PageAccess::state($request->route()?->getName());
            if ($request->routeIs('admin.invoices.index', 'admin.invoices.create') && $request->query('entry_type') === 'expense'
                && \App\Support\PageAccess::state('admin.invoices.index') === 'live') {
                $state = \App\Support\PageAccess::state('admin.finance.section.expenses');
            }
            if ($state === 'live') {
                return $next($request);
            }
            if ($state === 'hidden' && $request->routeIs('admin.dashboard') && ! $request->expectsJson()) {
                return redirect()->route($request->user()?->isAdmin() ? 'admin.god-mode.index' : 'admin.security');
            }
            if ($state === 'hidden') {
                abort(404);
            }
            $status = match ($state) {
                'maintenance' => 503,
                'upcoming' => $request->isMethodSafe() && ! $request->expectsJson() ? 200 : 409,
                default => 403,
            };
            $message = match ($state) {
                'maintenance' => 'Under maintenance',
                'upcoming' => 'Coming soon',
                default => 'This page is disabled',
            };
            $headers = ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex'];
            if ($status === 503) {
                $headers['Retry-After'] = '300';
            }

            return $request->expectsJson()
                ? response()->json(['status' => $state, 'message' => $message], $status, $headers)
                : response()->view('errors.unavailable', compact('state', 'message'), $status, $headers);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'maintenance',
                'scope' => $gate['scope'],
                'message' => $gate['message'],
            ], 503, ['Retry-After' => '300', 'Cache-Control' => 'no-store']);
        }

        return response(
            '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Platform Maintenance</title></head>'
            .'<body style="background:#080A07;color:#F2F5EC;font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;padding:24px;">'
            .'<main style="max-width:480px;border:1px solid rgba(255,255,255,.15);background:#0E120C;border-radius:20px;padding:32px;">'
            .'<div style="color:#D4F54F;font-size:12px;letter-spacing:.15em;text-transform:uppercase;">Scoped Maintenance</div>'
            .'<h1 style="font-size:22px;margin:10px 0 8px;">Temporarily Unavailable</h1>'
            .'<p style="color:#9AA391;line-height:1.5;margin:0;">'.e($gate['message']).'</p>'
            .'</main></body></html>',
            503,
            ['Retry-After' => '300', 'Cache-Control' => 'no-store']
        );
    }
}
