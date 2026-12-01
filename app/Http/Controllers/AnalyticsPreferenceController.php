<?php

namespace App\Http\Controllers;

use App\Support\AnalyticsConsent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnalyticsPreferenceController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $choice = $request->validate([
            'choice' => ['required', 'string', Rule::in(AnalyticsConsent::CHOICES)],
        ])['choice'];

        $response = response()->json(['choice' => $choice], headers: ['Cache-Control' => 'no-store, private'])
            ->withCookie(AnalyticsConsent::issue($request, $choice));

        if ($choice === AnalyticsConsent::ESSENTIAL || AnalyticsConsent::signalsBlock($request)) {
            $response->withCookie(AnalyticsConsent::expireVisitor($request));
        }

        return $response;
    }
}
