<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AnalyticsRightsRequest;
use App\Models\TrafficDailyAggregate;
use App\Models\VisitorTraffic;
use App\Services\ActivityLogger;
use App\Services\TrafficAnalyticsService;
use App\Services\TrafficRetentionService;
use App\Support\DashboardDateRange;
use App\Support\SpreadsheetCsv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class TrafficController extends Controller
{
    private const DEVICE_CATEGORY = "CASE WHEN LOWER(TRIM(device_type)) IN ('desktop', 'mobile', 'tablet') THEN LOWER(TRIM(device_type)) ELSE 'unknown' END";

    /**
     * Executive Traffic Overview Dashboard.
     */
    public function index(Request $request, TrafficAnalyticsService $analytics)
    {
        $data = $analytics->snapshot($request);

        return view('admin.traffic.index', $data);
    }

    /**
     * Minute-refresh live snapshot endpoint (TRF09).
     */
    public function snapshot(Request $request, TrafficAnalyticsService $analytics): JsonResponse
    {
        try {
            $data = $analytics->snapshot($request);
        } catch (Throwable) {
            return response()->json([
                'status' => 'unavailable',
                'message' => 'Traffic data source temporarily unavailable.',
            ], 503, ['Cache-Control' => 'no-store, private']);
        }

        return response()->json([
            'status' => 'ok',
            'period' => $data['period'],
            'timezone' => $data['timezone'],
            'filter_bot' => $data['filterBot'],
            'include_uncertain' => $data['includeUncertain'],
            'include_internal' => $data['includeInternal'],
            'last_updated_iso' => $data['lastUpdatedIso'],
            'last_updated_display' => $data['lastUpdatedDisplay'],
            'latest_event_display' => $data['latestEventIso'],
            'event_delay_seconds' => $data['eventDelaySeconds'],
            'ingestion_failures_24h' => $data['ingestionFailures24h'],
            'quarantined_24h' => $data['quarantined24h'],
            'kpis' => [
                'total_pageviews' => $data['totalPageviews'],
                'total_pageviews_display' => number_format($data['totalPageviews']),
                'today_pageviews_display' => number_format($data['todayPageviews']).' recorded today',
                'unique_visitors' => $data['uniqueVisitors'],
                'unique_visitors_display' => $data['uniqueVisitorsDisplay'],
                'today_uniques_display' => $data['uniqueVisitorsDisplay'] === 'Unavailable'
                    ? 'Measurement unavailable'
                    : number_format($data['todayUniques']).' visitor tokens today',
                'total_sessions' => $data['totalSessions'],
                'total_sessions_display' => number_format($data['totalSessions']),
                'avg_views_display' => $data['totalSessions'] > 0
                    ? $data['avgViewsPerSession'].' events / 30m session'
                    : 'Average unavailable',
                'recent_activity_5m' => $data['recentActivity5m'],
                'recent_activity_display' => number_format($data['recentActivity5m']),
                'conversions_count' => $data['conversionsCount'],
                'conversions_display' => number_format($data['conversionsCount']),
            ],
            'category_counts' => $data['categoryCounts'],
        ], 200, ['Cache-Control' => 'no-store, private']);
    }

    /**
     * Dedicated Granular Visitor Stream & Audit Table ("All details and everything").
     */
    public function visitors(Request $request)
    {
        $dashboardDateRange = DashboardDateRange::fromRequest($request);
        $base = VisitorTraffic::query();
        $dashboardDateRange?->apply($base);
        $query = (clone $base)->latest();

        // Search
        $search = $request->query('search');
        if (is_string($search) && ($term = trim($search)) !== '') {
            $query->where(function ($q) use ($term) {
                $q->where('path', 'like', "%{$term}%")
                  ->orWhere('visitor_id', 'like', "%{$term}%")
                  ->orWhere('referer_domain', 'like', "%{$term}%");
            });
        }

        // Filter by Device
        $device = $request->query('device');
        if (in_array($device, VisitorTraffic::DEVICE_TYPES, true)) {
            $query->whereRaw('('.self::DEVICE_CATEGORY.') = ?', [$device]);
        } elseif ($device === 'bot') {
            $query->bots();
        }

        // Filter by Browser
        $browser = $request->query('browser');
        $browserFamily = is_string($browser) ? (VisitorTraffic::BROWSER_FAMILIES[strtolower(trim($browser, ' '))] ?? null) : null;
        if ($browserFamily !== null) {
            [$expression, $bindings] = $this->familyExpression('browser', VisitorTraffic::BROWSER_FAMILIES);
            $query->whereRaw('('.$expression.') = ?', [...$bindings, $browserFamily]);
        }

        // Filter by Bot vs Human / Uncertain / Internal
        $botFilter = $request->input('bot_filter');
        if ($botFilter === 'humans') {
            $query->verifiedHumans();
        } elseif ($botFilter === 'known_bots' || $botFilter === 'bots') {
            $query->bots();
        } elseif ($botFilter === 'uncertain') {
            $query->uncertain();
        } elseif ($botFilter === 'internal') {
            $query->internal();
        } elseif ($botFilter !== 'all') {
            $query->where('traffic_classification', '!=', VisitorTraffic::CLASS_INTERNAL);
        }

        // Filter by Status Code
        if ($request->filled('status_code') && $request->status_code !== 'all') {
            $query->where('status_code', (int) $request->status_code);
        }

        // Filter by Timeframe
        if ($request->filled('period') && $request->period !== 'all') {
            $query->period($request->period);
        }

        $visitors = $query->paginate(25)->withQueryString();

        $counts = [
            'total_hits' => (clone $base)->count(),
            'unique_visitors' => (clone $base)->distinct('visitor_id')->count('visitor_id'),
            'human_hits' => (clone $base)->humans()->count(),
            'bot_hits' => (clone $base)->bots()->count(),
            'today_hits' => VisitorTraffic::whereDate('created_at', today())->count(),
        ];

        $rightsRequests = AnalyticsRightsRequest::query()->latest('fulfilled_at')->limit(5)->get();
        $aggregateDaysCount = TrafficDailyAggregate::query()->distinct('aggregate_date')->count('aggregate_date');

        return view('admin.traffic.visitors', compact('visitors', 'counts', 'dashboardDateRange', 'rightsRequests', 'aggregateDaysCount'));
    }

    private function familyBreakdown(Builder $base, string $column, array $families): Collection
    {
        [$expression, $bindings] = $this->familyExpression($column, $families);
        $categorized = $base->selectRaw($expression.' as traffic_family', $bindings);

        return DB::query()->fromSub($categorized, 'traffic_categories')
            ->selectRaw('traffic_family as '.$column.', count(*) as count')
            ->groupBy('traffic_family')
            ->orderByDesc('count')->orderBy('traffic_family')->limit(6)->get();
    }

    private function familyExpression(string $column, array $families): array
    {
        $bindings = [];
        foreach ($families as $raw => $label) {
            $bindings[] = $raw;
            $bindings[] = $label;
        }

        return ['CASE LOWER(TRIM('.$column.')) '.str_repeat('WHEN ? THEN ? ', count($families))."ELSE 'Unknown' END", $bindings];
    }

    /**
     * Export Visitor Traffic Analytics to CSV.
     */
    public function export(Request $request)
    {
        $query = VisitorTraffic::latest();
        DashboardDateRange::fromRequest($request)?->apply($query);

        if ($request->input('include_internal', '0') !== '1') {
            $query->where('traffic_classification', '!=', VisitorTraffic::CLASS_INTERNAL);
        }

        if ($request->input('filter_bot', '0') === '0') {
            $query->humans();
        }

        if ($request->input('include_uncertain', '1') !== '1') {
            $query->where('traffic_classification', '!=', VisitorTraffic::CLASS_UNCERTAIN);
        }

        if ($request->filled('period') && $request->period !== 'all') {
            $query->period($request->period);
        }

        $logs = $query->limit(5000)->get();

        $csvHeader = [
            'Hit ID',
            'Visitor ID Token',
            'Analytics Session Token',
            'HTTP Method',
            'Path',
            'Page URL',
            'Referrer Origin',
            'Referrer Domain',
            'Masked IP address',
            'Device Category',
            'Browser',
            'Operating System',
            'HTTP Status Code',
            'Is Bot Crawler',
            'Timestamp (UTC)'
        ];

        $handle = fopen('php://temp', 'r+');
        SpreadsheetCsv::writeRow($handle, $csvHeader);

        foreach ($logs as $log) {
            SpreadsheetCsv::writeRow($handle, [
                $log->id,
                $log->visitor_id,
                $log->session_id ?? 'N/A',
                $log->method,
                $log->path,
                $log->url ?? 'Unavailable',
                $log->referer ?? 'Direct / None',
                $log->referer_domain ?? 'Direct / None',
                $log->ip_address ?? 'Unavailable',
                $log->device_type,
                $log->browser,
                $log->os,
                $log->status_code,
                $log->is_bot ? 'YES' : 'NO',
                $log->created_at->format('Y-m-d H:i:s'),
            ]);
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        ActivityLogger::log('admin.traffic_export', 'Exported visitor traffic dataset CSV (' . count($logs) . ' records)');

        return response($content, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="famewoven-traffic-analytics-' . date('Ymd-His') . '.csv"',
        ]);
    }

    /**
     * Enforce traffic retention, aggregate expiring daily trends, and scrub security IPs.
     */
    public function purge(Request $request, TrafficRetentionService $retention)
    {
        $days = max(1, (int) $request->input('days', TrafficRetentionService::CONSENT_DETAIL_DAYS));
        $summary = $retention->enforceRetention(detailDays: $days);

        ActivityLogger::log(
            'admin.traffic_purge',
            "Enforced traffic retention ({$days}d detail): deleted {$summary['deleted_detail_events']} detail events, {$summary['deleted_exception_events']} exception records, scrubbed {$summary['scrubbed_security_ips']} security IPs"
        );

        return back()->with(
            'success',
            "Retention enforced: {$summary['deleted_detail_events']} detail records removed, {$summary['aggregated_groups']} trend groups stored, {$summary['scrubbed_security_ips']} old security IPs scrubbed."
        );
    }

    public function rightsAccess(Request $request, TrafficRetentionService $retention): JsonResponse
    {
        $visitorToken = trim((string) $request->validate(['visitor_id' => ['required', 'string', 'max:100']])['visitor_id']);
        $export = $retention->fulfillAccessRequest($visitorToken, $request->user()?->getKey());

        return response()->json($export, 200, [
            'Cache-Control' => 'no-store, private',
            'Content-Disposition' => 'attachment; filename="visitor-rights-access-export.json"',
        ]);
    }

    public function rightsErase(Request $request, TrafficRetentionService $retention)
    {
        $visitorToken = trim((string) $request->validate(['visitor_id' => ['required', 'string', 'max:100']])['visitor_id']);
        $record = $retention->fulfillDeletionRequest($visitorToken, $request->user()?->getKey());

        return back()->with('success', "Deletion request {$record->request_id} fulfilled ({$record->records_affected} records erased).");
    }
}

