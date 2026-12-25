<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use App\Services\FinanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FinanceSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_journal_rejects_amounts_that_cannot_be_stored_in_cents(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);

        $this->actingAsWithMfa($owner)->postJson(route('admin.finance.journals.store'), [
            'entry_date' => '2026-12-01',
            'description' => 'Fractional cents',
            'lines' => [
                ['account_code' => '1000', 'debit' => '0.005', 'credit' => '0'],
                ['account_code' => '1000', 'debit' => '0.005', 'credit' => '0'],
                ['account_code' => '4000', 'debit' => '0', 'credit' => '0.010'],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors('lines');

        $this->assertDatabaseCount('finance_journals', 0);
        $this->assertDatabaseCount('finance_journal_lines', 0);
    }

    public function test_bank_import_rejects_repeated_rows_without_leaving_partial_records(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $row = ['tx_date' => '2026-12-01', 'description' => 'Client wire', 'reference' => 'W-1', 'amount' => '25.00'];

        $this->actingAsWithMfa($owner)->postJson(route('admin.finance.bank-imports.store'), [
            'bank_account_name' => 'Studio bank',
            'currency' => 'USD',
            'opening_balance' => '0.00',
            'closing_balance' => '50.00',
            'rows' => [$row, $row],
        ])->assertUnprocessable()->assertJsonValidationErrors('rows');

        $this->assertDatabaseCount('finance_bank_imports', 0);
        $this->assertDatabaseCount('finance_bank_lines', 0);
    }

    public function test_bank_import_still_proves_the_balance_when_some_rows_overlap(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $previous = ['tx_date' => '2026-12-01', 'description' => 'Client wire', 'reference' => 'W-1', 'amount' => '25.00'];
        $next = ['tx_date' => '2026-12-02', 'description' => 'Client wire', 'reference' => 'W-2', 'amount' => '10.00'];
        $service = app(FinanceService::class);
        $service->importBankStatement($owner, 'Studio bank', 'USD', '0.00', '25.00', [$previous]);

        $this->actingAsWithMfa($owner)->postJson(route('admin.finance.bank-imports.store'), [
            'bank_account_name' => 'Studio bank',
            'currency' => 'USD',
            'opening_balance' => '0.00',
            'closing_balance' => '999.00',
            'rows' => [$previous, $next],
        ])->assertUnprocessable()->assertJsonValidationErrors('closing_balance');

        $this->assertDatabaseCount('finance_bank_imports', 1);
        $this->assertDatabaseCount('finance_bank_lines', 1);

        $import = $service->importBankStatement($owner, 'Studio bank', 'USD', '0.00', '35.00', [$previous, $next]);
        $this->assertSame(1, $import['inserted']);
        $this->assertSame(1, $import['duplicates_skipped']);
        $this->assertDatabaseCount('finance_bank_lines', 2);
    }

    public function test_finance_dashboard_charts_posted_cash_by_selected_currency_and_period(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 15)->startOfDay());
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $finance = app(FinanceService::class);

        $this->actingAsWithMfa($owner)->get(route('admin.finance.index'))->assertOk()
            ->assertSeeText('No posted cash activity to chart.');

        foreach ([
            ['2026-08-05', 'USD', '100.00', '0'],
            ['2026-10-02', 'USD', '25.00', '0'],
            ['2026-11-04', 'USD', '0', '175.00'],
            ['2026-12-03', 'BDT', '9000.00', '0'],
            ['2026-12-30', 'USD', '80.00', '0'],
        ] as [$date, $currency, $debit, $credit]) {
            $finance->postBalancedJournal($owner, [
                'entry_date' => $date, 'description' => 'Dashboard chart entry', 'original_currency' => $currency,
                'lines' => [
                    ['account_code' => '1000', 'debit' => $debit, 'credit' => $credit],
                    ['account_code' => '4000', 'debit' => $credit, 'credit' => $debit],
                ],
            ]);
        }

        $usd = $this->get(route('admin.finance.index', ['currency' => 'USD', 'range' => '3m']))->assertOk()
            ->assertSee('data-finance-chart', false)
            ->assertSeeTextInOrder(['Cash balance', 'Accounting period', 'Recent journals', 'Ledger breakdown', 'Cash balance trend']);
        $this->assertSame(['Oct', 'Nov', 'Dec'], array_column($usd->viewData('cashTrend'), 'month'));
        $this->assertSame(['125.00', '-50.00', '-50.00'], array_column($usd->viewData('cashTrend'), 'amount'));
        $bdt = $this->get(route('admin.finance.index', ['currency' => 'BDT', 'range' => '3m']))->assertOk();
        $this->assertSame(['0.00', '0.00', '9000.00'], array_column($bdt->viewData('cashTrend'), 'amount'));
        $fallback = $this->get(route('admin.finance.index', ['currency' => 'invalid', 'range' => 'invalid']))->assertOk();
        $this->assertSame('USD', $fallback->viewData('currency'));
        $this->assertCount(12, $fallback->viewData('cashTrend'));

        $finance->postBalancedJournal($owner, [
            'entry_date' => '2026-12-15', 'description' => 'Same-day cash', 'original_currency' => 'USD',
            'lines' => [
                ['account_code' => '1000', 'debit' => '75', 'credit' => '0'],
                ['account_code' => '4000', 'debit' => '0', 'credit' => '75'],
            ],
        ]);

        $day = $this->get(route('admin.finance.index', ['range' => '1d']))->assertOk();
        $this->assertSame(['Opening', 'Dec 15'], array_column($day->viewData('cashTrend'), 'month'));
        $this->assertSame(['-50.00', '25.00'], array_column($day->viewData('cashTrend'), 'amount'));
        $week = $this->get(route('admin.finance.index', ['range' => '1w']))->assertOk();
        $this->assertSame(['-50.00', '-50.00', '-50.00', '-50.00', '-50.00', '-50.00', '25.00'], array_column($week->viewData('cashTrend'), 'amount'));
        $month = $this->get(route('admin.finance.index', ['range' => '1m']))->assertOk();
        $this->assertCount(30, $month->viewData('cashTrend'));

        $outflow = $this->get(route('admin.finance.index', ['activity' => 'out']))->assertOk()
            ->assertSee('data-cash-direction="out"', false)
            ->assertSeeText('−175.00');
        $this->assertSame(['2026-11-04'], $outflow->viewData('journals')->pluck('entry_date')->all());
        $inflow = $this->get(route('admin.finance.index', ['activity' => 'in']))->assertOk();
        $this->assertContains('2026-12-15', $inflow->viewData('journals')->pluck('entry_date')->all());
        $this->assertNotContains('2026-11-04', $inflow->viewData('journals')->pluck('entry_date')->all());
    }

    public function test_income_and_expense_pies_group_posted_amounts_in_the_selected_currency(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 15)->startOfDay());
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $finance = app(FinanceService::class);
        $url = route('admin.finance.index', ['currency' => 'BDT', 'range' => '1m']);

        $this->actingAsWithMfa($owner)->get($url)->assertOk()
            ->assertSeeText('No posted income yet.')
            ->assertSeeText('No posted expenses yet.');

        foreach ([
            ['2026-01-01', 'BDT', '1000', '4000', '100'],
            ['2026-02-01', 'BDT', '1000', '4000', '200'],
            ['2026-03-01', 'BDT', '1000', '4000', '300'],
            ['2026-04-01', 'BDT', '1000', '4000', '400'],
            ['2026-05-01', 'BDT', '1100', '4000', '500'],
            ['2026-06-01', 'BDT', '1000', '4000', '600'],
            ['2026-07-01', 'BDT', '1000', '4000', '700'],
            ['2026-07-01', 'BDT', '4000', '1000', '30'],
            ['2026-08-01', 'BDT', '5000', '1000', '200'],
            ['2026-09-01', 'BDT', '5000', '1000', '75'],
            ['2026-09-01', 'BDT', '1000', '5000', '25'],
            ['2026-09-01', 'BDT', '1000', '2100', '6500'],
            ['2026-09-01', 'USD', '1000', '4000', '999'],
        ] as [$date, $currency, $debitCode, $creditCode, $amount]) {
            $finance->postBalancedJournal($owner, [
                'entry_date' => $date,
                'original_currency' => $currency,
                'reporting_currency' => $currency,
                'lines' => [
                    ['account_code' => $debitCode, 'debit' => $amount, 'credit' => '0'],
                    ['account_code' => $creditCode, 'debit' => '0', 'credit' => $amount],
                ],
            ]);
        }

        $page = $this->get($url)->assertOk()
            ->assertSee('data-finance-pie="income"', false)
            ->assertSee('data-finance-pie="expenses"', false)
            ->assertSeeTextInOrder(['Other months', 'View all months', 'Jan 2026'])
            ->assertSeeText('2,770.00 BDT')
            ->assertSeeText('250.00 BDT');
        $charts = $page->viewData('incomeAndExpenses');

        $this->assertSame('2800.00', $charts['income']['total']);
        $this->assertSame('30.00', $charts['income']['adjustments']);
        $this->assertSame('275.00', $charts['expenses']['total']);
        $this->assertSame('25.00', $charts['expenses']['adjustments']);
        $this->assertSame(['2026-08' => '200.00', '2026-09' => '75.00'], $charts['expenses']['months']);
    }

    public function test_finance_input_destinations_connect_to_the_existing_ledger_workflows(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $journalPage = route('admin.finance.section', 'journals');
        $expensePage = route('admin.finance.section', 'expenses');
        $bankPage = route('admin.finance.section', 'bank');
        $reportPage = route('admin.finance.section', 'reports');

        $this->actingAsWithMfa($editor)->get($bankPage)->assertForbidden();
        $overview = $this->actingAsWithMfa($owner)->get(route('admin.finance.index'))->assertOk()
            ->assertDontSee('aria-label="Billing sections"', false)
            ->assertSee('data-billing-entry-choice', false)
            ->assertSeeText('Pending invoices')
            ->assertSeeText('What would you like to record?')
            ->assertSee($expensePage.'#finance-expense-entry', false)
            ->assertSee($reportPage, false);
        $this->assertSame(1, preg_match_all('/\bdata-billing-entry(?=[\s>])/', $overview->getContent()));
        $this->get($journalPage)->assertOk()->assertSeeText('Cash & Bank');
        $this->from($journalPage)->post(route('admin.finance.journals.store'), [
            'entry_date' => now()->toDateString(),
            'description' => 'Studio deposit',
            'lines' => [
                ['account_code' => '1000', 'debit' => 250, 'credit' => 0],
                ['account_code' => '4000', 'debit' => 0, 'credit' => 250],
            ],
        ])->assertRedirect($journalPage)->assertSessionHasNoErrors();
        $this->get($journalPage)->assertOk()->assertSeeText('Studio deposit');

        $this->from($expensePage)->post(route('admin.finance.expenses.store'), [
            'vendor_name' => 'Studio supplier', 'category_kind' => 'expense', 'incurred_date' => now()->toDateString(),
            'amount' => 50, 'currency' => 'USD', 'description' => 'Studio supplies',
        ])->assertRedirect($expensePage)->assertSessionHasNoErrors();
        $this->get($expensePage)->assertOk()->assertSeeText('Studio supplier');
        $this->get(route('admin.finance.section', 'pending'))->assertOk()
            ->assertSeeText('Expense approvals')
            ->assertSeeText('Studio supplier')
            ->assertSeeText('Outstanding invoices')
            ->assertSeeText('Unmatched bank transactions');
        $this->get(route('admin.finance.section', 'periods'))->assertOk()->assertSeeText(now()->format('Y-m'));

        $this->from($bankPage)->post(route('admin.finance.bank-imports.store'), [
            'bank_account_name' => 'Studio bank', 'currency' => 'USD', 'opening_balance' => 0, 'closing_balance' => 250,
            'rows' => [
                ['tx_date' => now()->toDateString(), 'description' => 'Studio statement deposit', 'amount' => 250],
            ],
        ])->assertRedirect($bankPage)->assertSessionHasNoErrors();
        $this->get($bankPage)->assertOk()->assertSeeText('Studio statement deposit')->assertSeeText('Unmatched');
        $this->get($reportPage)->assertOk()->assertSeeText('250.00')->assertSeeText('Download report');
    }

    public function test_posted_income_filters_use_the_signed_journal_total_and_follow_pagination(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $finance = app(FinanceService::class);
        $post = fn (string $description, string $date, string $currency, array $lines) => $finance->postBalancedJournal($owner, [
            'description' => $description, 'entry_date' => $date, 'original_currency' => $currency, 'lines' => $lines,
        ]);
        $income = [
            ['account_code' => '1000', 'debit' => '100.25'],
            ['account_code' => '4000', 'credit' => '70.10'],
            ['account_code' => '4000', 'credit' => '30.15'],
        ];
        for ($index = 1; $index <= 16; $index++) {
            $post('Retainer 100% invoice '.$index, '2026-11-15', 'USD', $income);
        }
        $post('Retainer 100X invoice', '2026-11-15', 'USD', $income);
        $post('Retainer 100% prior month', '2026-10-31', 'USD', $income);
        $post('Retainer 100% foreign currency', '2026-11-15', 'BDT', $income);
        $foreign = $post('Retainer 100% another workspace', '2026-11-15', 'USD', $income);
        $otherWorkspace = Workspace::create(['slug' => 'other-ledger', 'name' => 'Other ledger']);
        DB::table('finance_journals')->where('id', $foreign->id)->update(['workspace_id' => $otherWorkspace->id]);
        $adjustment = $post('Retainer 100% refund', '2026-11-15', 'USD', [
            ['account_code' => '1000', 'credit' => '100.25'],
            ['account_code' => '4000', 'debit' => '100.25'],
        ]);

        $scope = ['section' => 'income', 'q' => 'retainer 100%', 'currency' => 'USD', 'from' => '2026-11-15',
            'to' => '2026-11-15', 'min_amount' => '100.25', 'max_amount' => '100.25'];
        $page = $this->actingAsWithMfa($owner)->get(route('admin.finance.section', $scope))->assertOk()
            ->assertSeeText('Advanced filters')
            ->assertDontSeeText('Retainer 100X invoice')
            ->assertDontSeeText('Retainer 100% another workspace')
            ->assertDontSeeText('Retainer 100% refund');
        $results = $page->viewData('postedActivity');
        $this->assertCount(15, $results);
        $this->assertStringContainsString('q=retainer%20100%25', $results->nextPageUrl());
        $this->assertStringContainsString('max_amount=100.25', $results->nextPageUrl());
        $secondPage = $this->get($results->nextPageUrl())->assertOk()->viewData('postedActivity');
        $this->assertCount(1, $secondPage);
        $this->assertFalse($secondPage->hasMorePages());

        $referenceSearch = $this->get(route('admin.finance.section', ['section' => 'income', 'q' => strtolower($adjustment->journal_number), 'max_amount' => '0']))
            ->assertOk()->viewData('postedActivity');
        $this->assertSame([$adjustment->id], $referenceSearch->pluck('id')->all());
    }

    public function test_expense_filters_keep_the_queue_and_posted_ledger_independent(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $finance = app(FinanceService::class);
        $data = ['incurred_date' => '2026-11-15', 'amount' => '32.50', 'vendor_name' => 'Station Studio'];
        $submitted = $finance->createExpense($owner, ['description' => 'Proof bundle', 'currency' => 'EUR', 'receipt_reference' => 'REF-A07'] + $data);
        $posted = $finance->createExpense($owner, ['description' => 'Edition proofs', 'receipt_reference' => 'REF-P09'] + $data);
        $finance->approveAndPostExpense($owner, $posted->id);
        $excluded = $finance->createExpense($owner, ['description' => 'Proof bundle', 'currency' => 'EUR', 'receipt_reference' => 'REF-A07'] + $data);
        $otherWorkspace = Workspace::create(['slug' => 'other-expenses', 'name' => 'Other expenses']);
        DB::table('finance_expenses')->where('id', $excluded->id)->update(['workspace_id' => $otherWorkspace->id]);

        $url = route('admin.finance.section', ['section' => 'expenses', 'q' => 'ref-p09', 'queue_q' => 'ref-a07',
            'queue_currency' => 'EUR', 'queue_status' => 'submitted', 'queue_category' => 'expense',
            'queue_to' => '2026-11-15', 'queue_max_amount' => '32.50']);
        $page = $this->actingAsWithMfa($owner)->get($url)->assertOk()
            ->assertSee('aria-label="Approve expense '.$submitted->expense_number.'"', false)
            ->assertSee(route('admin.finance.section', ['section' => 'expenses', 'q' => 'ref-p09']).'#finance-expense-queue')
            ->assertDontSeeText($excluded->expense_number);
        $this->assertSame([$submitted->id], $page->viewData('expenses')->pluck('id')->all());
        $this->assertCount(1, $page->viewData('postedActivity'));
        $this->assertStringContainsString($posted->expense_number, $page->viewData('postedActivity')->first()->description);
        $this->assertSame('USD', $page->viewData('currency'));

        $this->get(route('admin.finance.section', ['section' => 'expenses', 'queue_q' => 'missing']))->assertOk()
            ->assertSeeText('No expenses match these filters.');
    }

    public function test_finance_list_filters_reject_invalid_ranges_and_display_the_errors(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($owner)->getJson(route('admin.finance.section', ['section' => 'income',
            'from' => '2026-11-15', 'to' => '2026-11-14', 'min_amount' => '100', 'max_amount' => '50']))
            ->assertUnprocessable()->assertJsonValidationErrors(['to', 'max_amount']);
        $url = route('admin.finance.section', 'expenses');
        $this->get(route('admin.finance.section', ['section' => 'expenses', 'queue_status' => 'invalid', 'queue_q' => ['proof']]))
            ->assertRedirect($url)->assertSessionHasErrors(['queue_status' => 'The selected approval status is invalid.', 'queue_q']);
    }

    public function test_financial_report_reconciles_the_selected_period_and_currency_and_downloads_as_pdf(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $finance = app(FinanceService::class);
        foreach ([
            ['2026-01-10', 'BDT', '1000', '4000', '250.00'],
            ['2026-02-01', 'BDT', '1000', '4000', '100.00'],
            ['2026-02-04', 'BDT', '1100', '4000', '80.00'],
            ['2026-02-05', 'BDT', '1200', '1000', '40.00'],
            ['2026-02-10', 'BDT', '5000', '1000', '20.00'],
            ['2026-02-16', 'BDT', '3000', '1000', '10.00'],
            ['2026-02-28', 'BDT', '1000', '2100', '60.00'],
            ['2026-02-28', 'USD', '1000', '4000', '990.00'],
            ['2026-03-01', 'BDT', '1000', '4000', '810.00'],
        ] as [$date, $currency, $debit, $credit, $amount]) {
            $finance->postBalancedJournal($owner, [
                'entry_date' => $date,
                'original_currency' => $currency,
                'reporting_currency' => $currency,
                'lines' => [
                    ['account_code' => $debit, 'debit' => $amount, 'credit' => '0'],
                    ['account_code' => $credit, 'debit' => '0', 'credit' => $amount],
                ],
            ]);
        }

        $scope = ['currency' => 'BDT', 'from' => '2026-02-01', 'to' => '2026-02-28'];
        $reportUrl = route('admin.finance.section', ['section' => 'reports', ...$scope]);
        $pdfUrl = route('admin.finance.reports.pdf', $scope);
        $report = $this->actingAsWithMfa($owner)->get($reportUrl)->assertOk()
            ->assertSeeTextInOrder(['Profit and loss', 'Balance sheet', 'Cash flow', 'Changes in equity', 'Trial balance'])
            ->assertSee($pdfUrl)
            ->viewData('report');
        $this->assertSame([['Net income', '160.00'], ['Closing cash', '340.00'], ['Total assets', '460.00']], $report['metrics']);

        $statements = collect($report['statements'])->keyBy('title');
        $balances = array_column(array_column($statements['Balance sheet']['rows'], 'cells'), 1, 0);
        $this->assertSame('460.00', $balances['Total liabilities and equity']);
        $this->assertSame('0.00', $balances['Balance sheet difference']);
        $trial = $statements['Trial balance']['rows'];
        $this->assertSame(['Ledger totals', '310.00', '310.00', '490.00', '490.00'], end($trial)['cells']);

        $pdf = $this->get($pdfUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="famewoven-financial-report-BDT-2026-02-01-to-2026-02-28.pdf"');
        $this->assertStringStartsWith('%PDF-1.4', $pdf->getContent());
        $this->assertStringContainsString('(Trial balance)', $pdf->getContent());
        $this->getJson(route('admin.finance.reports.pdf', ['from' => '2026-02-28', 'to' => '2026-02-01']))
            ->assertUnprocessable()->assertJsonValidationErrors('to');
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $this->actingAsWithMfa($editor)->get($pdfUrl)->assertForbidden();
    }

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

    public function test_expense_creation_as_paid_posts_its_amount_to_the_ledger(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($admin)->post(route('admin.finance.expenses.store'), [
            'vendor_name' => 'Studio supplier', 'category_kind' => 'expense', 'incurred_date' => now()->toDateString(),
            'currency' => 'EUR', 'amount' => '500.00', 'description' => 'Studio supplies', 'payment_state' => 'paid',
            'register_entry_type' => 'expense',
        ])->assertRedirect(route('admin.invoices.index', ['view' => 'register', 'entry_type' => 'expense', 'payment' => 'all']))
            ->assertSessionHasNoErrors();

        $expense = DB::table('finance_expenses')->sole();
        $this->assertDatabaseHas('finance_expenses', [
            'id' => $expense->id, 'status' => 'posted', 'amount' => '500.00', 'approved_by' => $admin->id,
            'sole_owner_override' => false,
        ]);
        $this->assertDatabaseHas('finance_journals', [
            'id' => $expense->posted_journal_id, 'source_type' => 'expense', 'source_id' => $expense->id,
            'original_currency' => 'EUR', 'reporting_currency' => 'EUR',
        ]);
        $this->assertDatabaseHas('finance_journal_lines', ['journal_id' => $expense->posted_journal_id, 'debit_amount' => '500.00']);
        $this->assertDatabaseHas('finance_journal_lines', ['journal_id' => $expense->posted_journal_id, 'credit_amount' => '500.00']);
    }

    public function test_expense_creation_as_paid_preserves_independent_approval_above_threshold(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active', 'is_designated_owner' => true]);
        $anotherAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $from = route('admin.finance.section', 'expenses');
        $this->actingAsWithMfa($owner)->from($from)->post(route('admin.finance.expenses.store'), [
            'vendor_name' => 'Studio supplier', 'category_kind' => 'asset', 'incurred_date' => now()->toDateString(),
            'currency' => 'USD', 'amount' => '500.01', 'description' => 'Equipment', 'payment_state' => 'paid',
        ])->assertRedirect($from)->assertSessionHas('status', 'Expense submitted. A second approver is required before it can be posted as paid.');

        $expense = DB::table('finance_expenses')->sole();
        $this->assertDatabaseHas('finance_expenses', [
            'id' => $expense->id, 'status' => 'submitted', 'requires_dual_approval' => true, 'approved_by' => null,
        ]);
        $this->assertDatabaseCount('finance_journals', 0);
        $this->actingAsWithMfa($anotherAdmin)->post(route('admin.finance.expenses.approve', $expense->id))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('finance_expenses', ['id' => $expense->id, 'status' => 'posted', 'approved_by' => $anotherAdmin->id]);
    }

    public function test_expense_creation_as_paid_returns_to_the_editor_when_the_period_is_locked(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        app(FinanceService::class)->closePeriod($admin, now()->format('Y-m'));
        $editorUrl = route('admin.invoices.create', ['entry_type' => 'expense']);
        $this->actingAsWithMfa($admin)->post(route('admin.finance.expenses.store'), [
            'vendor_name' => 'Studio supplier', 'category_kind' => 'expense', 'incurred_date' => now()->toDateString(),
            'currency' => 'USD', 'amount' => '25.13', 'description' => 'Studio supplies', 'payment_state' => 'paid',
            'register_entry_type' => 'expense',
        ])->assertRedirect($editorUrl)->assertSessionHasErrors('payment_state')->assertSessionHasInput('payment_state', 'paid');

        $this->assertDatabaseCount('finance_expenses', 0);
        $this->assertDatabaseCount('finance_journals', 0);
    }

    public function test_expense_creation_as_paid_validates_the_amount_before_posting(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($admin)->post(route('admin.finance.expenses.store'), [
            'vendor_name' => 'Studio supplier', 'category_kind' => 'expense', 'incurred_date' => now()->toDateString(),
            'currency' => 'USD', 'amount' => '0.001', 'description' => 'Studio supplies', 'payment_state' => 'paid',
            'register_entry_type' => 'expense',
        ])->assertRedirect(route('admin.invoices.create', ['entry_type' => 'expense']))
            ->assertSessionHasErrors('amount')->assertSessionHasInput('amount', '0.001');

        $this->assertDatabaseCount('finance_expenses', 0);
        $this->assertDatabaseCount('finance_journals', 0);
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
