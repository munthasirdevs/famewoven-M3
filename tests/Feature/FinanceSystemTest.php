<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FinanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FinanceSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_unbalanced_journal_rejected_role_access_enforced_and_period_locks_work(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active', 'is_designated_owner' => true]);
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $service = app(FinanceService::class);

        // Editor / ordinary staff CANNOT view or mutate finance system
        $this->actingAsWithMfa($editor)->get(route('admin.finance.index'))->assertForbidden();

        // Unbalanced double-entry journal MUST be rejected (FIN02)
        try {
            $service->postBalancedJournal($owner, [
                'entry_date' => '2026-12-01',
                'description' => 'Bad Journal',
                'lines' => [
                    ['account_code' => '1000', 'debit' => '100.00', 'credit' => '0'],
                    ['account_code' => '4000', 'debit' => '0', 'credit' => '90.00'],
                ],
            ]);
            $this->fail('Unbalanced journal should fail validation.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // Balanced USD and BDT entries keep separate currency totals (FIN08, AC4)
        $service->postBalancedJournal($owner, [
            'idempotency_key' => 'usd-j1',
            'entry_date' => '2026-12-01',
            'description' => 'USD Client Payment',
            'original_currency' => 'USD',
            'reporting_currency' => 'USD',
            'lines' => [
                ['account_code' => '1000', 'debit' => '500.00', 'credit' => '0'],
                ['account_code' => '4000', 'debit' => '0', 'credit' => '500.00'],
            ],
        ]);
        // Retry same idempotency_key does not duplicate journal (FIN03)
        $service->postBalancedJournal($owner, [
            'idempotency_key' => 'usd-j1',
            'entry_date' => '2026-12-01',
            'description' => 'USD Client Payment Retry',
            'original_currency' => 'USD',
            'reporting_currency' => 'USD',
            'lines' => [
                ['account_code' => '1000', 'debit' => '500.00', 'credit' => '0'],
                ['account_code' => '4000', 'debit' => '0', 'credit' => '500.00'],
            ],
        ]);
        $service->postBalancedJournal($owner, [
            'entry_date' => '2026-12-01',
            'description' => 'BDT Client Deposit',
            'original_currency' => 'BDT',
            'reporting_currency' => 'USD',
            'fx_rate' => '0.008333',
            'fx_source' => 'Bangladesh Bank',
            'lines' => [
                ['account_code' => '1000', 'debit' => '12000.00', 'credit' => '0'],
                ['account_code' => '2100', 'debit' => '0', 'credit' => '12000.00'],
            ],
        ]);

        $summary = $service->summaryByCurrency();
        $this->assertEquals(500.0, $summary['USD']['cash_balance']);
        $this->assertEquals(500.0, $summary['USD']['earned_revenue']);
        $this->assertEquals(12000.0, $summary['BDT']['cash_balance']);
        $this->assertEquals(12000.0, $summary['BDT']['deferred_revenue']);
        $this->assertSame(2, DB::table('finance_journals')->count());

        // Lock period -> reject edit directly into closed period with 409 (FIN07, AC3)
        $this->actingAsWithMfa($owner)->post(route('admin.finance.periods.close', '2026-12'))->assertRedirect();
        $this->actingAsWithMfa($owner)->post(route('admin.finance.journals.store'), [
            'entry_date' => '2026-12-05',
            'description' => 'Attempt post in locked period',
            'lines' => [
                ['account_code' => '5000', 'debit' => '50', 'credit' => '0'],
                ['account_code' => '1000', 'debit' => '0', 'credit' => '50'],
            ],
        ])->assertStatus(409);

        // Formally reopen with reason -> allowed
        $this->actingAsWithMfa($owner)->post(route('admin.finance.periods.reopen', '2026-12'), [
            'reason' => 'Year-end audit adjustment',
        ])->assertRedirect();
    }

    public function test_expense_approval_separation_non_expense_classification_and_bank_reconciliation(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active', 'is_designated_owner' => true]);
        $approver = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $service = app(FinanceService::class);

        // Expense > 500 threshold cannot be self-approved without explicit designated sole-owner override (FIN05, AC1)
        $exp = $service->createExpense($approver, [
            'vendor_name' => 'Studio Gear Co',
            'category_kind' => 'asset',
            'incurred_date' => '2026-12-02',
            'currency' => 'USD',
            'amount' => '1200.00',
            'description' => 'Studio Camera Asset',
        ]);
        $this->assertSame(1, (int) $exp->requires_dual_approval);

        // Self-approval without override rejected
        $this->actingAsWithMfa($approver)
            ->post(route('admin.finance.expenses.approve', $exp->id))
            ->assertForbidden();

        // Separate approver ($owner) succeeds and classifies under Asset (1200), NOT P&L Expense (5000) (FIN06)
        $this->actingAsWithMfa($owner)
            ->post(route('admin.finance.expenses.approve', $exp->id))
            ->assertRedirect();

        $summary = $service->summaryByCurrency();
        $this->assertEquals(0.0, $summary['USD']['expenses']);
        $this->assertEquals(-1200.0, $summary['USD']['cash_balance']);

        // Bank statement duplicate detection and balance mismatch protection (FIN09, AC5)
        $imp = $service->importBankStatement($owner, 'Operating USD', 'USD', '1000.00', '1500.00', [
            ['tx_date' => '2026-12-01', 'description' => 'Client Wire', 'reference' => 'WIRE-901', 'amount' => '500.00'],
        ]);
        $this->assertSame(1, $imp['inserted']);

        // Re-importing exact statement line skips duplicate cleanly without double-counting (AC5)
        $reimp = $service->importBankStatement($owner, 'Operating USD', 'USD', '1500.00', '1500.00', [
            ['tx_date' => '2026-12-01', 'description' => 'Client Wire', 'reference' => 'WIRE-901', 'amount' => '500.00'],
        ]);
        $this->assertSame(0, $reimp['inserted']);
        $this->assertSame(1, $reimp['duplicates_skipped']);

        // Export job expiration enforced cleanly
        $job = $service->createExpiringExport($owner);
        $this->actingAsWithMfa($owner)->get(route('admin.finance.exports.download', $job->id))->assertOk();
        DB::table('finance_export_jobs')->where('id', $job->id)->update(['expires_at' => now()->subMinute()->toDateTimeString()]);
        $this->actingAsWithMfa($owner)->get(route('admin.finance.exports.download', $job->id))->assertForbidden();
    }
}
