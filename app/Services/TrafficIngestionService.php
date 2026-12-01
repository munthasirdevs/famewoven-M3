<?php

namespace App\Services;

use App\Models\AnalyticsIngestionFailure;
use App\Models\AnalyticsQuarantinedEvent;
use App\Models\VisitorTraffic;
use App\Support\AnalyticsConsent;
use App\Support\PublicTrafficEvents;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

class TrafficIngestionService
{
    public const MAX_PAYLOAD_BYTES = 4096;

    public const PER_VISITOR_LIMIT_PER_MINUTE = 60;

    public const PER_ORIGIN_LIMIT_PER_MINUTE = 600;

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{status: string, record: ?VisitorTraffic, reason: ?string}
     */
    public function ingest(Request $request, array $attributes, bool $requireStrictEnvelope = false): array
    {
        if (AnalyticsConsent::signalsBlock($request) || AnalyticsConsent::choice($request) !== AnalyticsConsent::ANALYTICS) {
            return ['status' => 'declined', 'record' => null, 'reason' => 'consent_required'];
        }

        $siteId = is_string($attributes['site_id'] ?? null) ? trim($attributes['site_id']) : '';
        if ($siteId !== PublicTrafficEvents::SITE_ID) {
            $this->quarantine($attributes, 'forged_site');

            return ['status' => 'quarantined', 'record' => null, 'reason' => 'forged_site'];
        }

        $eventType = is_string($attributes['event_type'] ?? null) ? trim($attributes['event_type']) : '';
        if (! in_array($eventType, PublicTrafficEvents::EVENT_TYPES, true)) {
            $this->quarantine($attributes, 'unsupported_event');

            return ['status' => 'quarantined', 'record' => null, 'reason' => 'unsupported_event'];
        }

        $path = is_string($attributes['path'] ?? null) ? trim($attributes['path']) : '';
        if ($path === '' || strlen($path) > 255 || ! PublicTrafficEvents::isKnownPublicPath($path)) {
            $this->quarantine($attributes, 'invalid_path');

            return ['status' => 'quarantined', 'record' => null, 'reason' => 'invalid_path'];
        }

        $eventId = is_string($attributes['event_id'] ?? null) ? trim($attributes['event_id']) : '';
        if ($eventId === '' || ! Str::isUuid($eventId)) {
            if ($requireStrictEnvelope) {
                $this->quarantine($attributes, 'invalid_event_id');

                return ['status' => 'quarantined', 'record' => null, 'reason' => 'invalid_event_id'];
            }
            $eventId = (string) Str::uuid();
        }

        $occurredAt = $this->parseBoundedTimestamp($attributes['occurred_at'] ?? null);
        if ($occurredAt === null) {
            $this->quarantine($attributes, 'invalid_timestamp');

            return ['status' => 'quarantined', 'record' => null, 'reason' => 'invalid_timestamp'];
        }

        $visitorId = (string) ($attributes['visitor_id'] ?? '');
        if (! $this->admitTrafficRate($request, $visitorId, $siteId)) {
            $this->quarantine($attributes, 'spike_rate_limit');

            return ['status' => 'quarantined', 'record' => null, 'reason' => 'spike_rate_limit'];
        }

        try {
            $existing = VisitorTraffic::query()->where('event_id', $eventId)->first();
            if ($existing) {
                return ['status' => 'duplicate', 'record' => $existing, 'reason' => 'duplicate_event_id'];
            }

            $userAgent = $request->userAgent();
            $isInternal = $this->isInternalActor($request);
            $classification = VisitorTraffic::classifyTraffic($userAgent, $isInternal);
            $isKnownBot = $classification === VisitorTraffic::CLASS_KNOWN_BOT;

            $record = VisitorTraffic::create([
                'event_id' => $eventId,
                'event_type' => $eventType,
                'occurred_at' => $occurredAt->toDateTimeString(),
                'received_at' => Date::now('UTC')->toDateTimeString(),
                'source_category' => $attributes['source_category'] ?? 'direct',
                'consent_mode' => 'opt_in',
                'consent_version' => AnalyticsConsent::policyVersion(),
                'site_id' => $siteId,
                'visitor_id' => $visitorId,
                'session_id' => $attributes['session_id'] ?? null,
                'method' => $attributes['method'] ?? $request->method(),
                'path' => $path,
                'url' => $attributes['url'] ?? null,
                'referer' => $attributes['referer'] ?? null,
                'referer_domain' => $attributes['referer_domain'] ?? 'Direct / None',
                'ip_address' => VisitorTraffic::anonymizeIp($request->ip()),
                'device_type' => VisitorTraffic::analyticsDeviceType($userAgent),
                'browser' => VisitorTraffic::analyticsBrowser($userAgent),
                'os' => VisitorTraffic::analyticsOs($userAgent),
                'status_code' => (int) ($attributes['status_code'] ?? 200),
                'is_bot' => $isKnownBot,
                'traffic_classification' => $classification,
                'is_conversion' => in_array($eventType, PublicTrafficEvents::CONVERSION_TYPES, true),
            ]);

            return ['status' => 'accepted', 'record' => $record, 'reason' => null];
        } catch (UniqueConstraintViolationException) {
            $existing = VisitorTraffic::query()->where('event_id', $eventId)->first();

            return ['status' => 'duplicate', 'record' => $existing, 'reason' => 'duplicate_event_id'];
        } catch (Throwable $error) {
            $this->recordFailure('ingest', $error);

            return ['status' => 'failed', 'record' => null, 'reason' => 'storage_unavailable'];
        }
    }

