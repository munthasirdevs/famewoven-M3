<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VisitorTraffic;
use App\Support\AnalyticsConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TrafficNetworkPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_historical_traffic_masks_network_values_in_overview_details_and_csv_for_all_permitted_roles(): void
    {
        $fixtures = [
            ['203.0.113.195', '203.0.113.xxx', 'mobile', 'mobile'],
            ['2001:0DB8:CAFE:1234:DEAD:BEEF:CAFE:5678', '2001:db8:cafe:xxxx:xxxx:xxxx:xxxx:xxxx', 'tablet', 'tablet'],
            ['2001:db8::c0ff:ee02:ee03:ee04', '2001:db8:0:xxxx:xxxx:xxxx:xxxx:xxxx', 'desktop', 'desktop'],
            ['::ffff:198.51.100.43', '198.51.100.xxx', 'LegacyFixtureHardware', 'unknown'],
            ['0000:0000:0000:0000:0000:ffff:c633:642b', '198.51.100.xxx', 'bot', 'unknown'],
            ['192.0.2.xxx', '192.0.2.xxx', 'desktop', 'desktop'],
            ['2001:db8:ace:xxxx:xxxx', '2001:db8:ace:xxxx:xxxx:xxxx:xxxx:xxxx', 'tablet', 'tablet'],
            [null, 'Unavailable', 'unknown', 'unknown'],
            ['legacy-invalid-ip-marker', 'Unavailable', 'AltDeviceFixture', 'unknown'],
            ['::ffff:xxxx:xxxx', 'Unavailable', 'unknown', 'unknown'],
        ];
        $stored = [];
        foreach ($fixtures as $index => [$ip, $mask, $originalDevice, $device]) {
            $id = $this->legacyRow($index, $ip, $originalDevice);
            $stored[$id] = ['ip' => $ip, 'mask' => $mask, 'originalDevice' => $originalDevice, 'device' => $device];
        }
        $rawMarkers = [
            '203.0.113.195', '2001:0DB8:CAFE:1234:DEAD:BEEF:CAFE:5678', '2001:db8::c0ff:ee02:ee03:ee04',
            '::ffff:198.51.100.43', '0000:0000:0000:0000:0000:ffff:c633:642b', 'legacy-invalid-ip-marker',
            '::ffff:xxxx:xxxx', 'LegacyFixtureHardware', 'AltDeviceFixture', 'LegacyFixtureUA', 'LegacyFixtureGeography',
            'LegacyFixtureBrowser', 'LegacyFixtureOS', '127.0.0.xxx',
        ];

        $viewer = $this->staff(User::ROLE_VIEWER);
        $admin = $this->staff(User::ROLE_ADMIN);
        $exportUrl = route('admin.traffic.export');
        $this->actingAsInPortal($viewer);
        $this->get($exportUrl)->assertForbidden();
        foreach ([$viewer, $admin] as $user) {
            $user->isViewer() ? $this->actingAsInPortal($user) : $this->actingAsWithMfa($user);
            $overview = $this->get(route('admin.traffic.index'))->assertOk();
            $details = $this->get(route('admin.traffic.visitors'))->assertOk();
            foreach ([$overview, $details] as $page) {
                foreach (array_unique(array_column($stored, 'mask')) as $mask) {
                    $page->assertSeeText($mask);
                }
                foreach ($rawMarkers as $raw) {
                    $page->assertDontSee($raw, false);
                }
            }
            $this->assertEqualsCanonicalizing(array_keys($stored), $details->viewData('visitors')->pluck('id')->all());
            $this->assertSame([
                'desktop' => 2, 'mobile' => 1, 'tablet' => 2, 'unknown' => 5,
            ], $overview->viewData('devices')->pluck('count', 'device_type')->sortKeys()->all());
        }

        $download = $this->get($exportUrl)->assertOk();
        $this->assertStringContainsString('text/csv', $download->headers->get('Content-Type', ''));
        $csv = $download->getContent();
        foreach ($rawMarkers as $raw) {
            $this->assertStringNotContainsString($raw, $csv);
        }
        $rows = $this->csv($csv);
        $this->assertCount(count($stored), $rows);
        foreach ($stored as $id => $expected) {
            $this->assertSame($expected['mask'], $rows[$id]['Masked IP address']);
            $this->assertSame($expected['device'], $rows[$id]['Device Category']);
            $this->assertSame('Unknown', $rows[$id]['Browser']);
            $this->assertSame('Unknown', $rows[$id]['Operating System']);
            $original = DB::table('visitor_traffic')->where('id', $id)->first();
            $this->assertSame($expected['ip'], $original->ip_address);
            $this->assertSame($expected['originalDevice'], $original->device_type);
            $this->assertSame('LegacyFixtureUA', $original->user_agent);
            $this->assertSame('LegacyFixtureGeography', $original->country);
        }
    }

    public function test_search_cannot_discover_raw_or_masked_addresses_and_coarse_device_filters_remain_available(): void
    {
        $this->actingAsWithMfa($this->staff(User::ROLE_ADMIN));
        $desktop = $this->legacyRow(0, '203.0.113.62', 'desktop');
        $unknown = $this->legacyRow(1, '198.51.100.xxx', 'LegacyDeviceFixture');
        $this->legacyRow(2, '2001:db8:abcd:1234:5555:6666:7777:8888', 'mobile');
        $this->legacyRow(3, '::ffff:192.0.2.99', 'tablet');

        foreach ([
            '203.0.113.62', '203.0.113', '198.51.100.xxx', '2001:db8:abcd:1234:5555:6666:7777:8888',
            '2001:db8:abcd', '::ffff:192.0.2.99', '192.0.2.xxx',
        ] as $ip) {
            $page = $this->get(route('admin.traffic.visitors', ['search' => $ip]))->assertOk();
            $this->assertSame(0, $page->viewData('visitors')->total(), $ip);
        }

        $publishedPath = $this->get(route('admin.traffic.visitors', ['search' => '/network-fixture-0']))->assertOk();
        $this->assertSame([$desktop], $publishedPath->viewData('visitors')->pluck('id')->all());
        $visitor = $this->get(route('admin.traffic.visitors', ['search' => 'network-visitor-1']))->assertOk();
        $this->assertSame([$unknown], $visitor->viewData('visitors')->pluck('id')->all());
        $selected = $this->get(route('admin.traffic.visitors', ['device' => 'unknown']))->assertOk();
        $this->assertSame([$unknown], $selected->viewData('visitors')->pluck('id')->all());
    }

    public function test_new_traffic_retains_only_coarse_device_data_and_masked_addresses_without_geography(): void
    {
        $this->withCredentials();
        $choice = $this->postJson(route('privacy.analytics-preference'), ['choice' => AnalyticsConsent::ANALYTICS])->assertOk();
        $this->withUnencryptedCookie(AnalyticsConsent::COOKIE_NAME, $choice->getCookie(AnalyticsConsent::COOKIE_NAME, false)->getValue());
        $fixtures = [
            ['/about', 'Mozilla/5.0 (Linux; Android 14; Mobile) Chrome/131.0.0.0', 'mobile', '203.0.113.85', '203.0.113.xxx'],
            ['/contact', 'Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1', 'tablet', '::ffff:203.0.113.88', '203.0.113.xxx'],
            ['/services', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/131.0.0.0 Safari/537.36', 'desktop',
                '2001:db8:1234:90ab:cdef:1234:5678:9abc', '2001:db8:1234:xxxx:xxxx:xxxx:xxxx:xxxx'],
            ['/work', 'UnrecognizedFixtureAgent', 'unknown', 'invalid-network-input', null],
        ];
        foreach ($fixtures as [$path, $agent, $device, $remote, $mask]) {
            $this->withServerVariables(['REMOTE_ADDR' => $remote])->get($path, [
                'User-Agent' => $agent, 'CF-IPCountry' => 'JP', 'X-Forwarded-Country' => 'DE',
            ])->assertOk();
            $raw = VisitorTraffic::query()->where('path', $path)->sole()->getRawOriginal();
            $this->assertSame($device, $raw['device_type']);
            $this->assertSame($mask, $raw['ip_address']);
            $this->assertNull($raw['user_agent']);
            $this->assertNull($raw['country']);
        }
        $this->assertDatabaseCount('visitor_traffic', 4);
    }

    private function legacyRow(int $index, ?string $ip, string $device): int
    {
        $path = '/network-fixture-'.$index;

        return DB::table('visitor_traffic')->insertGetId([
            'visitor_id' => 'network-visitor-'.$index, 'path' => $path, 'url' => 'https://example.test'.$path,
            'ip_address' => $ip, 'device_type' => $device, 'user_agent' => 'LegacyFixtureUA', 'country' => 'LegacyFixtureGeography',
            'browser' => 'LegacyFixtureBrowser', 'os' => 'LegacyFixtureOS',
            'created_at' => now()->subMinutes($index),
        ]);
    }

    private function csv(string $contents): array
    {
        $stream = fopen('php://memory', 'w+');
        try {
            fwrite($stream, $contents);
            rewind($stream);
            $header = fgetcsv($stream, escape: '');
            $this->assertIsArray($header);
            $rows = [];
            while (($values = fgetcsv($stream, escape: '')) !== false) {
                $row = array_combine($header, $values);
                $rows[$row['Hit ID']] = $row;
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active']);
    }
}
