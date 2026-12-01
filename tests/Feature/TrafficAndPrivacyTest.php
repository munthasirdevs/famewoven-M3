<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VisitorTraffic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
            'role' => User::ROLE_VIEWER,
            'status' => 'active',
        ]);
    }

    public function test_public_visit_is_logged_in_visitor_traffic_with_cookie(): void
    {
        $response = $this->get('/');
        $response->assertStatus(200);

        $this->assertDatabaseHas('visitor_traffic', [
            'path' => '/',
            'is_bot' => false,
        ]);

        $response->assertCookie('famewoven_vid');
    }

    public function test_public_traffic_stores_only_safe_url_context_and_a_separate_session_pseudonym(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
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
        $response = $this->actingAsWithMfa($this->admin)->get(route('admin.dashboard'));
        $response->assertStatus(200);

        $this->assertDatabaseMissing('visitor_traffic', [
            'path' => '/admin/dashboard',
        ]);
    }

    public function test_static_asset_or_robot_route_is_not_logged(): void
    {
        $response = $this->get('/robots.txt');
        $response->assertStatus(200);

        $this->assertDatabaseMissing('visitor_traffic', [
            'path' => '/robots.txt',
        ]);
    }

    public function test_dnt_header_is_respected_and_skips_tracking(): void
    {
        $response = $this->withHeaders([
            'DNT' => '1',
        ])->get('/about');

        $response->assertStatus(200);

        $this->assertDatabaseMissing('visitor_traffic', [
            'path' => '/about',
        ]);
    }

    public function test_essential_only_cookie_preference_is_respected(): void
    {
        $response = $this->withCookies([
            'famewoven_cookie_consent' => 'essential',
        ])->get('/about');

        $response->assertStatus(200);

        $this->assertDatabaseMissing('visitor_traffic', [
            'path' => '/about',
        ]);
    }

    public function test_ip_address_is_strictly_anonymized_for_gdpr_compliance(): void
    {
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
        $response->assertSee('Total Pageviews');
        $response->assertSee('Unique Visitors');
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

    public function test_public_pages_render_footer_cookie_button_and_transparency_modal(): void
    {
        $response = $this->get('/');
        $response->assertStatus(200);

        // Check footer button
        $response->assertSee('Cookie Preferences');

        // Check transparency modal content
        $response->assertSee('What We Strictly NEVER Collect (Zero Illegal Tracking)', false);
        $response->assertSee('Strictly Necessary Cookies', false);
        $response->assertSee('Anonymized Analytics Telemetry', false);
    }
}
