<?php

namespace App\Http\Controllers;

use App\Models\VisitorTraffic;
use App\Services\TrafficIngestionService;
use App\Support\AnalyticsConsent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class TrafficCollectorController extends Controller
{
    public function __invoke(Request $request, TrafficIngestionService $ingestion): JsonResponse
    {
        if (strlen((string) $request->getContent()) > TrafficIngestionService::MAX_PAYLOAD_BYTES) {
            return response()->json([
                'status' => 'quarantined',
                'reason' => 'oversized_payload',
            ], 413, ['Cache-Control' => 'no-store, private']);
        }

        if (AnalyticsConsent::signalsBlock($request) || AnalyticsConsent::choice($request) !== AnalyticsConsent::ANALYTICS) {
            $response = response()->json([
                'status' => 'declined',
            ], 200, ['Cache-Control' => 'no-store, private']);

            if ($request->cookies->has(AnalyticsConsent::VISITOR_COOKIE)) {
                $response->withCookie(AnalyticsConsent::expireVisitor($request));
            }

            return $response;
        }

        $visitorId = $request->cookie(AnalyticsConsent::VISITOR_COOKIE);
        $isNewVisitor = ! is_string($visitorId) || preg_match('/\Afw_[A-Za-z0-9]{28}\z/', $visitorId) !== 1;
        if ($isNewVisitor) {
            $visitorId = 'fw_'.Str::random(28);
        }

        $siteOrigin = is_string(config('app.url')) ? VisitorTraffic::referrerOrigin(config('app.url')) : null;
        $path = is_string($request->input('path')) ? trim($request->input('path')) : '';

        $result = $ingestion->ingest($request, [
            'event_id' => $request->input('event_id'),
            'site_id' => $request->input('site_id'),
            'event_type' => $request->input('event_type'),
            'path' => $path,
            'occurred_at' => $request->input('occurred_at'),
            'visitor_id' => $visitorId,
            'session_id' => $request->hasSession() ? VisitorTraffic::analyticsSessionToken($request->session()->getId()) : null,
            'method' => 'POST',
            'url' => ($siteOrigin !== null && $path !== '') ? $siteOrigin.$path : null,
            'source_category' => 'direct',
            'referer' => null,
            'referer_domain' => 'Direct / None',
            'status_code' => 200,
        ], requireStrictEnvelope: true);

        if ($result['status'] === 'quarantined') {
            $httpCode = match ($result['reason']) {
                'spike_rate_limit' => 429,
                'forged_site' => 403,
                default => 422,
            };

            return response()->json([
                'status' => 'quarantined',
                'reason' => $result['reason'],
            ], $httpCode, ['Cache-Control' => 'no-store, private']);
        }

        if ($result['status'] === 'failed') {
            return response()->json([
                'status' => 'failed',
                'reason' => $result['reason'],
            ], 503, ['Cache-Control' => 'no-store, private']);
        }

        $response = response()->json([
            'status' => $result['status'],
            'event_id' => $result['record']?->event_id,
        ], $result['status'] === 'accepted' ? 201 : 200, ['Cache-Control' => 'no-store, private']);

        if ($isNewVisitor && $result['status'] === 'accepted' && $result['record'] !== null) {
            $response->withCookie(Cookie::make(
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
}
