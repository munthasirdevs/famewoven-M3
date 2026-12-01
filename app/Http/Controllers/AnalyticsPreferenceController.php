<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsConsentRecord;
use App\Support\AnalyticsConsent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AnalyticsPreferenceController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $choice = $request->validate([
            'choice' => ['required', 'string', Rule::in(AnalyticsConsent::CHOICES)],
        ])['choice'];

        $blockedBySignal = AnalyticsConsent::signalsBlock($request);
        $effectiveChoice = $blockedBySignal ? AnalyticsConsent::ESSENTIAL : $choice;
        $decidedAt = now('UTC');
        $policyVersion = AnalyticsConsent::policyVersion();

        AnalyticsConsentRecord::create([
            'record_id' => (string) Str::uuid(),
            'purpose' => 'analytics',
            'decision' => $effectiveChoice,
            'policy_version' => $policyVersion,
            'signal_state' => $blockedBySignal ? 'browser_signal_override' : 'explicit_choice',
            'decided_at' => $decidedAt,
        ]);

        $response = response()->json([
            'choice' => $effectiveChoice,
            'policy_version' => $policyVersion,
            'recorded_at' => $decidedAt->toIso8601String(),
        ], headers: ['Cache-Control' => 'no-store, private'])
            ->withCookie(AnalyticsConsent::issue($request, $effectiveChoice));

        if ($effectiveChoice === AnalyticsConsent::ESSENTIAL) {
            $response->withCookie(AnalyticsConsent::expireVisitor($request));
        }

        return $response;
    }
}
