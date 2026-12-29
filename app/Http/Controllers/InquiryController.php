<?php

namespace App\Http\Controllers;

use App\Enums\Portal;
use App\Http\Requests\CreatorApplicationRequest;
use App\Http\Requests\StrategyInquiryRequest;
use App\Models\CreatorApplication;
use App\Models\StrategyCall;
use App\Services\ActivityLogger;
use App\Support\LaunchEstimate;
use App\Support\PageAccess;
use App\Support\PublicTrafficEvents;
use App\Support\SiteConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class InquiryController extends Controller
{
    public function showContact(Request $request)
    {
        $estimate = LaunchEstimate::fromQuery($request->query());
        $service = old('service', $estimate['service'] ?? $request->query('service'));

        return view('contact', [
            'estimate' => $estimate,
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
        if ($request->routeIs('collaboration.brand')) {
            return $this->continueToSignup($request, Portal::Client, $inquiry->safe()->only(['name', 'email']), [
                'ticket' => $ticket, 'message' => 'Brand brief received.',
            ]);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Brief Received.',
                'ticket' => $ticket,
            ]);
        }

        return redirect()->route('contact')->with('success', 'Brief Received.');
    }

    public function showCollaboration(Request $request)
    {
        $brand = $request->query('for') === 'brands';

        return view('collaboration', [
            'brand' => $brand,
            'portal' => $brand ? Portal::Client : Portal::Influencer,
        ]);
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

        // Only the browser that created the application may pass it into onboarding.
        if ($application->wasRecentlyCreated) {
            $request->session()->put('creator_submission', $application->submission_id);
        } elseif ($request->session()->get('creator_submission') !== $application->submission_id) {
            $request->session()->forget('creator_submission');
        }

        return $this->continueToSignup($request, Portal::Influencer, $submission->safe()->only(['name', 'email']), [
            'message' => 'Application Received.', 'application_id' => $application->id,
        ]);
    }

    private function continueToSignup(Request $request, Portal $portal, array $identity, array $receipt)
    {
        $signup = $portal->routeName('signup');
        $next = null;
        if (PageAccess::state($signup) === 'live') {
            // Only carry the current sender's fields. Never expose a stored record by submission ID.
            $request->session()->flash('collaboration.'.$portal->value, $identity);
            $next = route($signup);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'next' => $next] + $receipt);
        }

        if ($next) {
            return redirect()->to($next);
        }

        return redirect()->route('creators', $portal === Portal::Client ? ['for' => 'brands'] : [])
            ->with('success', $receipt['message']);
    }
}