    public function recordFailure(string $stage, Throwable $error): void
    {
        Log::warning('Traffic ingestion failure recorded.', [
            'stage' => $stage,
            'failure_type' => $error::class,
        ]);

        try {
            AnalyticsIngestionFailure::create([
                'stage' => substr($stage, 0, 40),
                'error_code' => substr(class_basename($error), 0, 64),
                'reason' => substr($error->getMessage() ?: 'Storage unavailable', 0, 255),
                'occurred_at' => Date::now('UTC'),
            ]);
        } catch (Throwable) {
            // Failure audit storage unavailable too; structured log preserves visibility.
        }
    }

    private function quarantine(array $attributes, string $reason): void
    {
        try {
            $encoded = json_encode($attributes, JSON_UNESCAPED_SLASHES) ?: '{}';
            AnalyticsQuarantinedEvent::create([
                'event_id' => is_string($attributes['event_id'] ?? null) ? substr($attributes['event_id'], 0, 64) : null,
                'site_id' => is_string($attributes['site_id'] ?? null) ? substr($attributes['site_id'], 0, 64) : null,
                'event_type' => is_string($attributes['event_type'] ?? null) ? substr($attributes['event_type'], 0, 40) : null,
                'path' => is_string($attributes['path'] ?? null) ? substr($attributes['path'], 0, 255) : null,
                'quarantine_reason' => substr($reason, 0, 64),
                'payload_digest' => hash('sha256', $encoded),
                'quarantined_at' => Date::now('UTC'),
            ]);
        } catch (Throwable $error) {
            $this->recordFailure('quarantine', $error);
        }
    }

    private function admitTrafficRate(Request $request, string $visitorId, string $siteId): bool
    {
        $visitorKey = 'traffic:visitor:'.hash('sha256', $siteId.'|'.$visitorId);
        if (RateLimiter::tooManyAttempts($visitorKey, self::PER_VISITOR_LIMIT_PER_MINUTE)) {
            return false;
        }

        $originKey = 'traffic:origin:'.hash('sha256', $siteId.'|'.($request->ip() ?? 'unknown'));
        if (RateLimiter::tooManyAttempts($originKey, self::PER_ORIGIN_LIMIT_PER_MINUTE)) {
            return false;
        }

        RateLimiter::hit($visitorKey, 60);
        RateLimiter::hit($originKey, 60);

        return true;
    }

    private function parseBoundedTimestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            $parsed = CarbonImmutable::parse($value, 'UTC')->setTimezone('UTC');
        } catch (Throwable) {
            return null;
        }

        $now = CarbonImmutable::now('UTC');
        if ($parsed->greaterThan($now->addMinutes(5)) || $parsed->lessThan($now->subHours(24))) {
            return null;
        }

        return $parsed;
    }

    private function isInternalActor(Request $request): bool
    {
        if ($request->headers->get('X-Famewoven-Internal') === '1') {
            return true;
        }

        $user = $request->user();

        return $user !== null && $user->staffRole() !== null;
    }
}
