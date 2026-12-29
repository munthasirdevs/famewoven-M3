<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Models\User;
use App\Models\VisitorTraffic;
use App\Models\Workspace;
use App\Support\AnalyticsConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TrafficAndPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'Traffic Commander',
            'email' => 'traffic.admin@famewoven.com',
            'password' => Hash::make('Secret123!'),
            'role' => User::ROLE_ADMIN,
            'status' => 'active',
        ]);

        $this->viewer = User::factory()->create([
            'name' => 'Traffic Viewer',
            'email' => 'traffic.viewer@famewoven.com',
            'password' => Hash::make('Secret123!'),
            'role' => 'viewer',
            'status' => 'active',
        ]);
    }

    public function test_a_fresh_browser_has_no_analytics_before_it_explicitly_opts_in(): void
    {
        $this->get('/')->assertOk()->assertCookieMissing('famewoven_vid');
        $this->assertDatabaseCount('visitor_traffic', 0);

        $this->saveAnalyticsChoice('analytics');
        $this->assertDatabaseCount('visitor_traffic', 0);

        $response = $this->get('/')->assertOk()->assertCookie('famewoven_vid');
        $this->assertTrue($response->getCookie('famewoven_vid', false)->isHttpOnly());
        $this->assertDatabaseHas('visitor_traffic', [
            'path' => '/',
            'is_bot' => false,
        ]);
    }

    public function test_unset_and_declined_analytics_stay_off_across_public_pages_redirects_and_errors(): void
    {
        foreach (['unset', AnalyticsConsent::ESSENTIAL] as $choice) {
            if ($choice === AnalyticsConsent::ESSENTIAL) {
                $this->saveAnalyticsChoice($choice);
            }

            $this->get(route('home'))->assertOk()->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
            $inquiry = [
                'name' => 'Privacy regression fixture', 'company_name' => 'Example company', 'email' => $choice.'@example.test',
                'phone' => '+15550101234', 'goal' => 'new-launch', 'budget' => 'Not Sure Yet', 'details' => 'Sample inquiry details.',
            ];
            $redirect = $this->post(route('contact.store'), $inquiry)->assertRedirect(route('contact'))
                ->assertSessionHas('success', 'Brief Received.')->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
            $this->assertDatabaseHas('strategy_calls', ['email' => $inquiry['email'], 'details' => $inquiry['details']]);
            $this->get($redirect->headers->get('Location'))->assertOk()->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
            $this->get(route('services.show', ['slug' => 'no-public-template-fixture']))->assertNotFound()
                ->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
            $this->get('/no-route-privacy-fixture')->assertNotFound()->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
            $this->assertDatabaseCount('visitor_traffic', 0);
        }

        $this->assertDatabaseCount('strategy_calls', 2);
    }

    public function test_public_traffic_stores_only_safe_url_context_and_a_separate_session_pseudonym(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
        $this->saveAnalyticsChoice('analytics');
        $sessionCookie = config('session.cookie');
        $firstBrowser = str_pad('TelemetryFixtureFirstLaravelId', 40, 'X');
        $secondBrowser = str_pad('TelemetryFixtureOtherLaravelId', 40, 'Y');
        $visitorToken = 'fw_'.str_repeat('v', 28);
        $agent = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/131.0.0.0 Safari/537.36 synthetic-agent-detail';
        $headers = [
            'Referer' => 'https://fixture-name:fixture-password@source.example.test:8443/private-source-path?token=source-query-fixture#source-fragment-fixture',
            'User-Agent' => $agent,
        ];

        $this->withCredentials()->withCookies([$sessionCookie => $firstBrowser, 'famewoven_vid' => $visitorToken])
            ->get('/about?email=target-query-fixture%40example.test', $headers)
            ->assertOk()->assertCookie($sessionCookie, $firstBrowser);
        $hit = VisitorTraffic::query()->sole();
        $raw = $hit->getRawOriginal();
        $this->assertSame($visitorToken, $raw['visitor_id']);
        $this->assertSame('/about', $raw['path']);
        $this->assertSame(url('/about'), $raw['url']);
        $this->assertSame('https://source.example.test:8443', $raw['referer']);
        $this->assertSame('source.example.test', $raw['referer_domain']);
        $this->assertNull($raw['user_agent']);
        $this->assertSame('Google Chrome', $raw['browser']);
        $this->assertSame('Linux', $raw['os']);
        $this->assertMatchesRegularExpression('/\Aats_[a-f0-9]{60}\z/', $raw['session_id']);
        $this->assertStringNotContainsString($firstBrowser, $raw['session_id']);
        $this->assertStringNotContainsString(substr($firstBrowser, 0, 32), $raw['session_id']);

        $this->get('/contact', $headers)->assertOk()->assertCookie($sessionCookie, $firstBrowser);
        $repeat = VisitorTraffic::query()->where('path', '/contact')->sole()->getRawOriginal('session_id');
        $this->assertSame($raw['session_id'], $repeat);

        $this->withCookies([$sessionCookie => $secondBrowser, 'famewoven_vid' => 'fw_'.str_repeat('w', 28)])
            ->get('/services', $headers)->assertOk()->assertCookie($sessionCookie, $secondBrowser);
        $independent = VisitorTraffic::query()->where('path', '/services')->sole()->getRawOriginal('session_id');
        $this->assertMatchesRegularExpression('/\Aats_[a-f0-9]{60}\z/', $independent);
        $this->assertNotSame($repeat, $independent);

        config(['app.key' => 'base64:'.base64_encode(str_repeat('l', 32))]);
        $this->withCookies([$sessionCookie => $firstBrowser, 'famewoven_vid' => $visitorToken])
            ->get('/work', $headers)->assertOk()->assertCookie($sessionCookie, $firstBrowser);
        $rotated = VisitorTraffic::query()->where('path', '/work')->sole()->getRawOriginal('session_id');
        $this->assertMatchesRegularExpression('/\Aats_[a-f0-9]{60}\z/', $rotated);
        $this->assertNotSame($repeat, $rotated);
    }

    public function test_admin_visit_is_not_logged_in_visitor_traffic(): void
    {
        $this->saveAnalyticsChoice('analytics');
        $response = $this->actingAsWithMfa($this->admin)->get(route('admin.dashboard'));
        $response->assertStatus(200);

        $this->assertDatabaseMissing('visitor_traffic', [
            'path' => '/admin/dashboard',
        ]);
    }

    public function test_opted_in_traffic_omits_private_invoice_and_recovery_pages_and_public_form_contents(): void
    {
        $client = User::factory()->create(['role' => 'client', 'status' => 'active', 'email' => 'recovery-fixture@example.test']);
        $invoice = DB::table('invoices')->insertGetId([
            'workspace_id' => Workspace::defaultId(), 'client_id' => $client->id,
            'invoice_number' => 'PRIVATE-INVOICE-FIXTURE', 'client_name' => 'Private invoice customer',
            'issue_date' => now()->subDay()->toDateString(), 'due_date' => now()->addDay()->toDateString(),
            'issued_at' => now()->subDay(), 'shared_with_client_at' => now()->subHour(),
            'status' => 'issued', 'currency' => 'USD', 'total' => '13.50', 'balance_due' => '13.50',
        ]);
        $this->saveAnalyticsChoice('analytics');
        $this->actingAsInPortal($client, Portal::Client);
        $query = ['email' => 'billing-filter-fixture@example.test'];
        $this->get(route('portal.client.invoices.show', ['invoice' => $invoice] + $query))
            ->assertOk()->assertSeeText('PRIVATE-INVOICE-FIXTURE')->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
        $this->assertDatabaseCount('visitor_traffic', 0);

        $this->app['auth']->guard('web')->logout();
        $resetToken = Password::createToken($client);
        $this->get(route('password.reset', ['token' => $resetToken, 'email' => $client->email]))
            ->assertOk()->assertSeeText('Set a new password')->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
        $this->assertDatabaseCount('visitor_traffic', 0);

        $form = [
            'name' => 'Public form customer', 'company_name' => 'Public form company', 'email' => 'form-fixture@example.test',
            'phone' => '+15550101122', 'goal' => 'new-launch', 'budget' => 'Not Sure Yet', 'details' => 'Private form answer',
        ];
        $this->postJson(route('contact.store', $query), $form, [
            'Referer' => 'https://source.example.test/private-form-path?token=private-form-source',
        ])->assertOk()->assertJsonPath('success', true)->assertCookie(AnalyticsConsent::VISITOR_COOKIE);
        $this->assertDatabaseHas('strategy_calls', ['email' => $form['email'], 'details' => $form['details']]);

        $event = VisitorTraffic::query()->sole()->getRawOriginal();
        $this->assertSame('/contact', $event['path']);
        $this->assertSame(url('/contact'), $event['url']);
        $this->assertSame('https://source.example.test', $event['referer']);
        $serialized = json_encode($event, JSON_THROW_ON_ERROR);
        foreach ([...array_values($form), ...array_values($query), $client->email, $resetToken, 'PRIVATE-INVOICE-FIXTURE', 'private-form-source'] as $secret) {
            $this->assertStringNotContainsString($secret, $serialized);
        }
    }

    public function test_static_asset_or_robot_route_is_not_logged(): void
    {
        $this->saveAnalyticsChoice('analytics');
        $response = $this->get('/robots.txt');
        $response->assertStatus(200);

        $this->assertDatabaseMissing('visitor_traffic', [
            'path' => '/robots.txt',
        ]);
    }

    public function test_privacy_signals_override_an_affirmative_analytics_preference(): void
    {
        $this->saveAnalyticsChoice('analytics');

        foreach (['DNT', 'Sec-GPC'] as $header) {
            $this->get('/about', [$header => '1'])->assertOk()->assertCookieMissing('famewoven_vid');
        }

        $this->assertDatabaseCount('visitor_traffic', 0);
    }

    public function test_withdrawal_expires_the_existing_visitor_cookie_and_stops_collection(): void
    {
        $this->saveAnalyticsChoice('analytics');
        $allowed = $this->get('/about')->assertOk()->assertCookie('famewoven_vid');
        $this->withUnencryptedCookie('famewoven_vid', $allowed->getCookie('famewoven_vid', false)->getValue());
        $this->assertDatabaseCount('visitor_traffic', 1);

        $this->assertDatabaseHas('analytics_consent_records', [
            'purpose' => 'analytics',
            'decision' => 'analytics',
            'policy_version' => AnalyticsConsent::policyVersion(),
            'signal_state' => 'explicit_choice',
        ]);

        $this->saveAnalyticsChoice('essential')->assertCookieExpired('famewoven_vid');
        $this->get('/contact')->assertOk()->assertCookieExpired('famewoven_vid');
        $this->assertDatabaseCount('visitor_traffic', 1);
        $this->assertDatabaseHas('analytics_consent_records', [
            'purpose' => 'analytics',
            'decision' => 'essential',
            'policy_version' => AnalyticsConsent::policyVersion(),
            'signal_state' => 'explicit_choice',
        ]);
    }

    public function test_browsing_in_silence_does_not_record_permission(): void
    {
        $this->get('/')->assertOk()->assertCookieMissing(AnalyticsConsent::COOKIE_NAME);
        $this->get('/about')->assertOk()->assertCookieMissing(AnalyticsConsent::COOKIE_NAME);

        $this->assertDatabaseCount('analytics_consent_records', 0);
        $this->assertDatabaseCount('visitor_traffic', 0);
    }

    public function test_legacy_plaintext_and_unsupported_choices_do_not_enable_analytics(): void
    {
        $this->withUnencryptedCookie('famewoven_cookie_consent', 'all')
            ->get('/about')->assertOk()->assertCookieMissing('famewoven_vid');
        $this->withUnencryptedCookie(AnalyticsConsent::COOKIE_NAME, 'analytics')
            ->get('/contact')->assertOk()->assertCookieMissing('famewoven_vid');

        $this->postJson(route('privacy.analytics-preference'), ['choice' => 'advertising'])
            ->assertUnprocessable()->assertJsonValidationErrors('choice')->assertCookieMissing(AnalyticsConsent::COOKIE_NAME);
        $this->assertDatabaseCount('visitor_traffic', 0);
    }

    public function test_the_last_ip_octet_is_masked_in_analytics_storage(): void
    {
        $this->saveAnalyticsChoice('analytics');
        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '203.0.113.195',
        ])->get('/contact');

        $response->assertStatus(200);

        $this->assertDatabaseHas('visitor_traffic', [
            'path' => '/contact',
            'ip_address' => '203.0.113.xxx',
        ]);

        $this->assertDatabaseMissing('visitor_traffic', [
            'ip_address' => '203.0.113.195',
        ]);
    }

    public function test_traffic_overview_dashboard_renders_for_staff(): void
    {
        // Seed some sample traffic
        VisitorTraffic::create([
            'visitor_id' => 'fw_testvisitor123456789',
            'session_id' => 'sess_123',
            'path' => '/services/launch-campaigns',
            'url' => 'http://localhost/services/launch-campaigns',
            'ip_address' => '192.168.1.xxx',
            'device_type' => 'desktop',
            'browser' => 'Google Chrome',
            'os' => 'Windows 10/11',
            'referer_domain' => 'Google Search',
            'status_code' => 200,
            'is_bot' => false,
        ]);

        $response = $this->actingAsWithMfa($this->admin)->get(route('admin.traffic.index'));

        $response->assertStatus(200);
        $response->assertSee('Platform Traffic Intelligence');
        $response->assertSee('Recorded traffic events');
        $response->assertSee('Distinct visitor tokens');
        $response->assertSee('/services/launch-campaigns');
    }

    public function test_traffic_visitors_stream_table_and_filtering(): void
    {
        VisitorTraffic::create([
            'visitor_id' => 'fw_searchable_stream_token_999',
            'path' => '/work',
            'url' => 'http://localhost/work',
            'ip_address' => '10.0.0.xxx',
            'device_type' => 'mobile',
            'browser' => 'Apple Safari',
            'os' => 'iOS',
            'referer_domain' => 'X / Twitter',
            'status_code' => 200,
            'is_bot' => false,
        ]);

        $response = $this->actingAsWithMfa($this->admin)->get(route('admin.traffic.visitors', [
            'search' => 'searchable_stream',
        ]));

        $response->assertStatus(200);
        $response->assertSee('Visitor Request Dossiers');
        $response->assertSee('/work');
        $response->assertSee('X / Twitter');
    }

    public function test_traffic_csv_export_allowed_for_admin_and_forbidden_for_viewer(): void
    {
        VisitorTraffic::create([
            'visitor_id' => 'fw_export_test_token',
            'path' => '/insights',
            'url' => 'http://localhost/insights',
            'ip_address' => '172.16.0.xxx',
            'device_type' => 'desktop',
            'browser' => 'Mozilla Firefox',
            'os' => 'Linux',
            'status_code' => 200,
            'is_bot' => false,
        ]);

        // Admin gets CSV
        $adminResponse = $this->actingAsWithMfa($this->admin)->get(route('admin.traffic.export'));
        $adminResponse->assertStatus(200);
        $this->assertStringContainsString('text/csv', $adminResponse->headers->get('Content-Type') ?? '');

        // Viewer is forbidden (403)
        $viewerResponse = $this->actingAsInPortal($this->viewer)->get(route('admin.traffic.export'));
        $viewerResponse->assertStatus(403);
    }

    public function test_historical_traffic_is_safe_in_role_checked_pages_and_exports(): void
    {
        $sessionPrefix = str_pad('HistoricalLaravelIdFixture', 32, 'Z');
        $targetQuery = 'historical-target-query-fixture';
        $sourcePath = 'historical-source-path-fixture';
        $sourceQuery = 'historical-source-query-fixture';
        $sourceFragment = 'historical-source-fragment-fixture';
        $userAgent = 'Historical raw browser detail fixture';
        $visitor = 'fw_historical_visitor_fixture';
        $pageUrl = 'https://historical-page.example.test/contact';
        $origin = 'https://historical-source.example.test';
        $id = DB::table('visitor_traffic')->insertGetId([
            'visitor_id' => $visitor,
            'session_id' => $sessionPrefix,
            'path' => '/contact',
            'url' => $pageUrl.'?email='.$targetQuery,
            'referer' => $origin.'/'.$sourcePath.'?token='.$sourceQuery.'#'.$sourceFragment,
            'referer_domain' => 'historical-source.example.test',
            'user_agent' => $userAgent,
            'browser' => 'Google Chrome',
            'created_at' => now(),
        ]);
        $secrets = [$sessionPrefix, $targetQuery, $sourcePath, $sourceQuery, $sourceFragment, $userAgent];
        $visitorUrl = route('admin.traffic.visitors', ['search' => $visitor]);
        $export = route('admin.traffic.export');

        $this->get($visitorUrl)->assertRedirect(route('admin.login'));
        $this->get($export)->assertRedirect(route('admin.login'));

        $this->actingAsInPortal($this->viewer);
        $this->get($export)->assertForbidden();
        $viewerPage = $this->get($visitorUrl)->assertOk();
        $this->actingAsWithMfa($this->admin);
        $adminPage = $this->get($visitorUrl)->assertOk();
        foreach ([$viewerPage, $adminPage] as $page) {
            $this->assertSame([$id], $page->viewData('visitors')->pluck('id')->all());
            $page->assertSee($visitor)->assertSee($pageUrl)->assertSee($origin)->assertSee('Google Chrome');
            foreach ($secrets as $secret) {
                $page->assertDontSee($secret, false);
            }
        }

        $matches = $this->get(route('admin.traffic.visitors', ['search' => $sourceQuery]))->assertOk()->viewData('visitors');
        $this->assertSame(0, $matches->total());

        $response = $this->get($export)->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type', ''));
        $csv = $response->getContent();
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $csv);
        }

        $stream = fopen('php://memory', 'w+');
        try {
            fwrite($stream, $csv);
            rewind($stream);
            $columns = fgetcsv($stream, escape: '');
            $cells = fgetcsv($stream, escape: '');
            $this->assertIsArray($columns);
            $this->assertIsArray($cells);
            $row = array_combine($columns, $cells);
        } finally {
            fclose($stream);
        }

        $this->assertSame((string) $id, $row['Hit ID']);
        $this->assertSame($visitor, $row['Visitor ID Token']);
        $this->assertMatchesRegularExpression('/\Aats_[a-f0-9]{60}\z/', $row['Analytics Session Token']);
        $this->assertSame('/contact', $row['Path']);
        $this->assertSame($pageUrl, $row['Page URL']);
        $this->assertSame($origin, $row['Referrer Origin']);
        $this->assertSame('Google Chrome', $row['Browser']);
    }

    public function test_the_compact_cookie_link_only_appears_until_a_choice_is_saved(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('id="cookie-open-details"', false)
            ->assertSee('href="'.route('legal.cookies').'"', false)
            ->assertDontSee('cookie-consent-modal')
            ->assertDontSee('scroll-progress')
            ->assertDontSee('weave-thread-path')
            ->assertDontSee('cta-pill');
        $this->get(route('legal.cookies'))->assertOk()
            ->assertDontSee('id="cookie-open-details"', false)
            ->assertSee('Essential cookies')
            ->assertSee('Optional analytics');
        $this->get('/', ['DNT' => '1'])->assertDontSee('id="cookie-open-details"', false);
        $this->getJson(route('privacy.analytics-status'))->assertOk()
            ->assertJsonPath('choice', null)->assertJsonPath('blocked', false);

        foreach (AnalyticsConsent::CHOICES as $choice) {
            $this->saveAnalyticsChoice($choice);
            $this->getJson(route('privacy.analytics-status'))->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertJsonPath('choice', $choice);
            $this->get('/')->assertOk()->assertDontSee('id="cookie-open-details"', false)
                ->assertSee('id="cookie-page-link"', false);
        }
        $this->getJson(route('privacy.analytics-status'), ['Sec-GPC' => '1'])
            ->assertJsonPath('blocked', true);
    }

    public function test_erase_before_a_visitor_id_exists_also_withdraws_analytics(): void
    {
        $this->saveAnalyticsChoice('analytics');
        $response = $this->postJson(route('privacy.analytics-delete'))->assertOk()
            ->assertJsonPath('status', 'fulfilled')->assertJsonPath('records_deleted', 0)
            ->assertCookieExpired(AnalyticsConsent::VISITOR_COOKIE);
        $this->withUnencryptedCookie(AnalyticsConsent::COOKIE_NAME, $response->getCookie(AnalyticsConsent::COOKIE_NAME, false)->getValue());
        $this->getJson(route('privacy.analytics-status'))->assertJsonPath('choice', 'essential');
        $this->get('/')->assertCookieMissing(AnalyticsConsent::VISITOR_COOKIE);
    }

    private function saveAnalyticsChoice(string $choice): TestResponse
    {
        $this->withCredentials();
        $response = $this->postJson(route('privacy.analytics-preference'), ['choice' => $choice]);
        $response->assertOk()->assertJsonPath('choice', $choice)->assertCookie(AnalyticsConsent::COOKIE_NAME);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $cookie = $response->getCookie(AnalyticsConsent::COOKIE_NAME, false);
        $this->assertTrue($cookie->isHttpOnly());
        $this->withUnencryptedCookie(AnalyticsConsent::COOKIE_NAME, $cookie->getValue());

        return $response;
    }
}
