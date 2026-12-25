<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

class DashboardFeatureCompletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_removing_finance_access_while_dashboard_is_open_stops_exposing_finance_values(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $wsId = Workspace::defaultId();

        $financeGranted = true;
        Gate::define('access-finance', static function (User $user) use ($admin, &$financeGranted): bool {
            return $financeGranted && $user->is($admin);
        });

        DB::table('invoices')->insert([
            'workspace_id' => $wsId,
            'user_id' => $admin->id,
            'invoice_number' => 'INV-DASH-FIN-01',
            'status' => 'issued',
            'issue_date' => '2026-11-01',
            'due_date' => now()->subDays(3)->toDateString(),
            'client_name' => 'Secret Finance Client',
            'currency' => 'USD',
            'subtotal' => 450.00,
            'total' => 450.00,
            'paid_amount' => 0.00,
            'balance_due' => 450.00,
            'issued_at' => now()->subDays(3),
            'created_at' => now()->subDays(3),
            'updated_at' => now(),
        ]);

        $this->actingAsWithMfa($admin);

        // Step 1: With finance access, card, metrics JSON, search, and notifications expose finance values
        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('data-dashboard-module-card="outstanding-invoices"', false)
            ->assertSee('USD 450.00 outstanding');

        $this->getJson(route('admin.dashboard.metrics'))
            ->assertOk()
            ->assertJsonPath('moduleCards.outstanding-invoices.value', 1)
            ->assertJsonPath('moduleCards.outstanding-invoices.currencyTotals.USD.outstanding', '450.00');

        $this->post(route('admin.dashboard.search'), ['dashboard_query' => 'INV-DASH-FIN-01'])
            ->assertOk()
            ->assertSee('INV-DASH-FIN-01');

        $this->get(route('admin.notifications.index'))
            ->assertOk()
            ->assertSee('Invoice & PDF alerts')
            ->assertSee('1 overdue invoice');

        // Step 2: Remove finance access while session/dashboard stays open
        $financeGranted = false;

        DB::enableQueryLog();
        $dash = $this->get(route('admin.dashboard'))->assertOk();
        $metrics = $this->getJson(route('admin.dashboard.metrics'))->assertOk();
        $search = $this->post(route('admin.dashboard.search'), ['dashboard_query' => 'INV-DASH-FIN-01'])->assertOk();
        $notifs = $this->get(route('admin.notifications.index'))->assertOk();
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        DB::flushQueryLog();

        $dash->assertDontSee('outstanding-invoices')->assertDontSee('450.00');
        $this->assertArrayNotHasKey('outstanding-invoices', $metrics->json('moduleCards'));
        $search->assertDontSee('INV-DASH-FIN-01')->assertDontSee('Secret Finance Client');
        $notifs->assertDontSee('Invoice & PDF alerts')->assertDontSee('overdue invoice');

        $queriedInvoices = collect($queries)->contains(static fn (string $sql): bool => str_contains($sql, 'invoices'));
        $this->assertFalse($queriedInvoices, 'Authorized check must block before querying invoices.');
    }

    public function test_changing_task_and_invoice_keeps_dashboard_cards_and_filtered_lists_in_sync(): void
    {
        $now = CarbonImmutable::parse('2026-12-01 15:00:00', 'UTC');
        $this->travelTo($now);

        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $wsId = Workspace::defaultId();

        $projectId = (string) Str::uuid();
        DB::table('work_projects')->insert([
            'id' => $projectId,
            'workspace_id' => $wsId,
            'owner_user_id' => $owner->id,
            'created_by' => $owner->id,
            'title' => 'Sync Operations',
            'submission_id' => (string) Str::uuid(),
            'request_hash' => hash('sha256', 'sync-proj'),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $taskId = (string) Str::uuid();
        DB::table('work_tasks')->insert([
            'id' => $taskId,
            'project_id' => $projectId,
            'created_by' => $owner->id,
            'assignee_user_id' => $owner->id,
            'title' => 'Overdue Quarterly Deliverable',
            'status' => 'in_progress',
            'deadline_kind' => 'date',
            'due_on' => $now->subDays(2)->toDateString(),
            'submission_id' => (string) Str::uuid(),
            'request_hash' => hash('sha256', 'sync-task'),
            'created_at' => $now->subDays(5),
            'updated_at' => $now->subDays(5),
        ]);

        $invoiceId = DB::table('invoices')->insertGetId([
            'workspace_id' => $wsId,
            'user_id' => $owner->id,
            'invoice_number' => 'INV-SYNC-999',
            'status' => 'issued',
            'issue_date' => $now->subDays(10)->toDateString(),
            'due_date' => $now->subDays(1)->toDateString(),
            'client_name' => 'Sync Holdings',
            'currency' => 'USD',
            'subtotal' => 200.00,
            'total' => 200.00,
            'paid_amount' => 0.00,
            'balance_due' => 200.00,
            'issued_at' => $now->subDays(10),
            'created_at' => $now->subDays(10),
            'updated_at' => $now->subDays(10),
        ]);

        $this->actingAsWithMfa($owner);

        // Verify card metrics & linked filtered lists both agree (count = 1 each)
        $metricsBefore = $this->getJson(route('admin.dashboard.metrics'))->assertOk();
        $metricsBefore->assertJsonPath('moduleCards.overdue-tasks.value', 1)
            ->assertJsonPath('moduleCards.outstanding-invoices.value', 1);

        $this->get($metricsBefore->json('moduleCards.overdue-tasks.href'))
            ->assertOk()
            ->assertSee('Overdue Quarterly Deliverable');

        $this->get($metricsBefore->json('moduleCards.outstanding-invoices.href'))
            ->assertOk()
            ->assertSee('INV-SYNC-999');

        // Mutate both task (mark done) and invoice (void)
        DB::table('work_tasks')->where('id', $taskId)->update(['status' => 'done', 'updated_at' => $now]);
        $this->postJson(route('admin.invoices.void', $invoiceId), ['reason' => 'Closed during check'])->assertOk();

        // Refresh dashboard metrics & follow card links again -> both agree at 0
        $metricsAfter = $this->getJson(route('admin.dashboard.metrics'))->assertOk();
        $metricsAfter->assertJsonPath('moduleCards.overdue-tasks.value', 0)
            ->assertJsonPath('moduleCards.outstanding-invoices.value', 0);

        $this->get($metricsAfter->json('moduleCards.overdue-tasks.href'))
            ->assertOk()
            ->assertDontSee('Overdue Quarterly Deliverable');

        $this->get($metricsAfter->json('moduleCards.outstanding-invoices.href'))
            ->assertOk()
            ->assertDontSee('INV-SYNC-999');
    }
}
