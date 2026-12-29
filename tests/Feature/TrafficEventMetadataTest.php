<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VisitorTraffic;
use App\Support\AnalyticsConsent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Tests\TestCase;

class TrafficEventMetadataTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_opted_in_page_view_records_utc_event_and_receipt_times_on_the_configured_site(): void
    {
        config(['app.url' => 'https://canonical.example.test:8443/deployment-prefix']);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 15:30:00', 'Asia/Dhaka'));
        View::composer('about', function (): void {
            $this->travel(2)->seconds();
        });
        $this->choose(AnalyticsConsent::ANALYTICS);
        $staff = User::factory()->create(['role' => 'viewer', 'status' => 'active']);
        $this->actingAsInPortal($staff);
        $this->get('http://request-alias.example.test/about?email=target-query-marker%40example.test', [
            'Referer' => 'https://canonical.example.test:8443/private-referrer-path?token=referrer-query-marker#referrer-fragment-marker',
            'User-Agent' => 'Mozilla/5.0 (Linux; Android 14; Mobile) Chrome/131.0.0.0 SyntheticRawAgentMarker',
            'CF-IPCountry' => 'SYNTHETIC-COUNTRY-MARKER',
            'X-Analytics-Event' => 'synthetic-client-event-marker',
        ])->assertOk()->assertCookie(AnalyticsConsent::VISITOR_COOKIE);

        $row = VisitorTraffic::query()->sole()->getRawOriginal();
        $this->assertMetadata($row, 'page_view');
        $this->assertSame('2026-12-01 09:30:00', $row['occurred_at']);
        $this->assertSame('2026-12-01 09:30:02', $row['received_at']);
        $this->assertSame('/about', $row['path']);
        $this->assertSame('https://canonical.example.test:8443/about', $row['url']);
        $this->assertSame('same_origin', $row['source_category']);
        $this->assertSame('mobile', $row['device_type']);
        $this->assertNull($row['user_id']);
        $this->assertNull($row['user_agent']);
        $this->assertNoMarkers($row, [
            'request-alias.example.test', 'deployment-prefix', 'target-query-marker', 'private-referrer-path', 'referrer-query-marker',
            'referrer-fragment-marker', 'SyntheticRawAgentMarker', 'SYNTHETIC-COUNTRY-MARKER', 'synthetic-client-event-marker', $staff->email,
        ]);
    }

    public function test_only_successful_public_gets_are_page_views_and_each_has_its_own_event_id(): void
    {
        config(['app.url' => 'https://canonical.example.test']);
        $this->choose(AnalyticsConsent::ANALYTICS);
        $firstVisit = $this->get('/services/creator-seeding')->assertOk()->assertCookie(AnalyticsConsent::VISITOR_COOKIE);
        $this->get('/work/case-study', ['Referer' => 'https://canonical.example.test:8443/external-private-path'])->assertOk();
        $this->get('/insights', ['Referer' => 'invalid synthetic referrer'])->assertOk();

        $eventRows = VisitorTraffic::query()->get()->keyBy('path');
        $this->assertCount(3, $eventRows);
        $this->assertCount(3, $eventRows->pluck('event_id')->unique());
        foreach ([
            '/services/creator-seeding' => 'direct', '/work/case-study' => 'external_referral', '/insights' => 'unknown',
        ] as $path => $source) {
            $row = $eventRows->get($path)->getRawOriginal();
            $this->assertMetadata($row, 'page_view');
            $this->assertSame($source, $row['source_category']);
        }

        $this->withUnencryptedCookie(AnalyticsConsent::VISITOR_COOKIE, $firstVisit->getCookie(AnalyticsConsent::VISITOR_COOKIE, false)->getValue());
        $this->get('/services/creator-seeding')->assertOk();
        $visits = VisitorTraffic::query()->where('path', '/services/creator-seeding')->get();
        $this->assertCount(2, $visits);
        $this->assertCount(1, $visits->pluck('visitor_id')->unique());
        $this->assertCount(2, $visits->pluck('event_id')->unique());

        $this->call('HEAD', '/about')->assertNoContent(200)->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
        $this->get('/services/no-template-fixture')->assertNotFound()->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
        $this->get('/unregistered-fixture-page')->assertNotFound()->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
        $this->get('/robots.txt')->assertOk()->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
        $this->get('/sitemap.xml')->assertOk()->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'))->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
        $this->assertDatabaseCount('visitor_traffic', 4);
    }

    public function test_only_durably_accepted_inquiry_and_creator_submissions_emit_conversion_events(): void
    {
        $this->choose(AnalyticsConsent::ANALYTICS);
        $this->postJson('/contact', [])->assertUnprocessable()->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
        $this->from('/collaboration')->post('/collaboration/creator', [])->assertRedirect('/collaboration')->assertSessionHasErrors('email')
            ->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
        $this->assertDatabaseCount('strategy_calls', 0);
        $this->assertDatabaseCount('creator_applications', 0);
        $this->assertDatabaseCount('visitor_traffic', 0);

        $inquiry = $this->inquiry();
        $this->postJson('/contact?email=synthetic-query-address%40example.test', $inquiry + [
            'event_id' => 'synthetic-user-event-marker', 'event_type' => 'synthetic-user-event-type',
        ], ['Referer' => 'https://external.example.test/private-form-referrer?token=source-form-marker'])
            ->assertOk()->assertJsonPath('success', true)->assertCookie(AnalyticsConsent::VISITOR_COOKIE);
        $this->assertDatabaseHas('strategy_calls', ['email' => $inquiry['email'], 'details' => $inquiry['details']]);

        $creator = [
            'name' => 'Synthetic creator applicant', 'email' => 'creator-application@example.test', 'platform' => 'synthetic-network',
            'handle' => '@creator-fixture', 'niche' => 'synthetic specialization', 'audience_size' => 'fictional size band',
        ];
        $this->post('/collaboration/creator', $creator)->assertRedirect(route('portal.influencer.signup'))->assertCookie(AnalyticsConsent::VISITOR_COOKIE);
        $this->assertDatabaseHas('creator_applications', ['email' => $creator['email'], 'handle' => $creator['handle']]);

        $this->postJson('/subscribe', ['email' => 'analytics-excluded-newsletter@example.test'])
            ->assertOk()->assertJsonPath('success', true)->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
        $this->assertDatabaseHas('newsletter_subscriptions', ['email' => 'analytics-excluded-newsletter@example.test']);
        $this->assertDatabaseCount('visitor_traffic', 2);
        $events = VisitorTraffic::query()->get()->keyBy('path');
        $this->assertCount(2, $events->pluck('event_id')->unique());
        $inquiryEvent = $events->get('/contact')->getRawOriginal();
        $creatorEvent = $events->get('/collaboration')->getRawOriginal();
        $this->assertMetadata($inquiryEvent, 'inquiry_submitted');
        $this->assertMetadata($creatorEvent, 'creator_application_submitted');
        $this->assertSame('external_referral', $inquiryEvent['source_category']);
        $this->assertSame('POST', $inquiryEvent['method']);
        $this->assertSame('POST', $creatorEvent['method']);
        $this->assertNoMarkers($inquiryEvent, [...array_values($inquiry), 'synthetic-query-address', 'private-form-referrer', 'source-form-marker', 'synthetic-user-event-marker', 'synthetic-user-event-type']);
        $this->assertNoMarkers($creatorEvent, array_values($creator));
    }

    public function test_no_events_or_visitor_identifier_are_created_without_an_effective_analytics_choice(): void
    {
        $this->get('/')->assertOk()->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
        $this->choose(AnalyticsConsent::ESSENTIAL);
        $this->get('/about')->assertOk()->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
        $inquiry = $this->inquiry();
        $this->postJson('/contact', $inquiry)->assertOk()->assertJsonPath('success', true)->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
        $this->assertDatabaseHas('strategy_calls', ['email' => $inquiry['email']]);
        $this->choose(AnalyticsConsent::ANALYTICS);
        foreach (['DNT', 'Sec-GPC'] as $signal) {
            $this->get('/work', [$signal => '1'])->assertOk()->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
        }
        $this->assertDatabaseCount('visitor_traffic', 0);
    }

    public function test_legacy_rows_remain_readable_without_inventing_event_metadata(): void
    {
        $this->assertTrue(Schema::hasIndex('visitor_traffic', ['event_id'], 'unique'));
        $id = DB::table('visitor_traffic')->insertGetId([
            'visitor_id' => 'legacy-metadata-fixture', 'session_id' => 'legacy-session-fixture-should-not-render', 'path' => '/about',
            'url' => 'https://historical.example.test/about?sensitive=legacy-target-marker',
            'referer' => 'https://old-source.example.test/private?secret=legacy-source-marker', 'referer_domain' => 'old-source.example.test',
            'created_at' => now()->subDay(),
        ]);
        $row = VisitorTraffic::query()->findOrFail($id)->getRawOriginal();
        foreach (['event_id', 'event_type', 'occurred_at', 'received_at', 'source_category', 'consent_mode', 'consent_version', 'site_id'] as $field) {
            $this->assertArrayHasKey($field, $row);
            $this->assertNull($row[$field], $field);
        }

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($admin);
        $page = $this->get(route('admin.traffic.visitors', ['search' => 'legacy-metadata-fixture']))->assertOk();
        $this->assertSame([$id], $page->viewData('visitors')->pluck('id')->all());
        $page->assertSee('https://historical.example.test/about')->assertSee('https://old-source.example.test')
            ->assertDontSee('legacy-target-marker')->assertDontSee('legacy-source-marker')->assertDontSee('legacy-session-fixture-should-not-render');
        $this->assertSame($row, VisitorTraffic::query()->findOrFail($id)->getRawOriginal());
    }

    private function choose(string $choice): void
    {
        $this->withCredentials();
        $response = $this->postJson(route('privacy.analytics-preference'), ['choice' => $choice]);
        $response->assertOk()->assertJsonPath('choice', $choice)->assertCookie(AnalyticsConsent::COOKIE_NAME);
        $this->withUnencryptedCookie(AnalyticsConsent::COOKIE_NAME, $response->getCookie(AnalyticsConsent::COOKIE_NAME, false)->getValue());
    }

    private function assertMetadata(array $row, string $type): void
    {
        $this->assertTrue(Str::isUuid($row['event_id']));
        $this->assertSame($type, $row['event_type']);
        $this->assertNotEmpty($row['occurred_at']);
        $this->assertNotEmpty($row['received_at']);
        $this->assertLessThanOrEqual($row['received_at'], $row['occurred_at']);
        $this->assertSame('opt_in', $row['consent_mode']);
        $this->assertSame('1', $row['consent_version']);
        $this->assertSame('famewoven', $row['site_id']);
    }

    private function assertNoMarkers(array $row, array $markers): void
    {
        $stored = json_encode($row, JSON_THROW_ON_ERROR);
        foreach ($markers as $marker) {
            $this->assertStringNotContainsString($marker, $stored);
        }
    }

    private function inquiry(): array
    {
        return [
            'name' => 'Synthetic inquiry customer', 'company_name' => 'Synthetic inquiry company', 'email' => 'inquiry-payload@example.test',
            'phone' => '+15550101234', 'goal' => 'new-launch', 'budget' => 'Not Sure Yet', 'details' => 'Private inquiry answer marker',
        ];
    }
}
