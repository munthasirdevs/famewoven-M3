<?php

namespace App\Http\Controllers;

use App\Services\TrafficRetentionService;
use App\Support\AnalyticsConsent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnalyticsRightsController extends Controller
{
    public function export(Request $request, TrafficRetentionService $retention): JsonResponse
    {
        $visitorId = $request->cookie(AnalyticsConsent::VISITOR_COOKIE);
        if (! is_string($visitorId) || preg_match('/\Afw_[A-Za-z0-9]{28}\z/', $visitorId) !== 1) {
            return response()->json([
                'status' => 'unavailable',
                'record_count' => 0,
                'events' => [],
                'message' => 'No active analytics identifier is stored for this browser.',
            ], 200, ['Cache-Control' => 'no-store, private']);
        }

        $payload = $retention->fulfillAccessRequest($visitorId);

        return response()->json([
            'status' => 'fulfilled',
            ...$payload,
        ], 200, [
            'Cache-Control' => 'no-store, private',
            'Content-Disposition' => 'attachment; filename="famewoven-my-analytics-data.json"',
        ]);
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
                ->withCookie(AnalyticsConsent::expireVisitor($request));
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
