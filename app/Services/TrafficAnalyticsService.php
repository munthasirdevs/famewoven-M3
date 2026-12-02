<?php

namespace App\Services;

use App\Models\AnalyticsIngestionFailure;
use App\Models\AnalyticsQuarantinedEvent;
use App\Models\VisitorTraffic;
use App\Support\PublicTrafficEvents;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TrafficAnalyticsService
{
    public const SESSION_INACTIVITY_SECONDS = 1800; // 30 minutes

    public const RECENT_ACTIVITY_SECONDS = 300; // 5 minutes

    public const SMALL_COHORT_THRESHOLD = 3;

    private const DEVICE_CATEGORY = "CASE WHEN LOWER(TRIM(device_type)) IN ('desktop', 'mobile', 'tablet') THEN LOWER(TRIM(device_type)) ELSE 'unknown' END";

    /**
     * @return array<string, mixed>
     */
    public function snapshot(Request $request): array
    {
        $period = $this->normalizePeriod($request->input('period', '30d'));
        $timezone = $this->normalizeTimezone($request->input('timezone'));
        $includeBots = $request->input('filter_bot', '0') === '1';
        $includeUncertain = $request->input('include_uncertain', '1') === '1';
        $includeInternal = $request->input('include_internal', '0') === '1';

        $nowUtc = CarbonImmutable::now('UTC');
        $nowLocal = $nowUtc->setTimezone($timezone);

        $filteredQuery = $this->buildFilteredQuery(
            $period,
            $timezone,
            $nowLocal,
            $includeBots,
            $includeUncertain,
            $includeInternal
        );

        // Page views exclude non-page-view conversion events per TRF06 definition
        $pageViewQuery = (clone $filteredQuery)->where(function (Builder $q): void {
            $q->where('event_type', 'page_view')->orWhereNull('event_type');
        });

        $totalPageviews = (clone $pageViewQuery)->count();
        $totalEvents = (clone $filteredQuery)->count();
        $conversionsCount = (clone $filteredQuery)->where(function (Builder $q): void {
            $q->where('is_conversion', true)
                ->orWhereIn('event_type', PublicTrafficEvents::CONVERSION_TYPES);
        })->count();

        $conversionBreakdown = (clone $filteredQuery)
            ->whereIn('event_type', PublicTrafficEvents::CONVERSION_TYPES)
            ->select('event_type', DB::raw('count(*) as count'))
            ->groupBy('event_type')
            ->pluck('count', 'event_type')
            ->all();

        // Unique visitors: distinct non-null visitor_id within selected period; Unavailable if none measurable
        $uniqueVisitors = (clone $filteredQuery)
            ->whereNotNull('visitor_id')
            ->where('visitor_id', '!=', '')
            ->distinct('visitor_id')
            ->count('visitor_id');

        $uniqueVisitorsDisplay = $totalEvents > 0 && $uniqueVisitors === 0
            ? 'Unavailable'
            : number_format($uniqueVisitors);

        // Sessions grouped by 30-minute inactivity window per visitor_id (fallback to session_id)
        $eligibleRows = (clone $filteredQuery)
            ->orderBy('created_at')
            ->get(['visitor_id', 'session_id', 'occurred_at', 'received_at', 'created_at', 'is_bot', 'traffic_classification']);

        $totalSessions = $this->countInactivitySessions($eligibleRows);
        $avgViewsPerSession = $totalSessions > 0 ? round($totalPageviews / $totalSessions, 1) : 0.0;

        // Recent activity within the 5-minute window
        $recentCutoff = $nowUtc->subSeconds(self::RECENT_ACTIVITY_SECONDS);
        $recentActivity5m = (clone $filteredQuery)
            ->where('created_at', '>=', $recentCutoff->toDateTimeString())
            ->count();

        // Today counters in reporting timezone (respecting midnight boundary)
        $todayStartUtc = $nowLocal->startOfDay()->setTimezone('UTC')->toDateTimeString();
        $todayEndUtc = $nowLocal->endOfDay()->setTimezone('UTC')->toDateTimeString();

        $todayBase = VisitorTraffic::query()->whereBetween('created_at', [$todayStartUtc, $todayEndUtc]);
        if (! $includeInternal) {
            $todayBase->where('traffic_classification', '!=', VisitorTraffic::CLASS_INTERNAL);
        }

        $todayPageviews = (clone $todayBase)
            ->where('is_bot', false)
            ->where(function (Builder $q): void {
                $q->where('event_type', 'page_view')->orWhereNull('event_type');
            })
            ->count();
        $todayUniques = (clone $todayBase)->where('is_bot', false)->distinct('visitor_id')->count('visitor_id');
        $todayBots = (clone $todayBase)->where('is_bot', true)->count();

        // Transparent category counts over the selected period (excluding internal unless enabled)
        $periodUnfiltered = $this->buildPeriodQuery($period, $timezone, $nowLocal);
        $categoryCounts = [
            'human' => (clone $periodUnfiltered)->where('traffic_classification', VisitorTraffic::CLASS_HUMAN)->count(),
            'known_bot' => (clone $periodUnfiltered)->where('traffic_classification', VisitorTraffic::CLASS_KNOWN_BOT)->count(),
            'uncertain' => (clone $periodUnfiltered)->where('traffic_classification', VisitorTraffic::CLASS_UNCERTAIN)->count(),
            'internal' => (clone $periodUnfiltered)->where('traffic_classification', VisitorTraffic::CLASS_INTERNAL)->count(),
        ];

        // Top visited pages
        $topPages = (clone $pageViewQuery)
            ->select('path', DB::raw('count(*) as views'), DB::raw('count(distinct visitor_id) as uniques'))
            ->groupBy('path')
            ->orderByDesc('views')
            ->limit(10)
            ->get();

        // Approved referral categories breakdown
        $referralSub = (clone $filteredQuery)
            ->selectRaw("COALESCE(NULLIF(source_category, ''), 'direct') as category");

        $referralCategories = DB::query()->fromSub($referralSub, 'referral_sources')
            ->select('category', DB::raw('count(*) as count'))
            ->groupBy('category')
            ->orderByDesc('count')
            ->get()
            ->map(function ($row) {
                $row->label = match ($row->category) {
                    'direct' => 'Direct',
                    'same_origin' => 'Internal Navigation',
                    'external_referral' => 'External Referral',
                    default => 'Unknown / Withheld',
                };

                return $row;
            });

        // Top referrers
        $topReferrers = (clone $filteredQuery)
            ->select('referer_domain', DB::raw('count(*) as count'))
            ->groupBy('referer_domain')
            ->orderByDesc('count')
            ->limit(8)
            ->get();

        // Device, Browser, OS breakdowns
        $deviceSub = (clone $filteredQuery)
            ->selectRaw(self::DEVICE_CATEGORY.' as device_type');

        $devices = DB::query()->fromSub($deviceSub, 'device_categories')
            ->select('device_type', DB::raw('count(*) as count'))
            ->groupBy('device_type')
            ->orderByDesc('count')
            ->get();

        $browsers = $this->familyBreakdown(clone $filteredQuery, 'browser', VisitorTraffic::BROWSER_FAMILIES);
        $operatingSystems = $this->familyBreakdown(clone $filteredQuery, 'os', VisitorTraffic::OS_FAMILIES);

        // Timezone-aligned timeline chart data
        $timelineDays = match ($period) {
            'today', '24h' => 1,
            '7d' => 7,
            '30d' => 14,
            default => 14,
        };

        $chartData = $this->buildTimelineData(
            $period,
            $timelineDays,
            $timezone,
            $nowLocal,
            $includeBots,
            $includeUncertain,
            $includeInternal
        );

        $recentHits = (clone $filteredQuery)->latest('created_at')->limit(10)->get();

        // Freshness & telemetry health
        $latestReceivedAt = VisitorTraffic::query()->max('received_at') ?? VisitorTraffic::query()->max('created_at');
        $eventDelaySeconds = $this->computeEventDelaySeconds();
        $ingestionFailures24h = AnalyticsIngestionFailure::query()
            ->where('occurred_at', '>=', $nowUtc->subDay()->toDateTimeString())
            ->count();
        $quarantined24h = AnalyticsQuarantinedEvent::query()
            ->where('quarantined_at', '>=', $nowUtc->subDay()->toDateTimeString())
            ->count();

        $svgMetrics = $this->buildSvgChart($chartData);

        return array_merge([
            'period' => $period,
            'timezone' => $timezone,
            'filterBot' => $includeBots,
            'includeUncertain' => $includeUncertain,
            'includeInternal' => $includeInternal,
            'totalPageviews' => $totalPageviews,
            'totalEvents' => $totalEvents,
            'conversionsCount' => $conversionsCount,
            'conversionBreakdown' => $conversionBreakdown,
            'uniqueVisitors' => $uniqueVisitors,
            'uniqueVisitorsDisplay' => $uniqueVisitorsDisplay,
            'totalSessions' => $totalSessions,
            'avgViewsPerSession' => $avgViewsPerSession,
            'recentActivity5m' => $recentActivity5m,
            'todayPageviews' => $todayPageviews,
            'todayUniques' => $todayUniques,
            'todayBots' => $todayBots,
            'categoryCounts' => $categoryCounts,
            'topPages' => $topPages,
            'referralCategories' => $referralCategories,
            'topReferrers' => $topReferrers,
            'devices' => $devices,
            'browsers' => $browsers,
            'operatingSystems' => $operatingSystems,
            'chartData' => $chartData,
            'recentHits' => $recentHits,
            'lastUpdatedIso' => $nowUtc->toIso8601String(),
            'lastUpdatedDisplay' => $nowLocal->format('M j, Y H:i:s T'),
            'latestEventIso' => $latestReceivedAt ? CarbonImmutable::parse($latestReceivedAt, 'UTC')->setTimezone($timezone)->format('M j, H:i:s T') : 'None',
            'eventDelaySeconds' => $eventDelaySeconds,
            'ingestionFailures24h' => $ingestionFailures24h,
            'quarantined24h' => $quarantined24h,
            'cohortThreshold' => self::SMALL_COHORT_THRESHOLD,
        ], $svgMetrics);
    }

    public function normalizePeriod(?string $period): string
    {
        return in_array($period, ['today', '24h', '7d', '30d', 'all'], true) ? $period : '30d';
    }

    public function normalizeTimezone(?string $timezone): string
    {
        $candidate = is_string($timezone) ? trim($timezone) : '';
        if ($candidate !== '' && in_array($candidate, DateTimeZone::listIdentifiers(), true)) {
            return $candidate;
        }

        $configured = config('app.timezone', 'UTC');

        return in_array($configured, DateTimeZone::listIdentifiers(), true) ? $configured : 'UTC';
    }

    public static function formatMaskedCount(int $count): string
    {
        if ($count > 0 && $count < self::SMALL_COHORT_THRESHOLD) {
            return '< '.self::SMALL_COHORT_THRESHOLD;
        }

        return number_format($count);
    }

    private function buildPeriodQuery(string $period, string $timezone, CarbonImmutable $nowLocal): Builder
    {
        $query = VisitorTraffic::query();

        if ($period === 'today') {
            $startUtc = $nowLocal->startOfDay()->setTimezone('UTC')->toDateTimeString();
            $endUtc = $nowLocal->endOfDay()->setTimezone('UTC')->toDateTimeString();

            return $query->whereBetween('created_at', [$startUtc, $endUtc]);
        }

        if ($period === '24h') {
            return $query->where('created_at', '>=', $nowLocal->setTimezone('UTC')->subHours(24)->toDateTimeString());
        }

        if ($period === '7d') {
            $startUtc = $nowLocal->subDays(6)->startOfDay()->setTimezone('UTC')->toDateTimeString();

            return $query->where('created_at', '>=', $startUtc);
        }

        if ($period === '30d') {
            $startUtc = $nowLocal->subDays(29)->startOfDay()->setTimezone('UTC')->toDateTimeString();

            return $query->where('created_at', '>=', $startUtc);
        }

        return $query;
    }

    private function buildFilteredQuery(
        string $period,
        string $timezone,
        CarbonImmutable $nowLocal,
        bool $includeBots,
        bool $includeUncertain,
        bool $includeInternal
    ): Builder {
        $query = $this->buildPeriodQuery($period, $timezone, $nowLocal);

        if (! $includeInternal) {
            $query->where('traffic_classification', '!=', VisitorTraffic::CLASS_INTERNAL);
        }

        if (! $includeBots) {
            $query->where('is_bot', false);
        }

        if (! $includeUncertain) {
            $query->where('traffic_classification', '!=', VisitorTraffic::CLASS_UNCERTAIN);
        }

        return $query;
    }

    private function countInactivitySessions(Collection $rows): int
    {
        $sessions = 0;
        $lastSeenByActor = [];

        foreach ($rows as $row) {
            $actor = $row->visitor_id ?: $row->session_id;
            if (! is_string($actor) || $actor === '') {
                continue;
            }

            $rawTs = $row->occurred_at ?? $row->created_at;
            $timestamp = $rawTs instanceof \DateTimeInterface
                ? $rawTs->getTimestamp()
                : (is_string($rawTs) && $rawTs !== '' ? CarbonImmutable::parse($rawTs, 'UTC')->timestamp : 0);
            if (! isset($lastSeenByActor[$actor]) || ($timestamp - $lastSeenByActor[$actor]) > self::SESSION_INACTIVITY_SECONDS) {
                $sessions++;
            }

            $lastSeenByActor[$actor] = $timestamp;
        }

        return $sessions;
    }

    /**
     * @return list<array{date: string, label: string, views: int, uniques: int}>
     */
    private function buildTimelineData(
        string $period,
        int $timelineDays,
        string $timezone,
        CarbonImmutable $nowLocal,
        bool $includeBots,
        bool $includeUncertain,
        bool $includeInternal
    ): array {
        $startLocal = $nowLocal->subDays($timelineDays - 1)->startOfDay();
        $endLocal = $nowLocal->endOfDay();

        $rows = $this->buildFilteredQuery('all', $timezone, $nowLocal, $includeBots, $includeUncertain, $includeInternal)
            ->whereBetween('created_at', [
                $startLocal->setTimezone('UTC')->toDateTimeString(),
                $endLocal->setTimezone('UTC')->toDateTimeString(),
            ])
            ->where(function (Builder $q): void {
                $q->where('event_type', 'page_view')->orWhereNull('event_type');
            })
            ->get(['visitor_id', 'created_at']);

        $buckets = [];
        for ($i = $timelineDays - 1; $i >= 0; $i--) {
            $day = $nowLocal->subDays($i);
            $buckets[$day->format('Y-m-d')] = [
                'date' => $day->format('Y-m-d'),
                'label' => $day->format('M d'),
                'views' => 0,
                'visitors' => [],
            ];
        }

        foreach ($rows as $row) {
            $localDate = CarbonImmutable::parse($row->created_at, 'UTC')->setTimezone($timezone)->format('Y-m-d');
            if (! isset($buckets[$localDate])) {
                continue;
            }
            $buckets[$localDate]['views']++;
            if (is_string($row->visitor_id) && $row->visitor_id !== '') {
                $buckets[$localDate]['visitors'][$row->visitor_id] = true;
            }
        }

        return array_values(array_map(static fn (array $b): array => [
            'date' => $b['date'],
            'label' => $b['label'],
            'views' => $b['views'],
            'uniques' => count($b['visitors']),
        ], $buckets));
    }

    private function computeEventDelaySeconds(): ?int
    {
        $latest = VisitorTraffic::query()
            ->whereNotNull('occurred_at')
            ->whereNotNull('received_at')
            ->latest('id')
            ->first(['occurred_at', 'received_at']);

        if (! $latest) {
            return null;
        }

        $occurred = CarbonImmutable::parse($latest->occurred_at, 'UTC');
        $received = CarbonImmutable::parse($latest->received_at, 'UTC');

        return max(0, (int) $occurred->diffInSeconds($received));
    }

    private function familyBreakdown(Builder $base, string $column, array $families): Collection
    {
        $bindings = [];
        foreach ($families as $raw => $label) {
            $bindings[] = $raw;
            $bindings[] = $label;
        }
        $expression = 'CASE LOWER(TRIM('.$column.')) '.str_repeat('WHEN ? THEN ? ', count($families))."ELSE 'Unknown' END";
        $categorized = $base->selectRaw($expression.' as traffic_family', $bindings);

        return DB::query()->fromSub($categorized, 'traffic_categories')
            ->selectRaw('traffic_family as '.$column.', count(*) as count')
            ->groupBy('traffic_family')
            ->orderByDesc('count')->orderBy('traffic_family')->limit(6)->get();
    }

    /**
     * @param  list<array{date: string, label: string, views: int, uniques: int}>  $chartData
     * @return array<string, mixed>
     */
    private function buildSvgChart(array $chartData): array
    {
        $maxDailyViews = 1;
        foreach ($chartData as $item) {
            if ($item['views'] > $maxDailyViews) {
                $maxDailyViews = $item['views'];
            }
        }

        $svgWidth = 1000;
        $svgHeight = 260;
        $padLeft = 48;
        $padRight = 32;
        $padTop = 24;
        $padBottom = 48;
        $plotW = $svgWidth - $padLeft - $padRight;
        $plotH = $svgHeight - $padTop - $padBottom;
        $zeroY = $padTop + $plotH;

        $pointCount = count($chartData);
        $viewsPoints = [];
        $uniquesPoints = [];

        foreach ($chartData as $index => $item) {
            $x = $pointCount > 1
                ? $padLeft + ($index / ($pointCount - 1)) * $plotW
                : $padLeft + ($plotW / 2);

            $vRatio = $maxDailyViews > 0 ? ($item['views'] / $maxDailyViews) : 0;
            $uRatio = $maxDailyViews > 0 ? ($item['uniques'] / $maxDailyViews) : 0;

            $viewsPoints[] = [
                'x' => round($x, 1),
                'y' => round($zeroY - ($vRatio * $plotH), 1),
                'val' => $item['views'],
                'label' => $item['label'],
                'date' => $item['date'],
            ];

            $uniquesPoints[] = [
                'x' => round($x, 1),
                'y' => round($zeroY - ($uRatio * $plotH), 1),
                'val' => $item['uniques'],
                'label' => $item['label'],
                'date' => $item['date'],
            ];
        }

        $buildSmoothPaths = static function (array $points) use ($zeroY): array {
            if ($points === []) {
                return ['line' => '', 'area' => ''];
            }

            $n = count($points);
            if ($n === 1) {
                $p = $points[0];

                return [
                    'line' => "M {$p['x']},{$p['y']} L {$p['x']},{$p['y']}",
                    'area' => "M {$p['x']},{$zeroY} L {$p['x']},{$p['y']} L {$p['x']},{$zeroY} Z",
                ];
            }

            $linePath = "M {$points[0]['x']},{$points[0]['y']}";
            $areaPath = "M {$points[0]['x']},{$zeroY} L {$points[0]['x']},{$points[0]['y']}";
            for ($i = 0; $i < $n - 1; $i++) {
                $curr = $points[$i];
                $next = $points[$i + 1];
                $cp1x = round($curr['x'] + ($next['x'] - $curr['x']) * 0.5, 1);
                $cp2x = $cp1x;
                $segment = " C {$cp1x},{$curr['y']} {$cp2x},{$next['y']} {$next['x']},{$next['y']}";
                $linePath .= $segment;
                $areaPath .= $segment;
            }
            $areaPath .= " L {$points[$n - 1]['x']},{$zeroY} Z";

            return ['line' => $linePath, 'area' => $areaPath];
        };

        return [
            'maxDailyViews' => $maxDailyViews,
            'viewsSvg' => $buildSmoothPaths($viewsPoints),
            'uniquesSvg' => $buildSmoothPaths($uniquesPoints),
            'viewsPoints' => $viewsPoints,
            'uniquesPoints' => $uniquesPoints,
            'yTicks' => [
                ['y' => $padTop, 'val' => number_format($maxDailyViews)],
                ['y' => round($padTop + $plotH * 0.33), 'val' => number_format(round($maxDailyViews * 0.67))],
                ['y' => round($padTop + $plotH * 0.66), 'val' => number_format(round($maxDailyViews * 0.33))],
                ['y' => $zeroY, 'val' => '0'],
            ],
            'svgWidth' => $svgWidth,
            'svgHeight' => $svgHeight,
            'zeroY' => $zeroY,
        ];
    }
}
