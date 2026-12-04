<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Events\QueryExecuted;
use OpenTelemetry\API\Common\Time\Clock;
use OpenTelemetry\API\Globals;
use OpenTelemetry\API\Trace\Span;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\API\Trace\TracerInterface;
use Throwable;

final class PerformanceTrace
{
    public static function tracer(): TracerInterface
    {
        return Globals::tracerProvider()->getTracer('famewoven.laravel');
    }

    public static function measure(string $name, Closure $callback): mixed
    {
        if (! config('performance.trace_requests') || ! Span::getCurrent()->isRecording()) {
            return $callback();
        }

        $span = self::tracer()->spanBuilder($name)->startSpan();
        $scope = $span->activate();

        try {
            return $callback();
        } catch (Throwable $error) {
            $span->setStatus(StatusCode::STATUS_ERROR);
            throw $error;
        } finally {
            $scope->detach();
            $span->end();
        }
    }

    public static function recordQuery(QueryExecuted $query): void
    {
        if (! Span::getCurrent()->isRecording() || $query->time === null) {
            return;
        }

        $end = Clock::getDefault()->now();
        preg_match('/\A\s*([a-z]+)/i', $query->sql, $matches);
        $operation = strtoupper($matches[1] ?? '');
        if (! in_array($operation, ['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'REPLACE', 'WITH', 'PRAGMA'], true)) {
            $operation = 'QUERY';
        }

        self::tracer()->spanBuilder($operation)
            ->setSpanKind(SpanKind::KIND_CLIENT)
            ->setAttribute('db.system.name', $query->connection->getDriverName())
            ->setAttribute('db.operation.name', $operation)
            ->setStartTimestamp($end - (int) round($query->time * 1_000_000))
            ->startSpan()
            ->end($end);
    }
}
