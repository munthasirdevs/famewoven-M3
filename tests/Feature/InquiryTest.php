<?php

namespace Tests\Feature;

use App\Models\StrategyCall;
use App\Models\CreatorApplication;
use App\Models\NewsletterSubscription;
use App\Models\ActivityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InquiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_page_renders_successfully(): void
    {
        $response = $this->get('/contact');
        $response->assertStatus(200);
        $response->assertSee('What should your campaign achieve?', false);
        foreach (['Not Sure Yet', 'Under $2K', '$2K to $5K', '$5K to $10K', '$10K to $20K', '$20K+'] as $budget) {
            $response->assertSee($budget, false);
        }
    }

    public function test_strategy_call_submission_validates_required_fields(): void
    {
        $response = $this->postJson('/contact', []);
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name', 'company_name', 'email', 'phone', 'goal', 'budget', 'details']);
    }

    public function test_strategy_call_submission_saves_to_database(): void
    {
        $payload = [
            'name' => 'Safwan Ahmed',
            'company_name' => 'Aura Goods Ltd',
            'email' => 'safwan@auragoods.com',
            'phone' => '+880 1700 000000',
            'goal' => 'ecommerce-sales',
            'budget' => '$5K to $10K',
            'details' => 'Scaling our luxury apparel brand across high-reach fashion creators on X.',
        ];

        $response = $this->postJson('/contact', $payload);
        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'message' => 'Brief Received.',
        ]);

        $this->assertDatabaseHas('strategy_calls', [
            'email' => 'safwan@auragoods.com',
            'company_name' => 'Aura Goods Ltd',
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'event' => 'inquiry.strategy_call',
        ]);
    }

    public function test_creators_page_renders_successfully(): void
    {
        $response = $this->get('/collaboration');
        $response->assertStatus(200);
        $response->assertSeeInOrder(['For creators', 'For brands', 'Your creator profile',
            'Your name or creator name', 'How we reach you', 'Formats and rates'], false)
            ->assertSee(route('creators.store'), false)
            ->assertSee(route('portal.influencer.login'), false)
            ->assertDontSee('id="brand-brief-form"', false);
        $this->get('/creators')->assertStatus(301)->assertRedirect('/collaboration');
        $this->get('/collaboration?for=brands')->assertOk()
            ->assertSee('id="brand-brief-form"', false)->assertSee(route('portal.client.login'), false)
            ->assertDontSee('id="creator-apply-form"', false);
    }

    public function test_creator_application_submission_validates_required_fields(): void
    {
        $response = $this->postJson('/collaboration/creator', []);
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name', 'handle', 'follower_count', 'email', 'preferred_contact']);
    }

    public function test_creator_can_combine_listed_and_custom_topics_without_an_extra_checkbox(): void
    {
        $payload = [
            'name' => 'Sample creator', 'email' => 'topics@example.test', 'handle' => '@topics',
            'follower_count' => 1250, 'preferred_contact' => 'Email',
            'topics' => ['AI', 'SaaS'], 'topics_other' => 'Developer tools',
        ];
        $this->postJson('/collaboration/creator', $payload)->assertOk();
        $record = CreatorApplication::where('email', $payload['email'])->sole();
        $this->assertSame(['AI', 'SaaS', 'Other: Developer tools'], $record->topics);
        $this->assertSame('Under 3k', $record->audience_size);
    }

    public function test_creator_application_submission_saves_to_database(): void
    {
        $payload = [
            'name' => 'Nabila Tech',
            'platform' => 'x',
            'handle' => '@nabilatech',
            'profile_link' => 'https://x.com/nabilatech',
            'follower_count' => 12500,
            'topics' => ['AI', 'SaaS', 'Other'],
            'topics_other' => 'Developer tools',
            'email' => 'nabila@creators.com',
            'preferred_contact' => 'X DM',
            'alternate_contact' => 'Telegram @nabiladev',
            'availability' => 'Open now',
            'rate_currency' => 'USD',
            'rate_dedicated_post' => 500,
            'rate_thread' => 850,
            'rate_quote_post' => 250,
            'rate_repost' => 0,
            'rate_notes' => '5-post thread + quote boost',
        ];

        $response = $this->postJson('/collaboration/creator', $payload);
        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'message' => 'Application Received.',
        ]);

        $this->assertDatabaseHas('creator_applications', [
            'email' => 'nabila@creators.com',
            'handle' => '@nabilatech',
            'follower_count' => 12500,
            'preferred_contact' => 'X DM',
            'availability' => 'Open now',
            'rate_currency' => 'USD',
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'event' => 'inquiry.creator_application',
        ]);
    }

    public function test_newsletter_subscription_validates_email(): void
    {
        $response = $this->postJson('/subscribe', []);
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['email']);
    }

    public function test_newsletter_subscription_saves_to_database(): void
    {
        $response = $this->postJson('/subscribe', [
            'email' => 'growth@startup.io',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'message' => 'Successfully subscribed to Famewoven Insights.',
        ]);

        $this->assertDatabaseHas('newsletter_subscriptions', [
            'email' => 'growth@startup.io',
            'status' => 'subscribed',
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'event' => 'inquiry.newsletter',
        ]);
    }
}
