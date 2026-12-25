<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreatorApplicationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'submission_id' => $this->routeIs('creators.store') ? ['nullable', 'uuid'] : ['exclude'],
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
        ];
    }

    public function applicationAttributes(): array
    {
        $validated = $this->validated();
        $topics = collect($validated['topics'] ?? [])
            ->map(function ($topic) use ($validated) {
                if ($topic === 'Other' && ! empty($validated['topics_other'])) {
                    return 'Other: '.trim($validated['topics_other']);
                }

                return $topic;
            })
            ->filter()
            ->values()
            ->all();

        if ($topics === [] && ! empty($validated['topics_other'])) {
            $topics[] = 'Other: '.trim($validated['topics_other']);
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
        if ($preferredContact === 'Other' && ! empty($validated['preferred_contact_other'])) {
            $preferredContact = 'Other: '.trim($validated['preferred_contact_other']);
        }

        $niche = $validated['niche'] ?? ($topics !== [] ? implode(', ', $topics) : 'X Creator');

        return [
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
        ];
    }
}
