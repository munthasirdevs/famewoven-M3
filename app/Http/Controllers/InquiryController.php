<?php

namespace App\Http\Controllers;

use App\Models\StrategyCall;
use App\Models\CreatorApplication;
use App\Services\ActivityLogger;
use App\Support\PublicTrafficEvents;
use App\Support\SiteConfig;
use Illuminate\Http\Request;

class InquiryController extends Controller
{
    public function showContact()
    {
        return view('contact', [
            'siteEmail' => SiteConfig::contactEmail(),
            'sitePhone' => SiteConfig::contactPhone(),
            'siteWhatsapp' => SiteConfig::whatsappDigits(),
            'siteResponseTime' => SiteConfig::responseTimeLabel(),
        ]);
    }

    public function storeStrategyCall(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'company_name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|max:50',
            'goal' => 'required|string|max:255',
            'budget' => 'required|string|max:255',
            'details' => 'required|string',
        ]);

        $call = StrategyCall::create($validated);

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

        $ticket = 'FW-STRATEGY-' . now()->year . '-' . str_pad((string)$call->id, 4, '0', STR_PAD_LEFT);

        $request->attributes->set(PublicTrafficEvents::INQUIRY_ACCEPTED, $call->exists);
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

    public function storeCreatorApplication(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'platform' => 'nullable|string|max:50',
            'handle' => 'required|string|max:255',
            'profile_link' => 'nullable|url|max:500',
            'follower_count' => 'required_without:audience_size|nullable|integer|min:0|max:1000000000',
            'niche' => 'nullable|string|max:255',
            'audience_size' => 'required_without:follower_count|nullable|string|max:100',
            'topics' => 'nullable|array',
            'topics.*' => 'string|max:100',
            'topics_other' => 'nullable|string|max:255',
            'email' => 'required|email|max:255',
            'preferred_contact' => 'required_without:audience_size|nullable|string|max:100',
            'preferred_contact_other' => 'nullable|string|max:255',
            'alternate_contact' => 'nullable|string|max:255',
            'availability' => 'nullable|string|max:100',
            'rate_currency' => 'nullable|string|max:20',
            'rate_dedicated_post' => 'nullable|numeric|min:0|max:9999999',
            'rate_thread' => 'nullable|numeric|min:0|max:9999999',
            'rate_quote_post' => 'nullable|numeric|min:0|max:9999999',
            'rate_repost' => 'nullable|numeric|min:0|max:9999999',
            'rate_notes' => 'nullable|string|max:2000',
        ]);

        $topics = collect($validated['topics'] ?? [])
            ->map(function ($topic) use ($validated) {
                if ($topic === 'Other' && !empty($validated['topics_other'])) {
                    return 'Other: ' . trim($validated['topics_other']);
                }
                return $topic;
            })
            ->filter()
            ->values()
            ->all();

        if ($topics === [] && !empty($validated['topics_other'])) {
            $topics[] = 'Other: ' . trim($validated['topics_other']);
        }

        $followerCount = isset($validated['follower_count']) ? (int) $validated['follower_count'] : null;
        $audienceSize = $validated['audience_size'] ?? match (true) {
            $followerCount === null => 'Unspecified',
            $followerCount < 15000 => '3k-15k',
            $followerCount < 75000 => '15k-75k',
            $followerCount < 250000 => '75k-250k',
            default => '250k+',
        };

        $preferredContact = $validated['preferred_contact'] ?? null;
        if ($preferredContact === 'Other' && !empty($validated['preferred_contact_other'])) {
            $preferredContact = 'Other: ' . trim($validated['preferred_contact_other']);
        }

        $niche = $validated['niche'] ?? ($topics !== [] ? implode(', ', $topics) : 'X Creator');

        $application = CreatorApplication::create([
            'name' => $validated['name'],
            'platform' => $validated['platform'] ?? 'x',
            'handle' => $validated['handle'],
            'profile_link' => $validated['profile_link'] ?? null,
            'niche' => mb_substr($niche, 0, 100),
            'topics' => $topics !== [] ? $topics : null,
            'audience_size' => $audienceSize,
            'follower_count' => $followerCount,
            'email' => $validated['email'],
            'preferred_contact' => $preferredContact,
            'alternate_contact' => $validated['alternate_contact'] ?? null,
            'availability' => $validated['availability'] ?? null,
            'rate_currency' => $validated['rate_currency'] ?? null,
            'rate_dedicated_post' => $validated['rate_dedicated_post'] ?? null,
            'rate_thread' => $validated['rate_thread'] ?? null,
            'rate_quote_post' => $validated['rate_quote_post'] ?? null,
            'rate_repost' => $validated['rate_repost'] ?? null,
            'rate_notes' => $validated['rate_notes'] ?? null,
        ]);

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

        $request->attributes->set(PublicTrafficEvents::INQUIRY_ACCEPTED, $application->exists);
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
