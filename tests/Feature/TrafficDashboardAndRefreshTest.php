<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VisitorTraffic;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class TrafficDashboardAndRefreshTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'Telemetry Director',
            'email' => 'telemetry.director@famewoven.com',
            'password' => Hash::make('Secret123!'),
            'role' => User::ROLE_ADMIN,
            'status' => 'active',
        ]);
    }

    public function test_metric_definitions_thirty_minute_sessions_five_minute_activity_and_unavailable_visitors(): void
    {
        $now = CarbonImmutable::parse('2026-06-10 12:00:00', 'UTC');
        $this->travelTo($now);

        $visitor = 'fw_'.str_repeat('a', 28);
        // Same visitor at t-50m, t-40m (same session 1), and t-2m (gap 38m > 30m -> new session 2 & inside 5m recent activity)
        $this->seedEvent(['visitor_id' => $visitor, 'event_type' => 'page_view', 'path' => '/', 'occurred_at' => $now->subMinutes(50), 'received_at' => $now->subMinutes(50)->addSeconds(2), 'created_at' => $now->subMinutes(50)]);
        $this->seedEvent(['visitor_id' => $visitor, 'event_type' => 'page_view', 'path' => '/about', 'occurred_at' => $now->subMinutes(40), 'received_at' => $now->subMinutes(40), 'created_at' => $now->subMinutes(40)]);
        $this->seedEvent(['visitor_id' => $visitor, 'event_type' => 'page_view', 'path' => '/work', 'occurred_at' => $now->subMinutes(2), 'received_at' => $now->subMinutes(2)->addSeconds(3), 'created_at' => $now->subMinutes(2)]);
        // Conversion event (still part of session 2 and 5m recent activity, but NOT a page_view!)
        $this->seedEvent(['visitor_id' => $visitor, 'event_type' => 'inquiry_submitted', 'path' => '/contact', 'is_conversion' => true, 'occurred_at' => $now->subMinute(), 'received_at' => $now->subMinute()->addSeconds(4), 'created_at' => $now->subMinute()]);
        // Internal staff traffic excluded from public counts
        $this->seedEvent(['visitor_id' => 'fw_'.str_repeat('i', 28), 'event_type' => 'page_view', 'path' => '/insights', 'traffic_classification' => VisitorTraffic::CLASS_INTERNAL, 'occurred_at' => $now->subMinute(), 'received_at' => $now->subMinute(), 'created_at' => $now->subMinute()]);

        $snapshot = $this->actingAsWithMfa($this->admin)
            ->getJson(route('admin.traffic.snapshot', ['period' => '30d', 'timezone' => 'UTC']))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $snapshot->assertJsonPath('kpis.total_pageviews', 3)
            ->assertJsonPath('kpis.unique_visitors', 1)
            ->assertJsonPath('kpis.total_sessions', 2)
            ->assertJsonPath('kpis.recent_activity_5m', 2)
            ->assertJsonPath('kpis.conversions_count', 1)
            ->assertJsonPath('category_counts.internal', 1);

        // When events lack visitor_id (unavailable identifier method), display "Unavailable" rather than fabricating 0 persons
        VisitorTraffic::query()->delete();
        $this->seedEvent(['visitor_id' => '', 'session_id' => null, 'event_type' => 'page_view', 'path' => '/', 'occurred_at' => $now->subMinute(), 'received_at' => $now->subMinute(), 'created_at' => $now->subMinute()]);

        $this->actingAsWithMfa($this->admin)
            ->getJson(route('admin.traffic.snapshot', ['period' => '30d']))
            ->assertOk()
            ->assertJsonPath('kpis.unique_visitors_display', 'Unavailable');
    }

    public function test_timezone_change_across_midnight_boundary_keeps_dates_and_totals_consistent(): void
    {
        // Event happens at 2026-05-14 20:00:00 UTC -> which is 2026-05-15 02:00:00 in Asia/Dhaka (+06:00)
        $eventUtc = CarbonImmutable::parse('2026-05-14 20:00:00', 'UTC');
        $nowUtc = CarbonImmutable::parse('2026-05-15 01:00:00', 'UTC');
        $this->travelTo($nowUtc);

        $this->seedEvent([
            'visitor_id' => 'fw_'.str_repeat('m', 28),
            'event_type' => 'page_view',
            'path' => '/about',
            'occurred_at' => $eventUtc,
            'received_at' => $eventUtc,
            'created_at' => $eventUtc,
        ]);

        // Under UTC, "today" is 2026-05-15 -> event was yesterday -> 0 today
        $this->actingAsWithMfa($this->admin)
            ->getJson(route('admin.traffic.snapshot', ['period' => 'today', 'timezone' => 'UTC']))
            ->assertOk()
            ->assertJsonPath('timezone', 'UTC')
            ->assertJsonPath('kpis.total_pageviews', 0);

        // Under Asia/Dhaka, "today" is 2026-05-15 -> 20:00 UTC is 02:00 Asia/Dhaka on 2026-05-15 -> 1 today!
        $this->actingAsWithMfa($this->admin)
            ->getJson(route('admin.traffic.snapshot', ['period' => 'today', 'timezone' => 'Asia/Dhaka']))
            ->assertOk()
            ->assertJsonPath('timezone', 'Asia/Dhaka')
            ->assertJsonPath('kpis.total_pageviews', 1);
    }

    public function test_disconnected_source_returns_unavailable_and_dashboard_renders_definitions_and_masked_cohorts(): void
    {
        $now = CarbonImmutable::parse('2026-06-10 12:00:00', 'UTC');
        $this->travelTo($now);

        $this->seedEvent([
            'visitor_id' => 'fw_'.str_repeat('b', 28),
            'event_type' => 'page_view',
            'path' => '/services/launch-campaigns',
            'source_category' => 'external_referral',
            'referer_domain' => 'Google Search',
            'occurred_at' => $now->subMinutes(2),
            'received_at' => $now->subMinutes(2),
            'created_at' => $now->subMinutes(2),
        ]);

        $page = $this->actingAsWithMfa($this->admin)->get(route('admin.traffic.index'));
        $page->assertOk()
            ->assertSee('Published Metric Definitions')
            ->assertSee('30-minute inactivity window')
            ->assertSee('Recent activity (5m)')
            ->assertSee('Defined conversions')
            ->assertSee('Approved Referral Categories & Sources', false)
            ->assertSee('Google Search')
            ->assertSee('&lt; 3', false) // small cohort threshold mask
            ->assertSee('traffic-dashboard.js', false);

        // Simulate source disconnect (3-minute outage) -> snapshot returns 503 so JS shows Stale without zeroing out
        Schema::drop('visitor_traffic');
        $this->actingAsWithMfa($this->admin)
            ->getJson(route('admin.traffic.snapshot'))
            ->assertStatus(503)
            ->assertJsonPath('status', 'unavailable');
    }

    private function seedEvent(array $overrides): void
    {
        $ts = $overrides['created_at'] ?? now('UTC');
        $attributes = array_merge([
            'event_id' => (string) Str::uuid(),
            'event_type' => 'page_view',
            'occurred_at' => $ts->toDateTimeString(),
            'received_at' => $ts->toDateTimeString(),
            'source_category' => 'direct',
            'consent_mode' => 'opt_in',
            'consent_version' => '1',
            'site_id' => 'famewoven',
            'visitor_id' => 'fw_'.str_repeat('x', 28),
            'method' => 'GET',
            'path' => '/',
            'url' => 'http://localhost/',
            'referer_domain' => 'Direct / None',
            'ip_address' => '192.0.2.xxx',
            'device_type' => 'desktop',
            'browser' => 'Google Chrome',
            'os' => 'Windows',
            'status_code' => 200,
            'is_bot' => false,
            'traffic_classification' => VisitorTraffic::CLASS_HUMAN,
            'is_conversion' => false,
            'created_at' => $ts,
            'updated_at' => $ts,
        ], $overrides);

        (new VisitorTraffic)->forceFill($attributes)->save();
    }
}
