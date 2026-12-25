<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AnalyticsRightsRequest;
use App\Models\TrafficDailyAggregate;
use App\Models\User;
use App\Models\VisitorTraffic;
use App\Services\TrafficRetentionService;
use App\Support\AnalyticsConsent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class TrafficRetentionAndRightsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'Retention Officer',
            'email' => 'retention.admin@famewoven.com',
            'password' => Hash::make('Secret123!'),
            'role' => User::ROLE_ADMIN,
            'status' => 'active',
        ]);

        $this->viewer = User::factory()->create([
            'name' => 'Read Only Viewer',
            'email' => 'retention.viewer@famewoven.com',
            'password' => Hash::make('Secret123!'),
            'role' => User::ROLE_VIEWER,
            'status' => 'active',
        ]);
    }

    public function test_scheduled_retention_aggregates_trends_and_removes_expired_detail_exception_and_security_ips(): void
    {
        $now = CarbonImmutable::parse('2026-07-15 12:00:00', 'UTC');
        $this->travelTo($now);

        // 1. 35-day-old consented detail event (expired under 30d rule -> aggregated + deleted)
        $this->seedEvent([
            'visitor_id' => 'fw_'.str_repeat('d', 28),
            'path' => '/about',
            'consent_mode' => 'opt_in',
            'created_at' => $now->subDays(35),
            'occurred_at' => $now->subDays(35)->toDateTimeString(),
        ]);

        // 2. 5-day-old consented detail event (within 30d window -> MUST remain in detail table)
        $recentId = $this->seedEvent([
            'visitor_id' => 'fw_'.str_repeat('r', 28),
            'path' => '/contact',
            'consent_mode' => 'opt_in',
            'created_at' => $now->subDays(5),
            'occurred_at' => $now->subDays(5)->toDateTimeString(),
        ]);

        // 3. 30-hour-old statistical exception event (expired under separate 24h statistical window!)
        $this->seedEvent([
            'visitor_id' => 'fw_'.str_repeat('e', 28),
            'path' => '/work',
            'consent_mode' => 'statistical_exception',
            'created_at' => $now->subHours(30),
            'occurred_at' => $now->subHours(30)->toDateTimeString(),
        ]);

        // 4. 14-month-old daily aggregate (expired under 13-month limit) + 2-month-old aggregate (retained)
        TrafficDailyAggregate::create([
            'aggregate_date' => $now->subMonths(14)->toDateString(),
            'site_id' => 'famewoven',
            'path' => '/old',
            'source_category' => 'direct',
            'device_type' => 'desktop',
            'traffic_classification' => 'human',
            'page_views' => 10,
            'conversions' => 0,
            'event_count' => 10,
        ]);
        TrafficDailyAggregate::create([
            'aggregate_date' => $now->subMonths(2)->toDateString(),
            'site_id' => 'famewoven',
            'path' => '/work',
            'source_category' => 'direct',
            'device_type' => 'desktop',
            'traffic_classification' => 'human',
            'page_views' => 4,
            'conversions' => 1,
            'event_count' => 4,
        ]);

        // 5. 35-day-old security activity log with raw IP (must scrub IP while preserving audit event)
        $oldLog = ActivityLog::create([
            'user_id' => $this->admin->id,
            'event' => 'auth.login',
            'description' => 'Older staff sign in',
            'ip_address' => '198.51.100.44',
            'created_at' => $now->subDays(35),
        ]);

        $this->artisan('traffic:enforce-retention')->assertSuccessful();

        // Only the 5-day-old consented detail row survives in visitor_traffic
        $this->assertSame([$recentId], VisitorTraffic::query()->pluck('id')->all());

        // Daily aggregate for 35-day-old /about was created; 14-month-old aggregate was removed; 2-month-old remains
        $this->assertDatabaseHas('traffic_daily_aggregates', [
            'aggregate_date' => $now->subDays(35)->toDateString(),
            'path' => '/about',
            'page_views' => 1,
        ]);
        $this->assertDatabaseMissing('traffic_daily_aggregates', ['path' => '/old']);
        $this->assertDatabaseHas('traffic_daily_aggregates', ['path' => '/work', 'page_views' => 4]);

        // Security activity log keeps audit history while scrubbing IP older than 30 days
        $oldLog->refresh();
        $this->assertSame('auth.login', $oldLog->event);
        $this->assertNull($oldLog->ip_address);

        // Unauthorized role cannot trigger admin purge or rights endpoints
        $this->actingAsInPortal($this->viewer)
            ->post(route('admin.traffic.purge'), ['days' => 30])
            ->assertForbidden();
        $this->actingAsInPortal($this->viewer)
            ->post(route('admin.traffic.rights.delete'), ['visitor_id' => 'fw_'.str_repeat('r', 28)])
            ->assertForbidden();
    }

    public function test_visitor_access_and_deletion_rights_remove_records_without_copying_deleted_data_to_logs(): void
    {
        $this->withCredentials();
        $pref = $this->postJson(route('privacy.analytics-preference'), ['choice' => 'analytics'])->assertOk();
        $this->withUnencryptedCookie(AnalyticsConsent::COOKIE_NAME, $pref->getCookie(AnalyticsConsent::COOKIE_NAME, false)->getValue());

        $firstVisit = $this->get('/about')->assertOk()->assertCookie(AnalyticsConsent::VISITOR_COOKIE);
        $this->withUnencryptedCookie(AnalyticsConsent::VISITOR_COOKIE, $firstVisit->getCookie(AnalyticsConsent::VISITOR_COOKIE, false)->getValue());
        $this->get('/services')->assertOk();

        $visitorToken = VisitorTraffic::query()->firstOrFail()->visitor_id;
        $this->assertSame(2, VisitorTraffic::query()->where('visitor_id', $visitorToken)->count());

        // Browser visit renders HTML page without forcing an automatic JSON download
        $htmlView = $this->get(route('privacy.analytics-data'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertSee('My Analytics Data');
        $this->assertNull($htmlView->headers->get('Content-Disposition'));

        // Explicit download query returns JSON attachment
        $this->get(route('privacy.analytics-data', ['download' => 1]))->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="famewoven-my-analytics-data.json"')
            ->assertJsonPath('status', 'fulfilled')
            ->assertJsonPath('record_count', 2);

        // Self-service access export returns ONLY that visitor's records
        $export = $this->getJson(route('privacy.analytics-data'))->assertOk()
            ->assertJsonPath('status', 'fulfilled')
            ->assertJsonPath('record_count', 2)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(['/about', '/services'], array_column($export->json('events'), 'path'));

        // Self-service deletion erases all stored rows and expires visitor cookie
        $this->postJson(route('privacy.analytics-delete'))->assertOk()
            ->assertJsonPath('status', 'fulfilled')
            ->assertJsonPath('records_deleted', 2)
            ->assertCookieExpired(AnalyticsConsent::VISITOR_COOKIE);

        $this->assertSame(0, VisitorTraffic::query()->where('visitor_id', $visitorToken)->count());

        // Audit logs & rights ledger MUST NOT copy back raw deleted visitor_id or paths!
        $rightsLedger = AnalyticsRightsRequest::query()->where('request_type', 'deletion')->sole();
        $this->assertSame(2, $rightsLedger->records_affected);
        $this->assertSame(app(TrafficRetentionService::class)->identifierHash($visitorToken), $rightsLedger->identifier_hash);
        $this->assertNotSame($visitorToken, $rightsLedger->identifier_hash);

        $auditJson = json_encode(ActivityLog::query()->get()->toArray(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($visitorToken, $auditJson);
        $this->assertStringNotContainsString('/services', $auditJson);
    }

    private function seedEvent(array $overrides): int
    {
        $ts = $overrides['created_at'] ?? now('UTC');
        $model = new VisitorTraffic;
        $model->forceFill(array_merge([
            'event_id' => (string) Str::uuid(),
            'event_type' => 'page_view',
            'occurred_at' => $ts->toDateTimeString(),
            'received_at' => $ts->toDateTimeString(),
            'source_category' => 'direct',
            'consent_mode' => 'opt_in',
            'consent_version' => '1',
            'site_id' => 'famewoven',
            'visitor_id' => 'fw_'.str_repeat('z', 28),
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
        ], $overrides))->save();

        return (int) $model->getKey();
    }
}
