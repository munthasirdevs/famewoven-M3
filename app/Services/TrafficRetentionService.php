<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\AnalyticsIngestionFailure;
use App\Models\AnalyticsQuarantinedEvent;
use App\Models\AnalyticsRightsRequest;
use App\Models\TrafficDailyAggregate;
use App\Models\VisitorTraffic;
use App\Support\PublicTrafficEvents;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TrafficRetentionService
{
    public const CONSENT_DETAIL_DAYS = 30;

    public const AGGREGATE_MONTHS = 13;

    public const SECURITY_IP_LOG_DAYS = 30;

    public const STATISTICAL_EXCEPTION_HOURS = 24;

    /**
     * Execute full retention lifecycle:
     * 1) Aggregate expiring detail rows into 13-month non-personal daily summaries.
     * 2) Delete statistical-exception records on their separate shorter schedule.
     * 3) Delete consent-based individual detail records older than configured days (default 30).
     * 4) Delete aggregated trend records older than 13 months.
     * 5) Scrub security log IP addresses older than 30 days while preserving audit actions.
     *
     * @return array<string, int>
     */
    public function enforceRetention(
        ?int $detailDays = null,
        ?int $aggregateMonths = null,
        ?int $securityIpDays = null,
        ?int $exceptionHours = null
    ): array {
        $detailDays = $detailDays ?? self::CONSENT_DETAIL_DAYS;
        $aggregateMonths = $aggregateMonths ?? self::AGGREGATE_MONTHS;
        $securityIpDays = $securityIpDays ?? self::SECURITY_IP_LOG_DAYS;
        $exceptionHours = $exceptionHours ?? self::STATISTICAL_EXCEPTION_HOURS;

        $now = CarbonImmutable::now('UTC');
        $detailCutoff = $now->subDays(max(1, $detailDays))->toDateTimeString();
        $exceptionCutoff = $now->subHours(max(1, $exceptionHours))->toDateTimeString();
        $aggregateCutoff = $now->subMonths(max(1, $aggregateMonths))->toDateString();
        $securityIpCutoff = $now->subDays(max(1, $securityIpDays))->toDateTimeString();

        return DB::transaction(function () use ($detailCutoff, $exceptionCutoff, $aggregateCutoff, $securityIpCutoff): array {
            $aggregatedRows = 0;

            // 1. Aggregate records about to be expired (exception or detail) into non-personal daily summaries
            $expiring = VisitorTraffic::query()
                ->where(function ($q) use ($detailCutoff, $exceptionCutoff): void {
                    $q->where('created_at', '<', $detailCutoff)
                        ->orWhere(function ($eq) use ($exceptionCutoff): void {
                            $eq->where('consent_mode', 'statistical_exception')
                                ->where('created_at', '<', $exceptionCutoff);
                        });
                })
                ->get([
                    'site_id', 'path', 'source_category', 'device_type',
                    'traffic_classification', 'event_type', 'is_conversion', 'occurred_at', 'created_at',
                ]);

            $grouped = [];
            foreach ($expiring as $row) {
                $rawTs = $row->getRawOriginal('occurred_at') ?? $row->getRawOriginal('created_at');
                $date = $rawTs ? CarbonImmutable::parse((string) $rawTs, 'UTC')->toDateString() : CarbonImmutable::now('UTC')->toDateString();
                $siteId = $row->site_id ?: PublicTrafficEvents::SITE_ID;
                $path = $row->path ?: '/';
                $source = $row->source_category ?: 'direct';
                $device = $row->getRawOriginal('device_type') ?: 'unknown';
                $classification = $row->traffic_classification ?: VisitorTraffic::CLASS_HUMAN;
                $isConv = (bool) $row->is_conversion || in_array($row->event_type, PublicTrafficEvents::CONVERSION_TYPES, true);
                $isView = ! $isConv;

                $key = implode('|', [$date, $siteId, $path, $source, $device, $classification]);
                if (! isset($grouped[$key])) {
                    $grouped[$key] = [
                        'aggregate_date' => $date,
                        'site_id' => substr($siteId, 0, 64),
                        'path' => substr($path, 0, 255),
                        'source_category' => substr($source, 0, 24),
                        'device_type' => substr($device, 0, 24),
                        'traffic_classification' => substr($classification, 0, 24),
                        'page_views' => 0,
                        'conversions' => 0,
                        'event_count' => 0,
                    ];
                }
                if ($isView) {
                    $grouped[$key]['page_views']++;
                }
                if ($isConv) {
                    $grouped[$key]['conversions']++;
                }
                $grouped[$key]['event_count']++;
            }

            foreach ($grouped as $entry) {
                $aggregate = TrafficDailyAggregate::query()->firstOrNew([
                    'aggregate_date' => $entry['aggregate_date'],
                    'site_id' => $entry['site_id'],
                    'path' => $entry['path'],
                    'source_category' => $entry['source_category'],
                    'device_type' => $entry['device_type'],
                    'traffic_classification' => $entry['traffic_classification'],
                ]);
                $aggregate->page_views = ($aggregate->page_views ?? 0) + $entry['page_views'];
                $aggregate->conversions = ($aggregate->conversions ?? 0) + $entry['conversions'];
                $aggregate->event_count = ($aggregate->event_count ?? 0) + $entry['event_count'];
                $aggregate->save();
                $aggregatedRows++;
            }

            // 2. Delete statistical exception individual records on their separate shorter window
            $deletedExceptions = VisitorTraffic::query()
                ->where('consent_mode', 'statistical_exception')
                ->where('created_at', '<', $exceptionCutoff)
                ->delete();

            // 3. Delete consent-based detail records older than configured days
            $deletedDetails = VisitorTraffic::query()
                ->where('created_at', '<', $detailCutoff)
                ->delete();

            // 4. Purge daily aggregates older than 13 months
            $deletedAggregates = TrafficDailyAggregate::query()
                ->whereDate('aggregate_date', '<', $aggregateCutoff)
                ->delete();

            // 5. Scrub security IP logs older than 30 days while retaining the audit action
            $scrubbedIps = ActivityLog::query()
                ->whereNotNull('ip_address')
                ->where('created_at', '<', $securityIpCutoff)
                ->update(['ip_address' => null]);

            AnalyticsQuarantinedEvent::query()->where('quarantined_at', '<', $detailCutoff)->delete();
            AnalyticsIngestionFailure::query()->where('occurred_at', '<', $detailCutoff)->delete();

            return [
                'aggregated_groups' => $aggregatedRows,
                'deleted_detail_events' => $deletedDetails,
                'deleted_exception_events' => $deletedExceptions,
                'deleted_aggregates' => $deletedAggregates,
                'scrubbed_security_ips' => $scrubbedIps,
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function fulfillAccessRequest(string $visitorId, ?int $actingUserId = null): array
    {
        $now = CarbonImmutable::now('UTC');
        $events = VisitorTraffic::query()
            ->where('visitor_id', $visitorId)
            ->orderBy('created_at')
            ->get()
            ->map(static fn (VisitorTraffic $row): array => [
                'event_id' => $row->event_id,
                'event_type' => $row->event_type ?? 'page_view',
                'path' => $row->path,
                'source_category' => $row->source_category,
                'device_type' => $row->device_type,
                'browser' => $row->browser,
                'os' => $row->os,
                'consent_mode' => $row->consent_mode,
                'consent_version' => $row->consent_version,
                'occurred_at' => $row->getRawOriginal('occurred_at') ?? $row->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $requestRecord = AnalyticsRightsRequest::create([
            'request_id' => (string) Str::uuid(),
            'request_type' => 'access',
            'identifier_hash' => $this->identifierHash($visitorId),
            'status' => 'fulfilled',
            'records_affected' => count($events),
            'requested_by_user_id' => $actingUserId,
            'requested_at' => $now,
            'fulfilled_at' => $now,
        ]);

        ActivityLogger::log(
            'analytics.rights_access',
            'Fulfilled analytics data access export request',
            ['request_id' => $requestRecord->request_id, 'records_affected' => count($events)]
        );

        return [
            'request_id' => $requestRecord->request_id,
            'exported_at' => $now->toIso8601String(),
            'record_count' => count($events),
            'events' => $events,
        ];
    }

    public function fulfillDeletionRequest(string $visitorId, ?int $actingUserId = null): AnalyticsRightsRequest
    {
        $now = CarbonImmutable::now('UTC');

        return DB::transaction(function () use ($visitorId, $actingUserId, $now): AnalyticsRightsRequest {
            $deletedCount = VisitorTraffic::query()
                ->where('visitor_id', $visitorId)
                ->delete();

            // Record ONLY a keyed HMAC hash and aggregate count — NEVER copy deleted data into ledger/audit log.
            $requestRecord = AnalyticsRightsRequest::create([
                'request_id' => (string) Str::uuid(),
                'request_type' => 'deletion',
                'identifier_hash' => $this->identifierHash($visitorId),
                'status' => 'fulfilled',
                'records_affected' => $deletedCount,
                'requested_by_user_id' => $actingUserId,
                'requested_at' => $now,
                'fulfilled_at' => $now,
            ]);

            ActivityLogger::log(
                'analytics.rights_deletion',
                "Fulfilled analytics data deletion request ({$deletedCount} records erased)",
                ['request_id' => $requestRecord->request_id, 'records_affected' => $deletedCount]
            );

            return $requestRecord;
        });
    }

    public function identifierHash(string $visitorId): string
    {
        $key = (string) config('app.key', 'famewoven-rights-fallback');

        return hash_hmac('sha256', 'rights:'.$visitorId, $key);
    }
}
