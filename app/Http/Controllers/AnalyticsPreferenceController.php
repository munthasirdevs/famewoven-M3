<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsConsentRecord;
use App\Support\AnalyticsConsent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class AnalyticsPreferenceController extends Controller
{
    public function status(Request $request): JsonResponse
    {
        return response()->json([
            'choice' => AnalyticsConsent::choice($request),
            'blocked' => AnalyticsConsent::signalsBlock($request),
            'csrf_token' => $request->session()->token(),
        ], headers: ['Cache-Control' => 'no-store, private']);
    }

    public function __invoke(Request $request): JsonResponse
    {
        $choice = $request->validate([
            'choice' => ['required', 'string', Rule::in(AnalyticsConsent::CHOICES)],
        ])['choice'];

        $blockedBySignal = AnalyticsConsent::signalsBlock($request);
        $effectiveChoice = $blockedBySignal ? AnalyticsConsent::ESSENTIAL : $choice;
        $decidedAt = now('UTC');
        $policyVersion = AnalyticsConsent::policyVersion();

        try {
            AnalyticsConsentRecord::create([
                'record_id' => (string) Str::uuid(),
                'purpose' => 'analytics',
                'decision' => $effectiveChoice,
                'policy_version' => $policyVersion,
                'signal_state' => $blockedBySignal ? 'browser_signal_override' : 'explicit_choice',
                'decided_at' => $decidedAt,
            ]);
        } catch (Throwable $error) {
            Log::warning('Analytics consent could not be recorded.', ['failure_type' => $error::class]);

            if ($effectiveChoice === AnalyticsConsent::ESSENTIAL) {
                return response()->json([
                    'choice' => AnalyticsConsent::ESSENTIAL,
                    'policy_version' => $policyVersion,
                    'recorded_at' => $decidedAt->toIso8601String(),
                    'audit_recorded' => false,
                    'message' => 'Essential only is saved in this browser. Famewoven could not write the consent history while database access is unavailable.',
                ], headers: ['Cache-Control' => 'no-store, private'])
                    ->withCookie(AnalyticsConsent::issue($request, AnalyticsConsent::ESSENTIAL))
                    ->withCookie(AnalyticsConsent::expireVisitor($request));
            }

            return response()->json([
                'message' => 'Famewoven could not save your analytics consent right now. Analytics remains off. Please retry after database access is restored.',
            ], 503, ['Cache-Control' => 'no-store, private']);
        }

        $response = response()->json([
            'choice' => $effectiveChoice,
            'policy_version' => $policyVersion,
            'recorded_at' => $decidedAt->toIso8601String(),
            'audit_recorded' => true,
        ], headers: ['Cache-Control' => 'no-store, private'])
            ->withCookie(AnalyticsConsent::issue($request, $effectiveChoice));

        if ($effectiveChoice === AnalyticsConsent::ESSENTIAL) {
            $response->withCookie(AnalyticsConsent::expireVisitor($request));
        }

        return $response;
    }
}
