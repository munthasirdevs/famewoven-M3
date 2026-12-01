<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyPortalRequestForgery;
use App\Models\StrategyCall;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DashboardPreferencesTest extends TestCase
{
    use RefreshDatabase;

    private const VIEWER_ORDER = ['strategy-total', 'creator-total', 'subscriber-active', 'traffic-today'];

    private const FIRST_RANGE = ['dashboard_date_range' => 'custom', 'dashboard_from' => '2026-03-02', 'dashboard_to' => '2026-03-03'];

    private const SECOND_RANGE = ['dashboard_date_range' => 'custom', 'dashboard_from' => '2026-03-04', 'dashboard_to' => '2026-03-05'];

    public function test_card_order_and_saved_dates_remain_personal_with_a_non_persistent_bypass(): void
    {
        $first = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'active']);
        $second = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'active']);
        $this->recordCall('2026-03-02 12:00:00');
        $this->recordCall('2026-03-05 12:00:00');
        $this->recordCall('2026-03-05 13:00:00');
        $dashboard = route('admin.dashboard');
        $preferences = route('admin.dashboard.preferences');

        $this->actingAsInPortal($first);
        $this->assertOrder(self::VIEWER_ORDER, $this->get($dashboard));
        $this->post($preferences, ['operation' => 'move', 'key' => 'traffic-today', 'direction' => 'up'])->assertRedirect();
        $firstOrder = ['strategy-total', 'creator-total', 'traffic-today', 'subscriber-active'];
        $this->assertSame($firstOrder, $this->savedOrder($first));
        $this->saveFilterFromDashboard(self::FIRST_RANGE);

        $firstDashboard = $this->get($dashboard)->assertOk();
        $this->assertOrder($firstOrder, $firstDashboard);
        $this->assertRange($firstDashboard, self::FIRST_RANGE);
        $this->assertSame(1, array_column($firstDashboard->viewData('cards'), 'value', 'key')['strategy-total']);
        $metrics = $this->document($firstDashboard)->query('//*[@data-dashboard-metrics-url]/@data-dashboard-metrics-url');
        $this->assertCount(1, $metrics);
        $this->getJson($metrics->item(0)->nodeValue)->assertOk()->assertJsonPath('cards.strategy-total.value', 1);

        $this->actingAsInPortal($second);
        $this->assertOrder(self::VIEWER_ORDER, $this->get($dashboard)->assertViewHas('dashboardDateRange', fn ($range) => $range === null));
        $this->saveFilterFromDashboard(self::SECOND_RANGE);
        $secondDashboard = $this->get($dashboard)->assertOk();
        $this->assertOrder(self::VIEWER_ORDER, $secondDashboard);
        $this->assertRange($secondDashboard, self::SECOND_RANGE);
        $this->assertSame(2, array_column($secondDashboard->viewData('cards'), 'value', 'key')['strategy-total']);

        $this->actingAsInPortal($first);
        $noFilter = ['dashboard_date_range' => ''];
        $bypassed = $this->get(route('admin.dashboard', $noFilter))->assertOk()
            ->assertViewHas('dashboardDateRange', fn ($range) => $range === null);
        $this->assertSame(3, array_column($bypassed->viewData('cards'), 'value', 'key')['strategy-total']);
        $search = $this->document($bypassed)->query('//form[@data-dashboard-search]/@action');
        $this->assertCount(1, $search);
        $this->assertSame(route('admin.dashboard.search', $noFilter), $search->item(0)->nodeValue);
        $results = $this->post($search->item(0)->nodeValue, ['dashboard_query' => 'Preferences fixture'])->assertOk();
        $this->assertCount(3, $results->viewData('dashboardSearchResults')[0]['records']);
        $back = $this->document($results)->query('//main//a[normalize-space(.)="Back to dashboard"]/@href');
        $this->assertCount(1, $back);
        $this->assertSame(route('admin.dashboard', $noFilter), $back->item(0)->nodeValue);
        $this->get($back->item(0)->nodeValue)->assertOk()->assertViewHas('dashboardDateRange', fn ($range) => $range === null);
        $this->assertRange($this->get($dashboard)->assertOk(), self::FIRST_RANGE);

        $this->post($preferences, ['operation' => 'clear-filter'])->assertRedirect();
        $this->assertOrder($firstOrder, $this->get($dashboard)->assertViewHas('dashboardDateRange', fn ($range) => $range === null));
        $this->assertDatabaseHas('dashboard_preferences', ['user_id' => $first->id, 'date_preset' => null, 'date_from' => null, 'date_to' => null]);
        $this->actingAsInPortal($second);
        $this->assertRange($this->get($dashboard)->assertOk(), self::SECOND_RANGE);
    }

    public function test_saved_named_preset_rolls_forward_while_an_explicit_range_overrides_it(): void
    {
        $beforeMidnight = Carbon::parse('2026-03-02 23:59:59', config('app.timezone'));
        $this->travelTo($beforeMidnight);
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $this->actingAsInPortal($editor);
        $this->saveFilterFromDashboard(['dashboard_date_range' => 'last_7_days']);
        $this->assertDatabaseHas('dashboard_preferences', ['user_id' => $editor->id, 'date_preset' => 'last_7_days', 'date_from' => null, 'date_to' => null]);
        $dashboard = route('admin.dashboard');
        $this->assertRange($this->get($dashboard)->assertOk(), [
            'dashboard_date_range' => 'last_7_days', 'dashboard_from' => '2026-02-24', 'dashboard_to' => '2026-03-02',
        ]);

        $this->travelTo($beforeMidnight->copy()->addSeconds(2));
        $this->assertRange($this->get(route('admin.dashboard', self::FIRST_RANGE))->assertOk(), self::FIRST_RANGE);
        $this->assertRange($this->get($dashboard)->assertOk(), [
            'dashboard_date_range' => 'last_7_days', 'dashboard_from' => '2026-02-25', 'dashboard_to' => '2026-03-03',
        ]);
    }

    public function test_invalid_or_unapproved_preference_changes_do_not_change_a_saved_layout(): void
    {
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $this->actingAsInPortal($editor);
        $preferences = route('admin.dashboard.preferences');
        $this->post($preferences, ['operation' => 'move', 'key' => 'creator-review', 'direction' => 'up'])->assertRedirect();

        $this->postJson($preferences, ['operation' => 'move', 'key' => 'access-requests', 'direction' => 'up', 'role' => 'administrator'])
            ->assertUnprocessable()->assertJsonValidationErrors('key');
        $this->postJson($preferences, ['operation' => 'move', 'key' => 'strategy-review', 'direction' => 'first'])
            ->assertUnprocessable()->assertJsonValidationErrors('direction');
        $this->postJson($preferences, ['operation' => 'replace', 'card_order' => ['access-requests', 'outstanding-invoices']])
            ->assertUnprocessable()->assertJsonValidationErrors('operation');
        $this->postJson(route('admin.dashboard.preferences', array_replace(self::FIRST_RANGE, ['dashboard_from' => '2026-02-30'])), ['operation' => 'save-filter'])
            ->assertUnprocessable()->assertJsonValidationErrors('dashboard_from');

        $this->assertSame(['creator-review', 'strategy-review'], $this->savedOrder($editor));
        $this->assertDatabaseHas('dashboard_preferences', ['user_id' => $editor->id, 'date_preset' => null]);
    }

    public function test_demotion_prunes_only_disallowed_cards_and_preserves_the_saved_filter(): void
    {
        config(['session.driver' => 'database', 'session.connection' => null]);
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->useBrowser()->actingAsWithMfa($administrator);
        $this->app['auth']->guard('web')->login($administrator);
        session()->save();
        $oldCookie = session()->getId();
        $this->useBrowser($oldCookie);
        $this->post(route('admin.dashboard.preferences'), ['operation' => 'move', 'key' => 'creator-review', 'direction' => 'up'])->assertRedirect();
        $this->post(route('admin.dashboard.preferences', self::FIRST_RANGE), ['operation' => 'save-filter'])->assertRedirect();
        $this->assertSame(['access-requests', 'creator-review', 'strategy-review', 'active-staff', 'traffic-today'], $this->savedOrder($administrator));
        $this->getJson(route('admin.dashboard.metrics'))->assertOk()->assertJsonPath('cards.access-requests.value', 0);

        $directory = route('admin.users.index');
        $this->useBrowser()->actingAsWithMfa($owner)->from($directory)->patch(route('admin.users.update', $administrator), [
            'role' => User::ROLE_EDITOR, 'status' => 'active',
        ])->assertRedirect($directory)->assertSessionDoesntHaveErrors();
        $this->assertSame(['creator-review', 'strategy-review'], $this->savedOrder($administrator));
        $this->assertDatabaseHas('dashboard_preferences', [
            'user_id' => $administrator->id, 'date_preset' => 'custom', 'date_from' => '2026-03-02', 'date_to' => '2026-03-03',
        ]);
        $this->useBrowser($oldCookie)->getJson(route('admin.dashboard.metrics'))->assertUnauthorized()->assertJsonMissingPath('cards');

        $this->useBrowser()->post(route('admin.login.submit'), ['email' => $administrator->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $editorCookie = session()->getId();
        $freshDashboard = $this->useBrowser($editorCookie)->get(route('admin.dashboard'))->assertOk()->assertViewHas('dashboardMode', 'editor');
        $this->assertOrder(['creator-review', 'strategy-review'], $freshDashboard);
        $this->assertRange($freshDashboard, self::FIRST_RANGE);
    }

    public function test_preferences_post_requires_the_current_csrf_token(): void
    {
        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $this->actingAsInPortal($editor);
        $preferences = route('admin.dashboard.preferences');
        $move = ['operation' => 'move', 'key' => 'creator-review', 'direction' => 'up'];

        $this->post($preferences, $move)->assertStatus(419);
        $this->assertDatabaseMissing('dashboard_preferences', ['user_id' => $editor->id]);
        $this->post($preferences, $move + ['_token' => session()->token()])->assertRedirect();
        $this->assertSame(['creator-review', 'strategy-review'], $this->savedOrder($editor));
    }

    public function test_preferences_setup_does_not_block_the_dashboard_or_staff_role_changes(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $this->actingAsWithMfa($owner);
        Schema::rename('dashboard_preferences', 'dashboard_preferences_setup_fixture');
        try {
            $dashboard = $this->get(route('admin.dashboard'))->assertOk()
                ->assertViewHas('dashboardPreferenceState', 'setup')
                ->assertSeeText('Dashboard preferences require an update to the workspace database.');
            $this->assertCount(1, $this->document($dashboard)->query('//*[@data-dashboard-preference-state="setup"]'));
            $this->assertCount(0, $this->document($dashboard)->query('//*[@data-dashboard-preference-state="setup"]//form'));

            $directory = route('admin.users.index');
            $this->from($directory)->patch(route('admin.users.update', $editor), ['role' => User::ROLE_VIEWER, 'status' => 'active'])
                ->assertRedirect($directory)->assertSessionDoesntHaveErrors();
            $this->assertSame(User::ROLE_VIEWER, $editor->fresh()->staffRole());
        } finally {
            Schema::rename('dashboard_preferences_setup_fixture', 'dashboard_preferences');
        }
    }

    private function assertOrder(array $expected, TestResponse $response): void
    {
        $response->assertOk();
        $this->assertSame($expected, array_column($response->viewData('cards'), 'key'));
        $keys = $this->document($response)->query('//*[@data-dashboard-card]/@data-dashboard-card');
        $this->assertSame($expected, array_map(fn ($key) => $key->nodeValue, iterator_to_array($keys)));
    }

    private function saveFilterFromDashboard(array $parameters): void
    {
        $response = $this->get(route('admin.dashboard', $parameters))->assertOk();
        $action = $this->document($response)->query('//form[@method="POST" and .//button[@data-dashboard-save-filter]]/@action');
        $this->assertCount(1, $action);
        $url = $action->item(0)->nodeValue;
        $this->assertSame(route('admin.dashboard.preferences', $parameters), $url);
        $this->post($url, ['operation' => 'save-filter'])->assertRedirect();
    }

    private function assertRange(TestResponse $response, array $expected): void
    {
        $range = $response->viewData('dashboardDateRange');
        $this->assertNotNull($range);
        $this->assertSame($expected['dashboard_date_range'], $range->preset);
        $this->assertSame($expected['dashboard_from'], $range->start->toDateString());
        $this->assertSame($expected['dashboard_to'], $range->lastDay()->toDateString());
    }

    private function savedOrder(User $actor): array
    {
        return json_decode(DB::table('dashboard_preferences')->where('user_id', $actor->id)->value('card_order'), true, flags: JSON_THROW_ON_ERROR);
    }

    private function document(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }

    private function useBrowser(?string $cookie = null): static
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        session()->flush();
        session()->setId($cookie);

        return $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    }

    private function recordCall(string $date): void
    {
        $record = new StrategyCall([
            'name' => 'Dashboard preference inquiry', 'company_name' => 'Preferences fixture', 'email' => 'preferences@example.test',
            'phone' => '15550101010', 'goal' => 'Campaign', 'budget' => 'Fixed', 'details' => 'Calendar fixture', 'status' => 'pending',
        ]);
        $record->created_at = $date;
        $record->save();
    }
}
