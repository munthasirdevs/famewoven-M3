<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreatorApplicationRequest;
use App\Http\Requests\StrategyInquiryRequest;
use App\Models\CreatorApplication;
use App\Models\StrategyCall;
use App\Services\ActivityLogger;
use App\Support\PublicTrafficEvents;
use App\Support\SiteConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class InquiryController extends Controller
{
    public function showContact(Request $request)
    {
        $service = old('service', $request->query('service'));

        return view('contact', [
            'service' => is_string($service) && isset(config('service_catalog')[$service]) ? $service : null,
            'goals' => StrategyInquiryRequest::GOALS,
            'budgets' => StrategyInquiryRequest::BUDGETS,
            'siteEmail' => SiteConfig::contactEmail(),
            'sitePhone' => SiteConfig::contactPhone(),
            'siteWhatsapp' => SiteConfig::whatsappDigits(),
            'siteResponseTime' => SiteConfig::responseTimeLabel(),
        ]);
    }

    public function storeStrategyCall(Request $request, StrategyInquiryRequest $inquiry)
    {
        $call = StrategyCall::firstOrCreate(
            ['submission_id' => $inquiry->validated('submission_id') ?? (string) Str::uuid()],
            $inquiry->safe()->except('submission_id'),
        );

        if ($call->wasRecentlyCreated) {
            ActivityLogger::log(
                'inquiry.strategy_call',
                "New Strategy Call request from {$call->name} ({$call->company_name})",
                [
                    'id' => $call->id,
                    'name' => $call->name,
                    'company' => $call->company_name,
                    'email' => $call->email,
                    'budget' => $call->budget,
                    'goal' => $call->goal,
                ]
            );
        }

        $ticket = 'FW-STRATEGY-' . $call->created_at->year . '-' . str_pad((string)$call->id, 4, '0', STR_PAD_LEFT);

        $request->attributes->set(PublicTrafficEvents::INQUIRY_ACCEPTED, $call->wasRecentlyCreated);
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Brief Received.',
                'ticket' => $ticket,
            ]);
        }

        return redirect()->route('contact')->with('success', 'Brief Received.');
    }

    public function showCreators()
    {
        return view('creators');
    }

    public function storeCreatorApplication(Request $request, CreatorApplicationRequest $submission)
    {
        $application = CreatorApplication::firstOrCreate(
            ['submission_id' => $submission->validated('submission_id') ?? (string) Str::uuid()],
            $submission->applicationAttributes(),
        );

        if ($application->wasRecentlyCreated) {
            ActivityLogger::log(
                'inquiry.creator_application',
                "New Creator Application from {$application->name} (@{$application->handle})",
                [
                    'id' => $application->id,
                    'name' => $application->name,
                    'platform' => $application->platform,
                    'handle' => $application->handle,
                    'niche' => $application->niche,
                    'audience_size' => $application->audience_size,
                ]
            );
        }

        $request->attributes->set(PublicTrafficEvents::INQUIRY_ACCEPTED, $application->wasRecentlyCreated);
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Application Received.',
                'application_id' => $application->id,
            ]);
        }

        return redirect()->route('creators')->with('success', 'Application Received.');
    }
}
