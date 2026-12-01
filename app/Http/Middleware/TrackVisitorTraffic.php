<?php

namespace App\Http\Middleware;

use App\Models\VisitorTraffic;
use App\Support\AnalyticsConsent;
use App\Support\PublicTrafficEvents;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class TrackVisitorTraffic
{
    public function handle(Request $request, Closure $next): Response
    {
        $event = PublicTrafficEvents::forRequest($request);
        if ($event === null) {
            return $next($request);
        }

        if (AnalyticsConsent::signalsBlock($request) || AnalyticsConsent::choice($request) !== AnalyticsConsent::ANALYTICS) {
            $response = $next($request);
            if ($request->cookies->has(AnalyticsConsent::VISITOR_COOKIE)) {
                $response->headers->setCookie(AnalyticsConsent::expireVisitor($request));
            }

            return $response;
        }

        $configuredUrl = config('app.url');
        $siteOrigin = is_string($configuredUrl) ? VisitorTraffic::referrerOrigin($configuredUrl) : null;
        if ($siteOrigin === null) {
            return $next($request);
        }

        $occurredAt = Date::now('UTC')->toDateTimeString();
        $response = $next($request);
        if (! PublicTrafficEvents::acceptsResponse($request, $response, $event['type'])) {
            return $response;
        }

        $visitorId = $request->cookie(AnalyticsConsent::VISITOR_COOKIE);
        $isNewVisitor = ! is_string($visitorId) || preg_match('/\Afw_[A-Za-z0-9]{28}\z/', $visitorId) !== 1;
        if ($isNewVisitor) {
            $visitorId = 'fw_'.Str::random(28);
        }

        $userAgent = $request->userAgent();
        $ip = $request->ip();
        [$referer, $sourceCategory] = $this->referrer($request, $siteOrigin);
        $refererDomain = match ($sourceCategory) {
            'same_origin' => 'Internal Navigation',
            'unknown' => 'Unknown',
            default => VisitorTraffic::extractRefererDomain($referer),
        };

        try {
            $record = VisitorTraffic::create([
                'event_id' => (string) Str::uuid(),
                'event_type' => $event['type'],
                'occurred_at' => $occurredAt,
                'source_category' => $sourceCategory,
                'consent_mode' => 'opt_in',
                'consent_version' => AnalyticsConsent::policyVersion(),
                'site_id' => PublicTrafficEvents::SITE_ID,
                'visitor_id' => $visitorId,
                'session_id' => $request->hasSession() ? VisitorTraffic::analyticsSessionToken($request->session()->getId()) : null,
                'method' => $request->method(),
                'path' => $event['path'],
                'url' => $siteOrigin.$event['path'],
                'referer' => $referer,
                'referer_domain' => strlen($refererDomain) <= 150 ? $refererDomain : null,
                'ip_address' => VisitorTraffic::anonymizeIp($ip),
                'device_type' => VisitorTraffic::detectDeviceType($userAgent),
                'browser' => VisitorTraffic::detectBrowser($userAgent),
                'os' => VisitorTraffic::detectOs($userAgent),
                'country' => in_array($ip, ['127.0.0.1', '::1'], true) ? 'Localhost / Internal' : 'Global',
                'status_code' => $response->getStatusCode(),
                'is_bot' => VisitorTraffic::isBotUserAgent($userAgent),
                'received_at' => Date::now('UTC')->toDateTimeString(),
            ]);
        } catch (\Throwable) {
            // Analytics storage is optional on public pages.
            return $response;
        }

        if ($isNewVisitor && $record->exists) {
            $response->headers->setCookie(Cookie::make(
                AnalyticsConsent::VISITOR_COOKIE,
                $visitorId,
                60 * 24 * 365,
                '/',
                null,
                $request->isSecure(),
                true,
                false,
                'Lax',
            ));
        }

        return $response;
    }

    /** @return array{?string, string} */
    private function referrer(Request $request, string $siteOrigin): array
    {
        $headers = $request->headers->all('referer');
        $header = count($headers) === 1 ? $headers[0] : null;
        $origin = is_string($header) && preg_match('/[\x00-\x20\x7f]/', $header) === 0
            ? VisitorTraffic::referrerOrigin($header) : null;

        return [$origin, match (true) {
            $headers === [] => 'direct',
            $origin === null => 'unknown',
            $origin === $siteOrigin => 'same_origin',
            default => 'external_referral',
        }];
    }
}
