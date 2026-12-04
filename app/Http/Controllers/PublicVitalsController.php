<?php

namespace App\Http\Controllers;

use App\Support\AnalyticsConsent;
use App\Support\PublicTrafficEvents;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class PublicVitalsController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_if(config('performance.rum_sample_rate') <= 0, 404);
        abort_if(strlen($request->getContent()) > 1024, 413);

        if (AnalyticsConsent::signalsBlock($request) || AnalyticsConsent::choice($request) !== AnalyticsConsent::ANALYTICS) {
            return response()->noContent();
        }

        $metric = $request->validate([
            'page' => ['required', 'string', 'max:100',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && ! PublicTrafficEvents::isKnownPublicPath($value)) {
                        $fail('The page is outside public performance monitoring.');
                    }
                }],
            'metric' => ['required', Rule::in(['LCP', 'INP', 'CLS', 'TTFB'])],
            'value' => ['required', 'numeric', 'min:0', 'max:'.($request->input('metric') === 'CLS' ? 100 : 300000)],
            'network' => ['required', Rule::in(['wifi', 'ethernet', 'slow-2g', '2g', '3g', '4g', 'unknown'])],
        ]);

        $metric['value'] += 0;
        Log::channel('performance')->info('web-vital', $metric);

        return response()->noContent();
    }
}
