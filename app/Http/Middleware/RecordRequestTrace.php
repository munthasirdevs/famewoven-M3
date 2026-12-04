<?php

namespace App\Http\Middleware;

use App\Support\PerformanceTrace;
use Closure;
use Illuminate\Http\Request;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RecordRequestTrace
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('performance.trace_requests')) {
            return $next($request);
        }

        $parent = TraceContextPropagator::getInstance()->extract([
            'traceparent' => $request->header('traceparent'),
            'tracestate' => $request->header('tracestate'),
        ]);
        $method = $request->getMethod();
        $span = PerformanceTrace::tracer()->spanBuilder($method)
            ->setParent($parent)
            ->setSpanKind(SpanKind::KIND_SERVER)
            ->setAttribute('http.request.method', $method)
            ->startSpan();
        $scope = $span->activate();

        try {
            $response = $next($request);
            $status = $response->getStatusCode();
            $span->setAttribute('http.response.status_code', $status);
            if ($status >= 500) {
                $span->setStatus(StatusCode::STATUS_ERROR);
            }

            return $response;
        } catch (Throwable $error) {
            $span->setStatus(StatusCode::STATUS_ERROR);
            throw $error;
        } finally {
            if ($request->route() !== null) {
                $route = '/'.ltrim($request->route()->uri(), '/');
                $span->setAttribute('http.route', $route);
                $span->updateName("{$method} {$route}");
            }
            $scope->detach();
            $span->end();
        }
    }
}
