<?php

namespace Tests\Feature;

use App\Models\PortalSessionRecord;
use App\Models\StrategyCall;
use App\Models\User;
use App\Models\VisitorTraffic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_refresh_rechecks_current_role_without_extending_the_workspace_session(): void
    {
        $initial = $this->freezeSecond();
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($administrator);
        $session = PortalSessionRecord::query()->where('user_id', $administrator->id)->sole();
        $deadline = $initial->copy()->addDays(7);
        $this->travelTo($deadline->copy()->subSecond());

        $endpoint = route('admin.dashboard.metrics');
        $response = $this->getJson($endpoint, ['Sec-Fetch-Mode' => 'same-origin'])->assertOk()
            ->assertJsonPath('dashboardMode', 'administrator')
            ->assertJsonPath('userId', (string) $administrator->id)
            ->assertJsonPath('sessionVersion', (string) session('portal_session.epoch'));
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertSame($initial->timestamp, $session->refresh()->last_activity_at);
        $this->assertSame($deadline->timestamp, $session->expires_at);

        $this->travelTo($deadline);
        $this->getJson($endpoint)->assertUnauthorized()->assertJsonMissingPath('cards');
    }

    public function test_refresh_reports_each_sources_last_check_and_retains_a_valid_zero_after_recovery(): void
    {
        $initial = $this->freezeSecond();
        $viewer = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'active']);
        $this->actingAsInPortal($viewer);

        $recorded = $initial->copy()->subMinutes(2);
        $hit = new VisitorTraffic(['visitor_id' => 'metrics-fixture', 'path' => '/about', 'url' => 'https://metrics.example.test/about', 'is_bot' => false]);
        $hit->created_at = $recorded;
        $hit->save();
        $range = [
            'dashboard_date_range' => 'custom',
            'dashboard_from' => $recorded->toDateString(),
            'dashboard_to' => $recorded->toDateString(),
        ];
        $endpoint = route('admin.dashboard.metrics', $range + ['include_finance' => 1, 'dashboardMode' => 'administrator']);
        $snapshot = $this->getJson($endpoint)->assertOk()
            ->assertJsonPath('dashboardMode', 'viewer')
            ->assertJsonPath('cards.traffic-today.value', 1)
            ->assertJsonPath('cards.traffic-today.checkedAt', $initial->toIso8601String())
            ->assertJsonPath('trafficRecordedAt', $recorded->toIso8601String());
        $this->assertEqualsCanonicalizing(['strategy-total', 'creator-total', 'subscriber-active', 'traffic-today'], array_keys($snapshot->json('cards')));

        $this->travelTo($initial->copy()->addMinute());
        Schema::rename('visitor_traffic', 'traffic_outage_fixture');
        try {
            $this->getJson($endpoint)->assertOk()
                ->assertJsonPath('cards.traffic-today', ['value' => null, 'checkedAt' => null])
                ->assertJsonPath('trafficRecordedAt', null)
                ->assertJsonPath('cards.creator-total.value', 0)
                ->assertJsonPath('cards.creator-total.checkedAt', now()->toIso8601String())
                ->assertDontSee('SQLSTATE');
            $this->get(route('admin.dashboard', $range))->assertOk()
                ->assertViewHas('cards', fn ($cards) => array_column($cards, 'value', 'key')['traffic-today'] === null)
                ->assertSeeText('Unavailable')->assertDontSee('SQLSTATE');
        } finally {
            Schema::rename('traffic_outage_fixture', 'visitor_traffic');
        }

        $hit->delete();
        $this->travelTo($initial->copy()->addMinutes(2));
        $this->getJson($endpoint)->assertOk()
            ->assertJsonPath('cards.traffic-today.value', 0)
            ->assertJsonPath('cards.traffic-today.checkedAt', now()->toIso8601String())
            ->assertJsonPath('trafficRecordedAt', null);
    }

    public function test_empty_filtered_and_unavailable_previews_give_distinct_feedback(): void
    {
        $viewer = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'active']);
        $this->actingAsInPortal($viewer);
        $dashboard = route('admin.dashboard');
        $this->get($dashboard)->assertOk()->assertSeeText('No strategy inquiries have been submitted yet.');

        StrategyCall::query()->create([
            'name' => 'Open strategy fixture',
            'company_name' => 'Strategy fixture company',
            'email' => 'strategy-fixture@example.test',
            'phone' => '15550101010',
            'goal' => 'Campaign',
            'budget' => 'Fixed',
            'details' => 'A fixture outside the selected report dates.',
            'status' => 'pending',
        ]);
        $this->get($dashboard)->assertOk()->assertSeeText('Strategy fixture company');
        $previousDay = now()->subDay()->toDateString();
        $this->get(route('admin.dashboard', [
            'dashboard_date_range' => 'custom',
            'dashboard_from' => $previousDay,
            'dashboard_to' => $previousDay,
        ]))->assertOk()->assertDontSee('Strategy fixture company')
            ->assertSeeText('No strategy inquiries match these dates.')->assertSeeText('Reset to default');

        Schema::rename('strategy_calls', 'strategy_outage_fixture');
        try {
            $this->get($dashboard)->assertOk()
                ->assertSeeText('Strategy inquiries are temporarily unavailable.')
                ->assertDontSeeText('No strategy inquiries have been submitted yet.')
                ->assertSeeText('No creator applications have been submitted yet.')
                ->assertDontSee('SQLSTATE');
        } finally {
            Schema::rename('strategy_outage_fixture', 'strategy_calls');
        }
    }
}
