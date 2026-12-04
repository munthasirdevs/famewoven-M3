<?php

return [
    'dashboard_cache_store' => env('PERFORMANCE_DASHBOARD_CACHE_STORE'),
    'trace_requests' => env('PERFORMANCE_TRACE_REQUESTS', false),
    'rum_sample_rate' => max(0, min(1, (float) env('PERFORMANCE_RUM_SAMPLE_RATE', 0))),
];
