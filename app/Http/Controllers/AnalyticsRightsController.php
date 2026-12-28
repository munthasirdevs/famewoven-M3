<?php

namespace App\Http\Controllers;

use App\Services\TrafficRetentionService;
use App\Support\AnalyticsConsent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AnalyticsRightsController extends Controller
{
    public function export(Request $request, TrafficRetentionService $retention): JsonResponse|Response
    {
        $visitorId = $request->cookie(AnalyticsConsent::VISITOR_COOKIE);
        $hasIdentifier = is_string($visitorId) && preg_match('/\Afw_[A-Za-z0-9]{28}\z/', $visitorId) === 1;

        if (! $hasIdentifier) {
            $data = [
                'status' => 'identifier_missing',
                'record_count' => 0,
                'events' => [],
                'message' => 'Famewoven could not find an active analytics identifier in this browser, so it cannot look up browser-linked analytics records for export. The identifier may be absent because optional analytics was declined or site data was cleared.',
            ];
        } else {
            $payload = $retention->fulfillAccessRequest($visitorId);
            $data = [
                'status' => 'fulfilled',
                ...$payload,
            ];
        }

        $headers = [
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ];

        $wantsDownload = $request->boolean('download');
        if ($request->expectsJson() || $wantsDownload || $request->query('format') === 'json') {
            if ($wantsDownload) {
                $headers['Content-Disposition'] = 'attachment; filename="famewoven-my-analytics-data.json"';
            }

            return response()->json($data, 200, $headers);
        }

        return response()->view('legal.analytics-data', [
            'analyticsData' => $data,
            'hasIdentifier' => $hasIdentifier,
        ], 200, $headers);
    }

    public function erase(Request $request, TrafficRetentionService $retention): JsonResponse
    {
        $visitorId = $request->cookie(AnalyticsConsent::VISITOR_COOKIE);
        if (! is_string($visitorId) || preg_match('/\Afw_[A-Za-z0-9]{28}\z/', $visitorId) !== 1) {
            return response()->json([
                'status' => 'fulfilled',
                'records_deleted' => 0,
                'message' => 'No analytics records were stored for this browser.',
            ], 200, ['Cache-Control' => 'no-store, private'])
                ->withCookie(AnalyticsConsent::expireVisitor($request))
                ->withCookie(AnalyticsConsent::issue($request, AnalyticsConsent::ESSENTIAL));
        }

        $record = $retention->fulfillDeletionRequest($visitorId);

        return response()->json([
            'status' => 'fulfilled',
            'request_id' => $record->request_id,
            'records_deleted' => $record->records_affected,
            'message' => 'Your analytics records have been deleted and optional tracking has been cleared.',
        ], 200, ['Cache-Control' => 'no-store, private'])
            ->withCookie(AnalyticsConsent::expireVisitor($request))
            ->withCookie(AnalyticsConsent::issue($request, AnalyticsConsent::ESSENTIAL));
    }
}
