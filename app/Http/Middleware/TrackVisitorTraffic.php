<?php

namespace App\Http\Middleware;

use App\Models\VisitorTraffic;
use App\Support\AnalyticsConsent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class TrackVisitorTraffic
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // 1. Skip admin routes, static assets, internal endpoints, and API test probes
        if ($this->shouldSkipTracking($request)) {
            return $next($request);
        }

        // 2. Require a current choice before collecting telemetry or issuing a visitor cookie.
        if (AnalyticsConsent::signalsBlock($request) || AnalyticsConsent::choice($request) !== AnalyticsConsent::ANALYTICS) {
            $response = $next($request);
            if ($request->cookies->has(AnalyticsConsent::VISITOR_COOKIE)) {
                $response->headers->setCookie(AnalyticsConsent::expireVisitor($request));
            }

            return $response;
        }

        // 3. Obtain or initialize pseudonymous visitor token
        $visitorId = $request->cookie(AnalyticsConsent::VISITOR_COOKIE);
        $isNewVisitor = false;

        if (! is_string($visitorId) || strlen($visitorId) < 16) {
            $visitorId = 'fw_' . Str::random(28);
            $isNewVisitor = true;
        }

        // 4. Capture request context
        $path = '/' . ltrim($request->path(), '/');
        $userAgent = $request->userAgent();
        $referer = VisitorTraffic::referrerOrigin($request->header('referer'));
        $anonymizedIp = VisitorTraffic::anonymizeIp($request->ip());

        $deviceType = VisitorTraffic::detectDeviceType($userAgent);
        $browser = VisitorTraffic::detectBrowser($userAgent);
        $os = VisitorTraffic::detectOs($userAgent);
        $isBot = VisitorTraffic::isBotUserAgent($userAgent);
        $refererDomain = VisitorTraffic::extractRefererDomain($referer, $request->getHost());
        $sessionId = $request->hasSession() ? VisitorTraffic::analyticsSessionToken($request->session()->getId()) : null;
        $url = VisitorTraffic::targetUrl($request->url());

        // 5. Run next middleware and retrieve response
        $response = $next($request);

        // 6. Record visitor traffic hit
        try {
            VisitorTraffic::create([
                'visitor_id' => $visitorId,
                'session_id' => $sessionId,
                'user_id' => Auth::id(),
                'method' => $request->method(),
                'path' => $path,
                'url' => substr($url ?? $path, 0, 1000),
                'referer' => $referer,
                'referer_domain' => $refererDomain,
                'ip_address' => $anonymizedIp,
                'device_type' => $deviceType,
                'browser' => $browser,
                'os' => $os,
                'country' => $this->detectCountry($request),
                'status_code' => $response->getStatusCode(),
                'is_bot' => $isBot,
            ]);
        } catch (\Throwable $e) {
            // Silently capture any tracking errors to ensure public site is never blocked
        }

        // 7. Attach persistent visitor cookie if new
        if ($isNewVisitor && method_exists($response, 'withCookie')) {
            $response->withCookie(
                Cookie::make(
                    AnalyticsConsent::VISITOR_COOKIE,
                    $visitorId,
                    60 * 24 * 365, // 1 year
                    '/',
                    null,
                    $request->isSecure(),
                    true,
                    false,
                    'Lax'
                )
            );
        }

        return $response;
    }

    /**
     * Determine whether tracking should be skipped.
     */
    protected function shouldSkipTracking(Request $request): bool
    {
        // Portal and recovery URLs can contain identifiers or recovery tokens.
        if ($request->is('admin', 'admin/*', 'forgot-password', 'reset-password', 'reset-password/*', 'onboarding/*', 'auth/mfa', 'auth/mfa/*')
            || $request->routeIs('portal.*', 'password.*', 'onboarding.*', 'mfa.*')) {
            return true;
        }

        // Don't track preflight OPTIONS requests
        if ($request->isMethod('OPTIONS')) {
            return true;
        }

        // Don't track common static asset extensions or telemetry paths
        $skipPatterns = [
            'robots.txt',
            'sitemap.xml',
            'up',
            'favicon.ico',
        ];

        foreach ($skipPatterns as $pattern) {
            if ($request->is($pattern)) {
                return true;
            }
        }

        // Extension check for static files
        $extension = strtolower(pathinfo($request->path(), PATHINFO_EXTENSION));
        $staticExtensions = ['css', 'js', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'ico', 'webp', 'woff', 'woff2', 'ttf', 'map'];

        if (in_array($extension, $staticExtensions, true)) {
            return true;
        }

        return false;
    }

    /**
     * Resolve approximate country or region without third-party external calls.
     */
    protected function detectCountry(Request $request): string
    {
        // Check Cloudflare or reverse proxy headers if available
        if ($cfCountry = $request->header('CF-IPCountry')) {
            return strtoupper($cfCountry);
        }

        if ($request->ip() === '127.0.0.1' || $request->ip() === '::1') {
            return 'Localhost / Internal';
        }

        return 'Global';
    }
}

