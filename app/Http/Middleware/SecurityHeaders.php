<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = config('security.headers', []);

        if ($response->getStatusCode() >= 400 || $request->routeIs(
            'admin.*', 'portal.*', 'password.*', 'onboarding.*', 'mfa.*', 'google.*', 'security.*',
            'forms.public.*', 'documents.shared', 'invoices.shared', 'privacy.*', 'telemetry.*', 'traffic.*'
        )) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        if ($request->routeIs('google.*', 'security.*', 'mfa.*')) {
            $response->headers->set('Cache-Control', 'no-store, private');
            // A no-referrer policy strips the Origin from browser form submissions.
            if (! $response->headers->has('Referrer-Policy')) {
                $response->headers->set('Referrer-Policy', $request->routeIs('google.*') ? 'no-referrer' : 'same-origin');
            }
        }

        if (! $response->headers->has('X-Frame-Options')) {
            $response->headers->set('X-Frame-Options', (string) ($headers['x_frame_options'] ?? 'DENY'));
        }

        if (! $response->headers->has('X-Content-Type-Options')) {
            $response->headers->set('X-Content-Type-Options', (string) ($headers['x_content_type_options'] ?? 'nosniff'));
        }

        if (! $response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', (string) ($headers['referrer_policy'] ?? 'strict-origin-when-cross-origin'));
        }

        if (! $response->headers->has('Permissions-Policy')) {
            $response->headers->set('Permissions-Policy', (string) ($headers['permissions_policy'] ?? 'camera=(), microphone=(), geolocation=(), payment=(), usb=()'));
        }

        $csp = (string) ($headers['csp'] ?? '');
        if ($csp !== '' && ! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $csp);
        }

        return $response;
    }
}
