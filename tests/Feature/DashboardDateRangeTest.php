<?php

namespace Tests\Feature;

use App\Models\StrategyCall;
use App\Models\User;
use App\Models\VisitorTraffic;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardDateRangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_date_ranges_use_the_application_calendar_and_match_linked_records(): void
    {
        $previousTimezone = date_default_timezone_get();
        config(['app.timezone' => 'Asia/Dhaka']);
        date_default_timezone_set('Asia/Dhaka');
        $this->travelTo(Carbon::parse('2026-03-01 18:00:01 UTC'));

        try {
            $this->seedDates();
            $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
            $otherStaff = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'active']);
            $otherStaff->created_at = '2024-01-01 00:00:00';
            $otherStaff->save();
            $this->actingAsWithMfa($admin);

            $default = $this->get(route('admin.dashboard'))->assertOk();
            $this->assertCardCounts($default, 6, 1);
            $this->assertSame(route('admin.strategy-calls.index', ['status' => 'pending']), $this->cardUrl($default, 'strategy-review'));
            $this->assertSame(route('admin.traffic.index', ['period' => 'today']), $this->cardUrl($default, 'traffic-today'));

            $presets = [
                'today' => [1, '2026-03-02', '2026-03-02'],
                'last_7_days' => [5, '2026-02-24', '2026-03-02'],
                'this_month' => [3, '2026-03-01', '2026-03-31'],
            ];
            foreach ($presets as $preset => [$count, $from, $to]) {
                $response = $this->get(route('admin.dashboard', ['dashboard_date_range' => $preset]))->assertOk();
                $this->assertCardCounts($response, $count, $count);
                $this->assertCount(1, $this->document($response)->query('//form[@data-dashboard-date-filter]//select[@name="dashboard_date_range"]/option[@value="'.$preset.'" and @selected]'));
                $this->assertLink($this->cardUrl($response, 'strategy-review'), 'admin.strategy-calls.index', [
                    'status' => 'pending',
                    'dashboard_date_range' => 'custom',
                    'dashboard_from' => $from,
                    'dashboard_to' => $to,
                ]);
            }

            $range = [
                'dashboard_date_range' => 'custom',
                'dashboard_from' => '2026-02-24',
                'dashboard_to' => '2026-02-28',
            ];
            $custom = $this->get(route('admin.dashboard', $range))->assertOk()
                ->assertSeeText('Asia/Dhaka')->assertSeeText('inclusive');
            $this->assertCardCounts($custom, 2, 2);
            $xpath = $this->document($custom);
            $this->assertCount(1, $xpath->query('//*[@data-dashboard-date-range]//time[@datetime="2026-02-24"]'));
            $this->assertCount(1, $xpath->query('//*[@data-dashboard-date-range]//time[@datetime="2026-02-28"]'));
            $this->assertSame(route('admin.users.index'), $this->cardUrl($custom, 'active-staff'));

            $strategyUrl = $this->cardUrl($custom, 'strategy-review');
            $this->assertLink($strategyUrl, 'admin.strategy-calls.index', $range + ['status' => 'pending']);
            $strategyList = $this->get($strategyUrl)->assertOk()->assertSee('data-dashboard-record-range', false);
            $calls = $strategyList->viewData('calls');
            $this->assertSame(2, $calls->total());
            $this->assertEqualsCanonicalizing(['start of seven days', 'final day last second'], $calls->pluck('name')->all());
            $strategyDocument = $this->document($strategyList);
            $this->assertCount(1, $strategyDocument->query('//form[@method="GET"]//input[@name="dashboard_from" and @value="2026-02-24"]'));
            $this->assertCount(1, $strategyDocument->query('//form[@method="GET"]//input[@name="dashboard_to" and @value="2026-02-28"]'));

            $trafficUrl = $this->cardUrl($custom, 'traffic-today');
            $this->assertLink($trafficUrl, 'admin.traffic.visitors', $range + ['bot_filter' => 'humans']);
            $visitors = $this->get($trafficUrl)->assertOk()->assertSee('data-dashboard-record-range', false)->viewData('visitors');
            $this->assertSame(2, $visitors->total());
            $this->assertEqualsCanonicalizing(['/start-of-seven-days', '/final-day-last-second'], $visitors->pluck('path')->all());

            $this->get(route('admin.traffic.export', $range + ['bot_filter' => 'humans']))
                ->assertOk()
                ->assertSee('/start-of-seven-days')
                ->assertSee('/final-day-last-second')
                ->assertDontSee('/before-seven-days')
                ->assertDontSee('/start-of-month')
                ->assertDontSee('/bot-within-range');

            $empty = $this->get(route('admin.dashboard', array_replace($range, [
                'dashboard_from' => '2026-02-15',
                'dashboard_to' => '2026-02-15',
            ])))->assertOk();
            $this->assertCardCounts($empty, 0, 0);
            $this->assertCount(1, $this->document($empty)->query('//*[@data-dashboard-comparison and normalize-space(.)="No comparable period"]'));
        } finally {
            $this->travelBack();
            date_default_timezone_set($previousTimezone);
        }
    }

    public static function invalidRanges(): array
    {
        return [
            'unknown preset' => [['dashboard_date_range' => 'quarter'], 'dashboard_date_range'],
            'missing custom end' => [['dashboard_date_range' => 'custom', 'dashboard_from' => '2026-02-24'], 'dashboard_to'],
            'impossible custom date' => [[
                'dashboard_date_range' => 'custom', 'dashboard_from' => '2026-02-30', 'dashboard_to' => '2026-03-02',
            ], 'dashboard_from'],
            'reversed custom dates' => [[
                'dashboard_date_range' => 'custom', 'dashboard_from' => '2026-03-02', 'dashboard_to' => '2026-02-24',
            ], 'dashboard_to'],
        ];
    }

    #[DataProvider('invalidRanges')]
    public function test_invalid_date_ranges_return_validation_errors(array $query, string $field): void
    {
        $viewer = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'active']);
        $this->actingAsInPortal($viewer)->getJson(route('admin.dashboard', $query))
            ->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public function test_invalid_date_range_without_a_referrer_returns_to_the_dashboard(): void
    {
        $viewer = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'active']);
        $this->actingAsInPortal($viewer)->get(route('admin.dashboard', [
            'dashboard_date_range' => 'custom',
            'dashboard_from' => '2026-03-02',
            'dashboard_to' => '2026-02-24',
        ]))->assertRedirect(route('admin.dashboard'))->assertSessionHasErrors('dashboard_to');
    }

    private function seedDates(): void
    {
        foreach ([
            'before seven days' => '2026-02-23 23:59:59',
            'start of seven days' => '2026-02-24 00:00:00',
            'final day last second' => '2026-02-28 23:59:59',
            'start of month' => '2026-03-01 00:00:00',
            'before today' => '2026-03-01 23:59:59',
            'start of today' => '2026-03-02 00:00:00',
        ] as $name => $timestamp) {
            $this->recordStrategyCall($name, $timestamp, 'pending');
            $this->recordTraffic($name, $timestamp, false);
        }

        $this->recordStrategyCall('closed within range', '2026-02-27 12:00:00', 'closed');
        $this->recordTraffic('bot within range', '2026-02-27 12:00:00', true);
    }

    private function recordStrategyCall(string $name, string $timestamp, string $status): void
    {
        $call = new StrategyCall([
            'name' => $name, 'company_name' => 'Calendar fixture', 'email' => 'calendar@example.test',
            'phone' => '15550101010', 'goal' => 'Campaign', 'budget' => 'Fixed', 'details' => 'Date fixture', 'status' => $status,
        ]);
        $call->created_at = $timestamp;
        $call->save();
    }

    private function recordTraffic(string $name, string $timestamp, bool $bot): void
    {
        $path = '/'.str_replace(' ', '-', $name);
        $hit = new VisitorTraffic([
            'visitor_id' => 'calendar-fixture', 'path' => $path, 'url' => 'https://calendar-fixture.example.test'.$path,
            'status_code' => 200, 'is_bot' => $bot,
        ]);
        $hit->created_at = $timestamp;
        $hit->save();
    }

    private function assertCardCounts(TestResponse $response, int $strategy, int $traffic): void
    {
        $cards = array_column($response->viewData('cards'), 'value', 'key');
        $this->assertSame($strategy, $cards['strategy-review']);
        $this->assertSame($traffic, $cards['traffic-today']);
        $this->assertSame(2, $cards['active-staff']);
    }

    private function cardUrl(TestResponse $response, string $card): string
    {
        $link = $this->document($response)->query('//a[@data-dashboard-card="'.$card.'"]/@href');
        $this->assertCount(1, $link);

        return $link->item(0)->nodeValue;
    }

    private function assertLink(string $url, string $routeName, array $parameters): void
    {
        $this->assertSame(parse_url(route($routeName), PHP_URL_PATH), parse_url($url, PHP_URL_PATH));
        parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
        $this->assertEquals($parameters, $query);
    }

    private function document(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}
