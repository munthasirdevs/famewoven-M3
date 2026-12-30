<?php

namespace App\Services;

use App\Models\CreatorApplication;
use App\Models\LoginAttempt;
use App\Models\NewsletterSubscription;
use App\Models\OnboardingRequest;
use App\Models\StrategyCall;
use App\Models\VisitorTraffic;
use App\Models\Workspace;
use App\Support\DashboardCache;
use App\Support\DashboardDateRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class DashboardAnalytics
{
    /**
     * Build real 7-day sparklines strictly for permitted card keys and a real 14-day activity chart.
     *
     * @param  list<string>  $allowedCardKeys
     * @return array{sparklines: array<string, array{values: list<int>, path: string, total7d: int}>, activityChart: array<string, mixed>}
     */
    public function build(string $timezone, ?DashboardDateRange $range = null, array $allowedCardKeys = []): array
    {
        $sortedKeys = array_values(array_unique($allowedCardKeys));
        sort($sortedKeys);
        $lastDay = $range?->lastDay();
        $rangeKey = $range ? ($range->preset.'_'.$range->start->toDateString().'_'.$lastDay->toDateString()) : 'default';
        $keysHash = md5(implode(',', $sortedKeys));
        $safeTz = preg_replace('/[^A-Za-z0-9_]/', '_', $timezone) ?: 'UTC';

        return DashboardCache::remember("analytics_{$safeTz}_{$rangeKey}_{$keysHash}", 60, function () use ($timezone, $range, $sortedKeys): array {
            $nowLocal = CarbonImmutable::now($timezone);
            $allowed = array_flip($sortedKeys);
            $sparklines = [];

            if (isset($allowed['strategy-review'])) {
                $sparklines['strategy-review'] = $this->sparklineFromCounts($this->dailyCounts(
                    fn () => StrategyCall::query()->where('status', 'pending'),
                    'created_at',
                    $timezone,
                    $nowLocal,
                    7
                ));
            }
            if (isset($allowed['strategy-total'])) {
                $sparklines['strategy-total'] = $this->sparklineFromCounts($this->dailyCounts(
                    fn () => StrategyCall::query(),
                    'created_at',
                    $timezone,
                    $nowLocal,
                    7
                ));
            }
            if (isset($allowed['creator-review'])) {
                $sparklines['creator-review'] = $this->sparklineFromCounts($this->dailyCounts(
                    fn () => CreatorApplication::query()->where('status', 'pending'),
                    'created_at',
                    $timezone,
                    $nowLocal,
                    7
                ));
            }
            if (isset($allowed['creator-total'])) {
                $sparklines['creator-total'] = $this->sparklineFromCounts($this->dailyCounts(
                    fn () => CreatorApplication::query(),
                    'created_at',
                    $timezone,
                    $nowLocal,
                    7
                ));
            }
            if (isset($allowed['subscriber-active'])) {
                $sparklines['subscriber-active'] = $this->sparklineFromCounts($this->dailyCounts(
                    fn () => NewsletterSubscription::subscribed(),
                    'created_at',
                    $timezone,
                    $nowLocal,
                    7
                ));
            }
            if (isset($allowed['access-requests'])) {
                $sparklines['access-requests'] = $this->sparklineFromCounts($this->dailyCounts(
                    fn () => OnboardingRequest::query()->awaitingReview(Workspace::defaultId()),
                    'verified_at',
                    $timezone,
                    $nowLocal,
                    7
                ));
            }
            if (isset($allowed['active-staff'])) {
                $sparklines['active-staff'] = $this->sparklineFromCounts($this->dailyCounts(
                    fn () => LoginAttempt::query()->where('portal', 'admin')->where('status', LoginAttempt::STATUS_SUCCESS),
                    'created_at',
                    $timezone,
                    $nowLocal,
                    7,
                    'login_attempts'
                ));
            }
            if (isset($allowed['traffic-today'])) {
                $sparklines['traffic-today'] = $this->sparklineFromCounts($this->dailyCounts(
                    fn () => VisitorTraffic::query()->humans(),
                    'created_at',
                    $timezone,
                    $nowLocal,
                    7
                ));
            }
            if (isset($allowed['overdue-tasks'])) {
                $sparklines['overdue-tasks'] = $this->sparklineFromCounts($this->dailyCountsFromTable(
                    'work_tasks',
                    'due_at',
                    $timezone,
                    $nowLocal,
                    7
                ));
            }
            if (isset($allowed['outstanding-invoices'])) {
                $sparklines['outstanding-invoices'] = $this->sparklineFromCounts($this->dailyCountsFromTable(
                    'invoices',
                    'issue_date',
                    $timezone,
                    $nowLocal,
                    7
                ));
            }

            $includeTraffic = isset($allowed['traffic-today']);
            $activityChart = $this->buildActivityChart($timezone, $nowLocal, $range, $includeTraffic);

            return [
                'sparklines' => $sparklines,
                'activityChart' => $activityChart,
            ];
        });
    }

    /**
     * @param  callable(): Builder  $queryFactory
     * @return list<int>
     */
    private function dailyCounts(callable $queryFactory, string $column, string $timezone, CarbonImmutable $nowLocal, int $days, ?string $table = null): array
    {
        $buckets = $this->emptyDayBuckets($nowLocal, $days);
        $startUtc = $nowLocal->subDays($days - 1)->startOfDay()->setTimezone('UTC')->toDateTimeString();
        $endUtc = $nowLocal->endOfDay()->setTimezone('UTC')->toDateTimeString();

        try {
            if ($table !== null && ! Schema::hasTable($table)) {
                return array_values($buckets);
            }

            $rows = $queryFactory()
                ->whereNotNull($column)
                ->whereBetween($column, [$startUtc, $endUtc])
                ->get([$column]);

            foreach ($rows as $row) {
                $raw = $row->getAttribute($column);
                if ($raw === null) {
                    continue;
                }
                $dayKey = CarbonImmutable::parse($raw, 'UTC')->setTimezone($timezone)->format('Y-m-d');
                if (isset($buckets[$dayKey])) {
                    $buckets[$dayKey]++;
                }
            }
        } catch (Throwable) {
            return array_values($buckets);
        }

        return array_values($buckets);
    }

    /**
     * @return list<int>
     */
    private function dailyCountsFromTable(string $table, string $column, string $timezone, CarbonImmutable $nowLocal, int $days): array
    {
        $buckets = $this->emptyDayBuckets($nowLocal, $days);
        $startUtc = $nowLocal->subDays($days - 1)->startOfDay()->setTimezone('UTC')->toDateTimeString();
        $endUtc = $nowLocal->endOfDay()->setTimezone('UTC')->toDateTimeString();

        try {
            if (! Schema::hasTable($table)) {
                return array_values($buckets);
            }

            $rows = DB::table($table)
                ->whereNotNull($column)
                ->whereBetween($column, [$startUtc, $endUtc])
                ->get([$column]);

            foreach ($rows as $row) {
                $raw = $row->{$column} ?? null;
                if ($raw === null) {
                    continue;
                }
                $dayKey = CarbonImmutable::parse($raw, 'UTC')->setTimezone($timezone)->format('Y-m-d');
                if (isset($buckets[$dayKey])) {
                    $buckets[$dayKey]++;
                }
            }
        } catch (Throwable) {
            return array_values($buckets);
        }

        return array_values($buckets);
    }

    /**
     * @param  list<int>  $values
     * @return array{values: list<int>, path: string, total7d: int}
     */
    private function sparklineFromCounts(array $values): array
    {
        $count = count($values);
        $max = max(1, ...$values);
        $width = 72.0;
        $height = 28.0;
        $padX = 2.0;
        $padTop = 4.0;
        $padBottom = 4.0;
        $plotW = $width - ($padX * 2);
        $plotH = $height - $padTop - $padBottom;
        $zeroY = $height - $padBottom;

        $points = [];
        foreach ($values as $index => $val) {
            $x = $count > 1 ? $padX + ($index / ($count - 1)) * $plotW : $width / 2;
            $y = $zeroY - (($val / $max) * $plotH);
            $points[] = ['x' => round($x, 1), 'y' => round($y, 1)];
        }

        return [
            'values' => $values,
            'path' => $this->smoothLinePath($points),
            'total7d' => array_sum($values),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildActivityChart(string $timezone, CarbonImmutable $nowLocal, ?DashboardDateRange $range, bool $includeTraffic): array
    {
        $lastDay = $range?->lastDay();
        $endLocal = $lastDay !== null ? $lastDay->setTimezone($timezone)->endOfDay() : $nowLocal->endOfDay();
        $days = 14;
        if ($range !== null && $lastDay !== null) {
            $span = (int) $range->start->startOfDay()->diffInDays($lastDay->startOfDay()) + 1;
            $days = max(7, min(14, $span));
        }

        $strategySeries = $this->dailyCountsForEnd(fn () => StrategyCall::query(), 'created_at', $timezone, $endLocal, $days);
        $creatorSeries = $this->dailyCountsForEnd(fn () => CreatorApplication::query(), 'created_at', $timezone, $endLocal, $days);
        $trafficSeries = $includeTraffic
            ? $this->dailyCountsForEnd(fn () => VisitorTraffic::query()->humans(), 'created_at', $timezone, $endLocal, $days)
            : array_fill(0, $days, 0);

        $pipelineSeries = [];
        $labels = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = $endLocal->subDays($i);
            $idx = $days - 1 - $i;
            $labels[] = $day->format('M j');
            $pipelineSeries[] = ($strategySeries[$idx] ?? 0) + ($creatorSeries[$idx] ?? 0);
        }

        $maxVal = max(1, ...$pipelineSeries, ...$trafficSeries);

        $svgWidth = 640.0;
        $svgHeight = 205.0;
        $padLeft = 36.0;
        $padRight = 18.0;
        $padTop = 18.0;
        $padBottom = 34.0;
        $plotW = $svgWidth - $padLeft - $padRight;
        $plotH = $svgHeight - $padTop - $padBottom;
        $zeroY = $padTop + $plotH;

        $pipelinePoints = [];
        $trafficPoints = [];

        for ($i = 0; $i < $days; $i++) {
            $x = $days > 1 ? $padLeft + ($i / ($days - 1)) * $plotW : $padLeft + ($plotW / 2);
            $pVal = $pipelineSeries[$i] ?? 0;
            $tVal = $trafficSeries[$i] ?? 0;

            $pipelinePoints[] = [
                'x' => round($x, 1),
                'y' => round($zeroY - (($pVal / $maxVal) * $plotH), 1),
                'val' => $pVal,
                'creators' => $creatorSeries[$i] ?? 0,
                'inquiries' => $strategySeries[$i] ?? 0,
                'label' => $labels[$i],
            ];
            $trafficPoints[] = [
                'x' => round($x, 1),
                'y' => round($zeroY - (($tVal / $maxVal) * $plotH), 1),
                'val' => $tVal,
                'label' => $labels[$i],
            ];
        }

        return [
            'days' => $days,
            'labels' => $labels,
            'pipelineTotal' => array_sum($pipelineSeries),
            'trafficTotal' => array_sum($trafficSeries),
            'maxVal' => $maxVal,
            'yTicks' => [
                ['y' => round($padTop, 1), 'label' => number_format($maxVal)],
                ['y' => round($padTop + ($plotH * 0.5), 1), 'label' => number_format((int) round($maxVal * 0.5))],
                ['y' => round($zeroY, 1), 'label' => '0'],
            ],
            'pipelineLine' => $this->smoothLinePath($pipelinePoints),
            'pipelineArea' => $this->smoothAreaPath($pipelinePoints, $zeroY),
            'trafficLine' => $this->smoothLinePath($trafficPoints),
            'trafficArea' => $this->smoothAreaPath($trafficPoints, $zeroY),
            'pipelinePoints' => $pipelinePoints,
            'trafficPoints' => $trafficPoints,
            'zeroY' => round($zeroY, 1),
        ];
    }

    /**
     * @param  callable(): Builder  $queryFactory
     * @return list<int>
     */
    private function dailyCountsForEnd(callable $queryFactory, string $column, string $timezone, CarbonImmutable $endLocal, int $days): array
    {
        $buckets = $this->emptyDayBuckets($endLocal, $days);
        $startUtc = $endLocal->subDays($days - 1)->startOfDay()->setTimezone('UTC')->toDateTimeString();
        $endUtc = $endLocal->endOfDay()->setTimezone('UTC')->toDateTimeString();

        try {
            $rows = $queryFactory()
                ->whereNotNull($column)
                ->whereBetween($column, [$startUtc, $endUtc])
                ->get([$column]);

            foreach ($rows as $row) {
                $raw = $row->getAttribute($column);
                if ($raw === null) {
                    continue;
                }
                $dayKey = CarbonImmutable::parse($raw, 'UTC')->setTimezone($timezone)->format('Y-m-d');
                if (isset($buckets[$dayKey])) {
                    $buckets[$dayKey]++;
                }
            }
        } catch (Throwable) {
            return array_values($buckets);
        }

        return array_values($buckets);
    }

    /**
     * @return array<string, int>
     */
    private function emptyDayBuckets(CarbonImmutable $endLocal, int $days): array
    {
        $buckets = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $buckets[$endLocal->subDays($i)->format('Y-m-d')] = 0;
        }

        return $buckets;
    }

    /**
     * @param  list<array{x: float, y: float}>  $points
     */
    private function smoothLinePath(array $points): string
    {
        $n = count($points);
        if ($n === 0) {
            return '';
        }
        if ($n === 1) {
            return "M {$points[0]['x']},{$points[0]['y']} L {$points[0]['x']},{$points[0]['y']}";
        }

        $path = "M {$points[0]['x']},{$points[0]['y']}";
        for ($i = 0; $i < $n - 1; $i++) {
            $curr = $points[$i];
            $next = $points[$i + 1];
            $cx = round($curr['x'] + ($next['x'] - $curr['x']) * 0.5, 1);
            $path .= " C {$cx},{$curr['y']} {$cx},{$next['y']} {$next['x']},{$next['y']}";
        }

        return $path;
    }

    /**
     * @param  list<array{x: float, y: float}>  $points
     */
    private function smoothAreaPath(array $points, float $zeroY): string
    {
        $n = count($points);
        if ($n === 0) {
            return '';
        }

        $zero = round($zeroY, 1);
        $path = "M {$points[0]['x']},{$zero} L {$points[0]['x']},{$points[0]['y']}";
        for ($i = 0; $i < $n - 1; $i++) {
            $curr = $points[$i];
            $next = $points[$i + 1];
            $cx = round($curr['x'] + ($next['x'] - $curr['x']) * 0.5, 1);
            $path .= " C {$cx},{$curr['y']} {$cx},{$next['y']} {$next['x']},{$next['y']}";
        }

        return $path." L {$points[$n - 1]['x']},{$zero} Z";
    }
}
