<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Models\AnalyticsIngestionFailure;
use App\Models\AnalyticsQuarantinedEvent;
use App\Models\User;
use App\Models\VisitorTraffic;
use App\Services\TrafficIngestionService;
use App\Support\AnalyticsConsent;
use App\Support\PublicTrafficEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class TrafficIngestionAndBotsTest extends TestCase
{
    use RefreshDatabase;

    public function test_consented_repeated_event_copies_produce_one_event_and_withdrawal_stops_future_collection(): void
    {
        $this->withCredentials();
        $pref = $this->postJson(route('privacy.analytics-preference'), ['choice' => 'analytics'])->assertOk();
        $this->withUnencryptedCookie(AnalyticsConsent::COOKIE_NAME, $pref->getCookie(AnalyticsConsent::COOKIE_NAME, false)->getValue());

        $eventId = (string) Str::uuid();
        $payload = [
            'event_id' => $eventId,
            'site_id' => PublicTrafficEvents::SITE_ID,
            'event_type' => 'page_view',
            'path' => '/about',
            'occurred_at' => now('UTC')->toIso8601String(),
        ];

        $first = $this->postJson(route('traffic.collect'), $payload)->assertCreated()
            ->assertJsonPath('status', 'accepted')
            ->assertJsonPath('event_id', $eventId);
        $this->withUnencryptedCookie(AnalyticsConsent::VISITOR_COOKIE, $first->getCookie(AnalyticsConsent::VISITOR_COOKIE, false)->getValue());

        $this->postJson(route('traffic.collect'), $payload)->assertOk()->assertJsonPath('status', 'duplicate');
        $this->postJson(route('traffic.collect'), $payload)->assertOk()->assertJsonPath('status', 'duplicate');
        $this->assertDatabaseCount('visitor_traffic', 1);

        // Middleware retries with the same X-Analytics-Event-Id also deduplicate.
        $mwEventId = (string) Str::uuid();
        $this->withHeaders(['X-Analytics-Event-Id' => $mwEventId])->get('/work')->assertOk();
        $this->withHeaders(['X-Analytics-Event-Id' => $mwEventId])->get('/work')->assertOk();
        $this->assertDatabaseCount('visitor_traffic', 2);

        // Withdraw consent -> future telemetry and page views must stop immediately.
        $withdrawn = $this->postJson(route('privacy.analytics-preference'), ['choice' => 'essential'])->assertOk();
        $this->withUnencryptedCookie(AnalyticsConsent::COOKIE_NAME, $withdrawn->getCookie(AnalyticsConsent::COOKIE_NAME, false)->getValue());

        $this->postJson(route('traffic.collect'), [
            ...$payload,
            'event_id' => (string) Str::uuid(),
        ])->assertOk()->assertJsonPath('status', 'declined');
        $this->get('/insights')->assertOk();
        $this->assertDatabaseCount('visitor_traffic', 2);
    }

    public function test_forged_site_invalid_timestamp_oversize_and_private_paths_are_quarantined(): void
    {
        $this->optIn();

        // Forged unrelated site ID
        $this->postJson(route('traffic.collect'), [
            'event_id' => (string) Str::uuid(),
            'site_id' => 'unrelated-evil-site',
            'event_type' => 'page_view',
            'path' => '/about',
            'occurred_at' => now('UTC')->toIso8601String(),
        ])->assertForbidden()->assertJsonPath('reason', 'forged_site');

        // Future / expired timestamp
        $this->postJson(route('traffic.collect'), [
            'event_id' => (string) Str::uuid(),
            'site_id' => PublicTrafficEvents::SITE_ID,
            'event_type' => 'page_view',
            'path' => '/about',
            'occurred_at' => now('UTC')->addHours(2)->toIso8601String(),
        ])->assertStatus(422)->assertJsonPath('reason', 'invalid_timestamp');

        // Private path injection attempt
        $this->postJson(route('traffic.collect'), [
            'event_id' => (string) Str::uuid(),
            'site_id' => PublicTrafficEvents::SITE_ID,
            'event_type' => 'page_view',
            'path' => '/admin/dashboard',
            'occurred_at' => now('UTC')->toIso8601String(),
        ])->assertStatus(422)->assertJsonPath('reason', 'invalid_path');

        // Oversized payload
        $this->postJson(route('traffic.collect'), [
            'event_id' => (string) Str::uuid(),
            'site_id' => PublicTrafficEvents::SITE_ID,
            'event_type' => 'page_view',
            'path' => '/about',
            'occurred_at' => now('UTC')->toIso8601String(),
            'junk' => str_repeat('A', 5000),
        ])->assertStatus(413)->assertJsonPath('reason', 'oversized_payload');

        $this->assertDatabaseCount('visitor_traffic', 0);
        $this->assertDatabaseHas('analytics_quarantined_events', ['quarantine_reason' => 'forged_site']);
        $this->assertDatabaseHas('analytics_quarantined_events', ['quarantine_reason' => 'invalid_timestamp']);
        $this->assertDatabaseHas('analytics_quarantined_events', ['quarantine_reason' => 'invalid_path']);
    }

    public function test_abusive_spike_is_quarantined_and_storage_outage_is_recorded_without_breaking_pages(): void
    {
        $this->optIn();
        $first = $this->postJson(route('traffic.collect'), [
            'event_id' => (string) Str::uuid(),
            'site_id' => PublicTrafficEvents::SITE_ID,
            'event_type' => 'page_view',
            'path' => '/about',
            'occurred_at' => now('UTC')->toIso8601String(),
        ])->assertCreated();
        $cookieValue = $first->getCookie(AnalyticsConsent::VISITOR_COOKIE, false)->getValue();
        $this->withUnencryptedCookie(AnalyticsConsent::VISITOR_COOKIE, $cookieValue);
        $visitorToken = VisitorTraffic::query()->sole()->visitor_id;

        $visitorKey = 'traffic:visitor:'.hash('sha256', PublicTrafficEvents::SITE_ID.'|'.$visitorToken);
        for ($i = 0; $i < TrafficIngestionService::PER_VISITOR_LIMIT_PER_MINUTE; $i++) {
            RateLimiter::hit($visitorKey, 60);
        }

        $this->postJson(route('traffic.collect'), [
            'event_id' => (string) Str::uuid(),
            'site_id' => PublicTrafficEvents::SITE_ID,
            'event_type' => 'page_view',
            'path' => '/about',
            'occurred_at' => now('UTC')->toIso8601String(),
        ])->assertStatus(429)->assertJsonPath('reason', 'spike_rate_limit');

        $this->assertDatabaseHas('analytics_quarantined_events', [
            'quarantine_reason' => 'spike_rate_limit',
        ]);
    }

    public function test_storage_outage_records_ingestion_failure_without_breaking_pages(): void
    {
        $this->optIn();

        // Storage outage during event write logs to analytics_ingestion_failures without breaking public page.
        Schema::drop('visitor_traffic');
        $this->get('/about')->assertOk();
        $this->assertGreaterThanOrEqual(1, AnalyticsIngestionFailure::count());
        $this->assertDatabaseHas('analytics_ingestion_failures', ['stage' => 'ingest']);
    }

    public function test_bot_uncertain_internal_and_human_classifications_are_transparent_and_never_ban_accounts(): void
    {
        $this->optIn();

        // Standard browser -> human
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0.0.0 Safari/537.36'])
            ->get('/')->assertOk();

        // Explicit crawler -> known_bot
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'])
            ->get('/about')->assertOk();

        // Headless/CLI ambiguous UA -> uncertain (not falsely labeled known_bot)
        $this->withHeaders(['User-Agent' => 'curl/8.4.0'])
            ->get('/work')->assertOk();

        // Fast legitimate browsing is NOT classified as a bot
        for ($i = 0; $i < 5; $i++) {
            $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Safari/537.36'])
                ->get('/insights')->assertOk();
        }

        // Staff user browsing public page -> internal (excluded from public human metrics)
        $staff = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'status' => 'active',
            'password' => Hash::make('Secret123!'),
        ]);
        $this->actingAsInPortal($staff, Portal::Admin);
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/131.0.0.0'])
            ->get('/collaboration')->assertOk();

        $this->assertTrue($staff->fresh()->isActive());
        $this->assertDatabaseHas('visitor_traffic', ['path' => '/', 'traffic_classification' => VisitorTraffic::CLASS_HUMAN, 'is_bot' => false]);
        $this->assertDatabaseHas('visitor_traffic', ['path' => '/about', 'traffic_classification' => VisitorTraffic::CLASS_KNOWN_BOT, 'is_bot' => true]);
        $this->assertDatabaseHas('visitor_traffic', ['path' => '/work', 'traffic_classification' => VisitorTraffic::CLASS_UNCERTAIN, 'is_bot' => false]);
        $this->assertDatabaseHas('visitor_traffic', ['path' => '/collaboration', 'traffic_classification' => VisitorTraffic::CLASS_INTERNAL, 'is_bot' => false]);
        $this->assertSame(6, VisitorTraffic::verifiedHumans()->count());
        $this->assertSame(1, VisitorTraffic::knownBots()->count());
        $this->assertSame(1, VisitorTraffic::uncertain()->count());
        $this->assertSame(1, VisitorTraffic::internal()->count());
    }

    private function optIn(): void
    {
        $this->withCredentials();
        $pref = $this->postJson(route('privacy.analytics-preference'), ['choice' => 'analytics'])->assertOk();
        $this->withUnencryptedCookie(AnalyticsConsent::COOKIE_NAME, $pref->getCookie(AnalyticsConsent::COOKIE_NAME, false)->getValue());
    }
}
