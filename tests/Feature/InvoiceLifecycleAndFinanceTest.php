<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Jobs\GenerateIssuedInvoicePdf;
use App\Models\User;
use App\Models\Workspace;
use App\Services\FinanceService;
use App\Services\GeneralSettingsService;
use App\Services\InvoiceLifecycleService;
use App\Support\InvoiceDrafts;
use App\Support\InvoicePdfGenerator;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class InvoiceLifecycleAndFinanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function approvePolicy(string $key, string $currency, int $scale, string $taxMode, ?string $taxRate, string $recognition = 'earned'): void
    {
        DB::table('invoice_calculation_policies')->insert([
            'workspace_id' => Workspace::defaultId(),
            'policy_key' => $key,
            'label' => "Approved {$currency} Policy",
            'approval_reference' => "GOV-{$key}",
            'currency' => $currency,
            'currency_scale' => $scale,
            'method' => 'round_lines_discount_then_invoice_tax',
            'money_rounding' => 'HalfUp',
            'tax_rounding' => 'HalfUp',
            'tax_mode' => $taxMode,
            'tax_rate' => $taxRate,
            'revenue_recognition' => $recognition,
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeSavedDraft(User $actor, string $currency, string $policyKey, array $items, string $customerAddress = '500 Original Way, Boston MA'): string
    {
        $wsId = Workspace::defaultId();
        $draftId = InvoiceDrafts::create($wsId, $actor->id, (string) Str::uuid());
        InvoiceDrafts::save($wsId, $actor->id, $draftId, (string) Str::uuid(), 1, [
            'customer_name' => 'Vertex Media Group',
            'customer_billing_address' => $customerAddress,
            'customer_billing_email' => 'ap@vertex.test',
            'project_reference' => 'PRJ-2026-ALPHA',
            'currency' => $currency,
            'layout' => 'standard',
            'issue_date' => '2026-12-01',
            'due_date' => '2026-12-15',
            'terms' => 'Net 14 frozen terms',
            'notes' => 'Original note',
            'calculation_policy' => $policyKey,
            'items' => $items,
        ], hash('sha256', Str::uuid()->toString()));

        return $draftId;
    }

    public function test_idempotent_issue_deferred_revenue_zero_decimal_policy_and_no_auto_email(): void
    {
        Mail::fake();
        Notification::fake();
        Queue::fake();

        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->approvePolicy('usd-deferred-10', 'USD', 2, 'exclusive', '10', 'deferred');
        $this->approvePolicy('jpy-zero-none', 'JPY', 0, 'none', null, 'earned');

        $draftId = $this->makeSavedDraft($admin, 'USD', 'usd-deferred-10', [
            ['id' => (string) Str::uuid(), 'description' => 'Retainer Production', 'quantity' => '2', 'unit_price' => '100.00', 'unit' => 'months'],
        ]);

        $issueId = (string) Str::uuid();
        $this->actingAsWithMfa($admin);

        // Issue same draft twice with identical issue_id
        $first = $this->postJson(route('admin.invoice-drafts.issue', $draftId), ['issue_id' => $issueId])->assertStatus(201)->json('invoice');
        $second = $this->postJson(route('admin.invoice-drafts.issue', $draftId), ['issue_id' => $issueId])->assertStatus(201)->json('invoice');

        $this->assertSame($first['id'], $second['id']);
        $this->assertSame($first['invoice_number'], $second['invoice_number']);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('finance_ledger_events', 1);
        $this->assertDatabaseHas('finance_ledger_events', [
            'invoice_id' => $first['id'],
            'debit_account' => 'accounts_receivable',
            'credit_account' => 'deferred_revenue',
            'amount' => '220.00',
            'revenue_recognition' => 'deferred',
        ]);
        $this->assertSame('ready', $first['pdf_status']);

        // Zero-decimal JPY draft issue
        $jpyDraft = $this->makeSavedDraft($admin, 'JPY', 'jpy-zero-none', [
            ['id' => (string) Str::uuid(), 'description' => 'License JPY', 'quantity' => '1', 'unit_price' => '1499', 'unit' => ''],
        ]);
        $jpyRes = $this->postJson(route('admin.invoice-drafts.issue', $jpyDraft), ['issue_id' => (string) Str::uuid()])->assertStatus(201)->json('invoice');
        $this->assertEquals(1499, (float) $jpyRes['total']);

        // No automatic emails or notifications sent on issue/PDF
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_queued_invoice_pdf_returns_pending_and_ignores_worker_replay(): void
    {
        config(['invoices.queue_pdf_generation' => true, 'queue.default' => 'database']);
        Queue::fake();
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->approvePolicy('usd-queued', 'USD', 2, 'none', null);
        $draft = $this->makeSavedDraft($admin, 'USD', 'usd-queued', [
            ['id' => (string) Str::uuid(), 'description' => 'Production', 'quantity' => '1', 'unit_price' => '20.00', 'unit' => ''],
        ]);

        $invoice = $this->actingAsWithMfa($admin)->postJson(route('admin.invoice-drafts.issue', $draft), [
            'issue_id' => (string) Str::uuid(),
        ])->assertCreated()->assertJsonPath('invoice.pdf_status', 'pending')->json('invoice');

        $job = Queue::pushed(GenerateIssuedInvoicePdf::class)->sole();
        $this->assertSame($invoice['id'], $job->invoiceId);
        $this->assertTrue($job->afterCommit);
        $job->handle(app(InvoiceLifecycleService::class));
        $job->handle(app(InvoiceLifecycleService::class));

        $this->assertDatabaseHas('invoices', ['id' => $invoice['id'], 'pdf_status' => 'ready']);
        $this->assertSame(1, DB::table('activity_logs')->where('event', 'invoice.pdf.ready')->count());
        $this->assertDatabaseCount('finance_ledger_events', 1);
    }

    public function test_pdf_failure_retains_invoice_and_retry_keeps_original_frozen_snapshot(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->approvePolicy('usd-std', 'USD', 2, 'none', null, 'earned');

        app(GeneralSettingsService::class)->applyUpdate($admin, [
            'org_address' => '100 Frozen Seller Plaza, Austin TX',
        ], [], [], 'Seller baseline', true);

        $draftId = $this->makeSavedDraft($admin, 'USD', 'usd-std', [
            ['id' => (string) Str::uuid(), 'description' => 'Consulting engagement', 'quantity' => '1', 'unit_price' => '500.00', 'unit' => ''],
        ], '500 Original Customer Ave');

        $this->actingAsWithMfa($admin);
        $issued = $this->postJson(route('admin.invoice-drafts.issue', $draftId), [
            'issue_id' => (string) Str::uuid(),
            'simulate_pdf_failure' => true,
        ])->assertStatus(201)->json('invoice');

        $this->assertSame('failed', $issued['pdf_status']);
        $this->assertDatabaseCount('invoices', 1);

        // Mutate General Settings org_address AFTER invoice issuance
        app(GeneralSettingsService::class)->applyUpdate($admin, [
            'org_address' => '999 Future Moved Blvd, Miami FL',
        ], [], [], 'Office move', true);

        // Retry PDF recovery -> succeeds without creating a second invoice
        $retried = $this->postJson(route('admin.invoices.pdf.retry', $issued['id']))
            ->assertOk()
            ->json('invoice');
        $this->assertSame('ready', $retried['pdf_status']);
        $this->assertDatabaseCount('invoices', 1);

        // Download PDF and inspect snapshot content inside binary stream
        $download = $this->get(route('admin.invoices.pdf', $issued['id']))->assertOk();
        $pdfBytes = file_get_contents($download->getFile()->getPathname());
        $this->assertStringStartsWith('%PDF-1.4', $pdfBytes);
        $this->assertStringContainsString('100 Frozen Seller Plaza', $pdfBytes);
        $this->assertStringContainsString('500 Original Customer Ave', $pdfBytes);
        $this->assertStringNotContainsString('999 Future Moved Blvd', $pdfBytes);

        // Multi-page rendering check for 50 items
        $manyItems = [];
        for ($i = 1; $i <= 50; $i++) {
            $manyItems[] = ['description' => "Deliverable #{$i} with extended description text", 'quantity' => '1', 'unit_price' => '10.00', 'unit' => 'ea', 'amount' => '10.00'];
        }
        $multiPdf = InvoicePdfGenerator::render([
            'invoice_number' => 'INV-MULTI-01',
            'status' => 'issued',
            'client_name' => 'Bulk Corp',
            'items' => $manyItems,
            'total' => '500.00',
            'currency' => 'USD',
        ]);
        $this->assertStringContainsString('Page 1 of ', $multiPdf);
        $this->assertStringContainsString('Page 2 of ', $multiPdf);
    }

    public function test_invoice_sheet_saves_appearance_and_number_and_issues_the_reviewed_revision(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->approvePolicy('sheet-usd', 'USD', 2, 'none', null);
        $items = [['id' => (string) Str::uuid(), 'description' => 'Creative production', 'quantity' => '2', 'unit_price' => '75.00']];
        $id = $this->makeSavedDraft($admin, 'USD', 'sheet-usd', $items);
        $this->actingAsWithMfa($admin);

        $editor = $this->get(route('admin.invoice-drafts.edit', $id))->assertOk()
            ->assertSeeText('Light mode')->assertSeeText('Dark mode')->assertSeeText('Create invoice');
        $suggested = $editor->viewData('suggestedInvoiceNumber');
        $this->assertMatchesRegularExpression('/^INV-\d{4}-\d+$/', $suggested);
        $editor->assertSee($suggested)->assertSee('data-invoice-theme="light"', false);
        $draft = array_replace($editor->viewData('draft')->document, [
            'invoice_number' => 'fw-edited-01',
            'invoice_theme' => 'dark',
            'payment_platform' => 'Example payment platform',
            'prepared_by' => 'Example preparer',
        ]);
        $this->patchJson(route('admin.invoice-drafts.autosave', $id), [
            'base_revision' => 2, 'save_id' => (string) Str::uuid(), 'draft' => $draft,
        ], ['X-Invoice-Sheet' => '1'])->assertOk()->assertJsonPath('calculation.total', '150.00');
        $this->get(route('admin.invoice-drafts.preview', $id))->assertOk()
            ->assertSee('data-invoice-theme="dark"', false)->assertSeeText('FW-EDITED-01')->assertSeeText('Example payment platform');
        $this->assertDatabaseCount('invoices', 0);

        $issue = route('admin.invoice-drafts.issue', $id);
        $this->postJson($issue, ['issue_id' => (string) Str::uuid(), 'draft_revision' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('draft_revision');
        $issued = $this->postJson($issue, ['issue_id' => (string) Str::uuid(), 'draft_revision' => 3])
            ->assertCreated()->assertJsonPath('invoice.invoice_number', 'FW-EDITED-01')
            ->assertJsonPath('invoice.pdf_status', 'ready')->json('invoice');
        $this->get(route('admin.invoices.show', $issued['id']))->assertOk()
            ->assertSee('data-invoice-theme="dark"', false)->assertSeeText('Creative production');
        $pdf = $this->get(route('admin.invoices.pdf', $issued['id']))->assertOk();
        $pdfBytes = file_get_contents($pdf->getFile()->getPathname());
        $this->assertStringContainsString('0.063 0.082 0.063 rg', $pdfBytes);
        $this->assertStringContainsString('Example payment platform', $pdfBytes);

        $secondId = $this->makeSavedDraft($admin, 'USD', 'sheet-usd', $items);
        $this->patchJson(route('admin.invoice-drafts.autosave', $secondId), [
            'base_revision' => 2, 'save_id' => (string) Str::uuid(), 'draft' => $draft,
        ])->assertOk();
        $this->postJson(route('admin.invoice-drafts.issue', $secondId), ['issue_id' => (string) Str::uuid(), 'draft_revision' => 3])
            ->assertUnprocessable()->assertJsonValidationErrors('invoice_number');
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_payments_reversals_credits_write_offs_and_void_guards(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->approvePolicy('usd-pay', 'USD', 2, 'none', null, 'earned');
        $draftId = $this->makeSavedDraft($admin, 'USD', 'usd-pay', [
            ['id' => (string) Str::uuid(), 'description' => 'Service fee', 'quantity' => '1', 'unit_price' => '100.00', 'unit' => ''],
        ]);

        $this->actingAsWithMfa($admin);
        $inv = $this->postJson(route('admin.invoice-drafts.issue', $draftId), ['issue_id' => (string) Str::uuid()])->assertStatus(201)->json('invoice');

        // 1. Pending transfer does NOT reduce balance until confirmed
        $pending = $this->postJson(route('admin.invoices.payments.store', $inv['id']), [
            'amount' => '40.00',
            'currency' => 'USD',
            'payment_method' => 'wire',
            'confirmed' => false,
            'reference_number' => 'WIRE-100',
        ])->assertStatus(201)->json('payment');
        $this->assertEquals(100.00, (float) DB::table('invoices')->where('id', $inv['id'])->value('balance_due'));

        // Void blocked while pending payment exists (409)
        $this->postJson(route('admin.invoices.void', $inv['id']), ['reason' => 'Cancel check'])->assertStatus(409);

        // Confirm pending payment -> balance drops to 60.00
        $this->postJson(route('admin.invoices.payments.confirm', [$inv['id'], $pending['id']]))->assertOk();
        $this->assertEquals(60.00, (float) DB::table('invoices')->where('id', $inv['id'])->value('balance_due'));

        // Duplicate external provider tx rejected
        $this->postJson(route('admin.invoices.payments.store', $inv['id']), [
            'amount' => '10.00', 'currency' => 'USD', 'payment_method' => 'stripe', 'source' => 'stripe',
            'provider_account_id' => 'acct_1', 'source_transaction_id' => 'ch_dup_1',
        ])->assertStatus(201);
        $this->postJson(route('admin.invoices.payments.store', $inv['id']), [
            'amount' => '10.00', 'currency' => 'USD', 'payment_method' => 'stripe', 'source' => 'stripe',
            'provider_account_id' => 'acct_1', 'source_transaction_id' => 'ch_dup_1',
        ])->assertStatus(422);

        // Reverse that second payment cleanly
        $secondPay = DB::table('invoice_payments')->where('source_transaction_id', 'ch_dup_1')->first();
        $this->postJson(route('admin.invoices.payments.reverse', [$inv['id'], $secondPay->id]), ['reason' => 'Wrong invoice'])->assertOk();
        $this->assertEquals(60.00, (float) DB::table('invoices')->where('id', $inv['id'])->value('balance_due'));

        // Issue partial credit note ($25.00) -> balance drops to 35.00, not treated as cash received
        $this->postJson(route('admin.invoices.credits.store', $inv['id']), [
            'amount' => '25.00',
            'reason' => 'SLA service credit',
        ])->assertStatus(201);
        $row = DB::table('invoices')->where('id', $inv['id'])->first();
        $this->assertEquals(40.00, (float) $row->paid_amount);
        $this->assertEquals(25.00, (float) $row->credit_applied_amount);
        $this->assertEquals(35.00, (float) $row->balance_due);

        // Partial void prevented
        $this->postJson(route('admin.invoices.void', $inv['id']), ['reason' => 'Cannot void paid/credited'])->assertStatus(409);

        // Write off remaining $35.00 -> preserves balance history and prevents direct payment shortcut
        $this->postJson(route('admin.invoices.write-off', $inv['id']), ['reason' => 'Uncollectible remainder'])->assertOk();
        $this->postJson(route('admin.invoices.payments.store', $inv['id']), [
            'amount' => '35.00', 'currency' => 'USD', 'payment_method' => 'cash',
        ])->assertStatus(422);

        // Clean unpaid invoice CAN be voided cleanly
        $cleanDraft = $this->makeSavedDraft($admin, 'USD', 'usd-pay', [
            ['id' => (string) Str::uuid(), 'description' => 'Clean void test', 'quantity' => '1', 'unit_price' => '50.00', 'unit' => ''],
        ]);
        $cleanInv = $this->postJson(route('admin.invoice-drafts.issue', $cleanDraft), ['issue_id' => (string) Str::uuid()])->assertStatus(201)->json('invoice');
        $this->postJson(route('admin.invoices.void', $cleanInv['id']), ['reason' => 'Issued in error'])->assertOk();
        $this->assertSame('voided', DB::table('invoices')->where('id', $cleanInv['id'])->value('status'));
    }

    public function test_paid_issuance_records_the_calculated_total_and_posts_it_once(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($admin);
        $this->approvePolicy('paid-eur-tax', 'EUR', 2, 'exclusive', '12.5');
        $draft = $this->makeSavedDraft($admin, 'EUR', 'paid-eur-tax', [
            ['id' => (string) Str::uuid(), 'description' => 'Production', 'quantity' => '2', 'unit_price' => '24.14', 'unit' => ''],
        ]);
        $url = route('admin.invoice-drafts.issue', $draft);
        $payload = ['issue_id' => (string) Str::uuid(), 'payment_state' => 'paid'];

        $invoice = $this->postJson($url, $payload + ['amount' => '2.00', 'currency' => 'USD'])
            ->assertCreated()->assertJsonPath('invoice.status', 'paid')->json('invoice');
        $this->assertDatabaseHas('invoices', [
            'id' => $invoice['id'], 'total' => '54.32', 'paid_amount' => '54.32', 'balance_due' => '0.00',
        ]);
        $payment = DB::table('invoice_payments')->where('invoice_id', $invoice['id'])->sole();
        $this->assertNotNull($payment->confirmed_at);
        $this->assertDatabaseHas('invoice_payments', [
            'id' => $payment->id, 'currency' => 'EUR', 'amount' => '54.32', 'recorded_by' => $admin->id,
        ]);
        $event = DB::table('finance_ledger_events')->where('payment_id', $payment->id)->where('event_type', 'payment')->sole();
        $this->assertDatabaseHas('finance_journals', ['idempotency_key' => "fle:{$event->id}", 'original_currency' => 'EUR']);

        $this->postJson($url, $payload)->assertCreated()->assertJsonPath('invoice.id', $invoice['id']);
        $this->assertDatabaseCount('invoice_payments', 1);
        $this->assertDatabaseCount('finance_ledger_events', 2);
        $this->assertDatabaseCount('finance_journals', 2);
    }

    public function test_paid_issuance_leaves_the_draft_available_when_posting_fails(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($admin);
        $this->approvePolicy('paid-closed', 'USD', 2, 'none', null);
        $draft = $this->makeSavedDraft($admin, 'USD', 'paid-closed', [
            ['id' => (string) Str::uuid(), 'description' => 'Production', 'quantity' => '1', 'unit_price' => '20.00', 'unit' => ''],
        ]);
        app(FinanceService::class)->closePeriod($admin, now()->format('Y-m'));
        $url = route('admin.invoice-drafts.issue', $draft);
        $issueId = (string) Str::uuid();

        $this->postJson($url, ['issue_id' => $issueId, 'payment_state' => 'paid'])->assertConflict();
        $this->from(url('/'))->post($url, ['issue_id' => $issueId, 'payment_state' => 'paid'])
            ->assertRedirect(route('admin.invoice-drafts.edit', $draft))
            ->assertSessionHasErrors('payment_state')->assertSessionHasInput('payment_state', 'paid');
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoice_payments', 0);
        $this->assertDatabaseCount('finance_ledger_events', 0);
        $this->assertDatabaseCount('finance_journals', 0);

        $pending = $this->postJson($url, ['issue_id' => $issueId, 'payment_state' => 'pending'])
            ->assertCreated()->assertJsonPath('invoice.status', 'issued')->json('invoice');
        $this->postJson($url, ['issue_id' => $issueId, 'payment_state' => 'paid'])
            ->assertCreated()->assertJsonPath('invoice.id', $pending['id'])->assertJsonPath('invoice.status', 'issued');
        $this->assertDatabaseCount('invoice_payments', 0);
    }

    public function test_paid_issuance_requires_a_positive_invoice_total(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($admin);
        $this->approvePolicy('paid-zero', 'USD', 2, 'none', null);
        $draft = $this->makeSavedDraft($admin, 'USD', 'paid-zero', [
            ['id' => (string) Str::uuid(), 'description' => 'Complimentary work', 'quantity' => '1', 'unit_price' => '0.00', 'unit' => ''],
        ]);
        $url = route('admin.invoice-drafts.issue', $draft);
        $issueId = (string) Str::uuid();

        $this->postJson($url, ['issue_id' => $issueId, 'payment_state' => 'paid'])
            ->assertUnprocessable()->assertJsonValidationErrors('payment_state');
        $preview = route('admin.invoice-drafts.preview', $draft);
        $this->from(url('/'))->post($url, ['issue_id' => $issueId, 'payment_state' => 'paid', 'entry_origin' => 'preview'])
            ->assertRedirect($preview)->assertSessionHasErrors('payment_state')->assertSessionHasInput('payment_state', 'paid');
        $this->post($url, ['issue_id' => $issueId, 'payment_state' => 'invalid', 'entry_origin' => 'preview'])
            ->assertRedirect($preview)->assertSessionHasErrors('payment_state');
        $this->assertDatabaseCount('invoices', 0);
        $this->postJson($url, ['issue_id' => $issueId])->assertCreated();
        $this->assertDatabaseCount('invoice_payments', 0);
    }

    public function test_invoice_ledger_sync_skips_zero_total_issuance_and_posted_events(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($admin);
        $this->approvePolicy('invoice-sync', 'USD', 2, 'none', null);
        $issue = function (string $price) use ($admin): int {
            $draft = $this->makeSavedDraft($admin, 'USD', 'invoice-sync', [
                ['id' => (string) Str::uuid(), 'description' => 'Design', 'quantity' => '1', 'unit_price' => $price],
            ]);
            $this->postJson(route('admin.invoice-drafts.issue', $draft), ['issue_id' => (string) Str::uuid()])->assertCreated();

            return (int) DB::table('invoices')->where('draft_id', $draft)->value('id');
        };
        $comped = $issue('0.00');
        $billable = $issue('25.00');
        $service = app(FinanceService::class);
        $this->assertDatabaseHas('finance_ledger_events', ['event_key' => "issue:{$comped}", 'amount' => '0.00']);
        $this->assertSame(1, $service->syncInvoiceLedgerEvents($admin));
        $this->assertDatabaseCount('finance_journals', 1);
        $eventId = DB::table('finance_ledger_events')->where('event_key', "issue:{$billable}")->value('id');
        $this->assertDatabaseHas('finance_journals', ['idempotency_key' => "fle:{$eventId}"]);

        DB::enableQueryLog();
        try {
            $this->assertSame(0, $service->syncInvoiceLedgerEvents($admin));
            $this->assertCount(2, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_complete_payment_records_only_the_verified_remainder_and_posts_it_once(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($admin);
        $invoice = $this->issueInvoiceForCompletion($admin);
        $otherInvoice = $this->issueInvoiceForCompletion($admin, 'eur-other');

        $this->postJson(route('admin.invoices.payments.store', $invoice['id']), [
            'amount' => '33.17', 'currency' => 'EUR', 'payment_method' => 'cash',
        ])->assertCreated();
        $this->postJson(route('admin.invoices.credits.store', $invoice['id']), [
            'amount' => '17.05', 'reason' => 'Contract adjustment',
        ])->assertCreated();

        $url = route('admin.invoices.complete-payment', $invoice['id']);
        $this->postJson($url, ['expected_outstanding' => '100.01'])
            ->assertUnprocessable()->assertJsonValidationErrors('invoice');
        $payment = $this->postJson($url, ['expected_outstanding' => '49.79', 'amount' => '200', 'currency' => 'USD'])
            ->assertOk()->json('payment');
        $this->assertDatabaseHas('invoice_payments', [
            'id' => $payment['id'],
            'recorded_by' => $admin->id,
            'amount' => '49.79',
            'currency' => 'EUR',
            'source' => 'manual',
        ]);
        $this->assertNotNull($payment['confirmed_at']);
        $this->assertDatabaseHas('invoices', [
            'id' => $invoice['id'], 'status' => 'paid', 'paid_amount' => '82.96', 'balance_due' => '0.00',
        ]);

        $event = DB::table('finance_ledger_events')->where('payment_id', $payment['id'])->where('event_type', 'payment')->firstOrFail();
        $journal = DB::table('finance_journals')->where('idempotency_key', "fle:{$event->id}")->firstOrFail();
        $this->assertSame('EUR', $journal->original_currency);
        $this->assertSame('EUR', $journal->reporting_currency);
        $this->assertDatabaseHas('finance_journal_lines', ['journal_id' => $journal->id, 'debit_amount' => '49.79']);
        $this->assertDatabaseHas('finance_journal_lines', ['journal_id' => $journal->id, 'credit_amount' => '49.79']);

        $receivables = DB::table('finance_journal_lines as line')
            ->join('finance_accounts as account', 'account.id', '=', 'line.account_id')
            ->where('account.workspace_id', Workspace::defaultId())
            ->where('account.code', '1100')
            ->get(['line.debit_amount', 'line.credit_amount']);
        $this->assertCount(4, $receivables);
        $receivableBalance = $receivables->reduce(
            static fn (BigDecimal $balance, object $line): BigDecimal => $balance->plus((string) $line->debit_amount)->minus((string) $line->credit_amount),
            BigDecimal::zero()
        );
        $this->assertTrue($receivableBalance->isZero());

        $unrelatedEvent = DB::table('finance_ledger_events')->where('invoice_id', $otherInvoice['id'])->value('id');
        $this->assertDatabaseMissing('finance_journals', ['idempotency_key' => "fle:{$unrelatedEvent}"]);
        $this->postJson($url, ['expected_outstanding' => '49.79'])->assertOk()->assertJson(['payment' => null]);
        $this->assertDatabaseCount('invoice_payments', 2);
        $this->assertDatabaseCount('finance_journals', 4);
        $this->assertSame(1, app(FinanceService::class)->syncInvoiceLedgerEvents($admin));
        $this->assertDatabaseHas('finance_journals', ['idempotency_key' => "fle:{$unrelatedEvent}"]);
        $this->assertSame(0, app(FinanceService::class)->syncInvoiceLedgerEvents($admin));
        $this->assertDatabaseCount('finance_journals', 5);
    }

    public function test_complete_payment_leaves_pending_receipts_and_unverified_legacy_totals_untouched(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($admin);
        $invoice = $this->issueInvoiceForCompletion($admin);
        $url = route('admin.invoices.complete-payment', $invoice['id']);

        $pending = $this->postJson(route('admin.invoices.payments.store', $invoice['id']), [
            'amount' => '28.50', 'currency' => 'EUR', 'payment_method' => 'wire', 'confirmed' => false,
        ])->assertCreated()->json('payment');
        $this->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('invoice');
        $this->assertDatabaseHas('invoice_payments', ['id' => $pending['id'], 'confirmed_at' => null]);

        $this->postJson(route('admin.invoices.payments.reverse', [$invoice['id'], $pending['id']]), [
            'reason' => 'Transfer never received',
        ])->assertOk();
        DB::table('invoices')->where('id', $invoice['id'])->update(['paid_amount' => '15.00']);

        $this->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('invoice');
        $this->assertDatabaseHas('invoices', ['id' => $invoice['id'], 'status' => 'issued', 'paid_amount' => '15.00']);
        $this->assertDatabaseCount('invoice_payments', 1);
        $this->assertDatabaseCount('finance_ledger_events', 1);
        $this->assertDatabaseCount('finance_journals', 0);
    }

    public function test_complete_payment_rolls_back_if_the_accounting_period_is_closed(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->travelTo(now()->startOfMonth()->subDay());
        $this->actingAsWithMfa($admin);
        $invoice = $this->issueInvoiceForCompletion($admin);
        $this->travelBack();
        $this->actingAsWithMfa($admin);
        app(FinanceService::class)->closePeriod($admin, now()->format('Y-m'));

        $this->postJson(route('admin.invoices.complete-payment', $invoice['id']))->assertConflict();
        $this->assertDatabaseHas('invoices', ['id' => $invoice['id'], 'status' => 'issued', 'balance_due' => '100.01']);
        $this->assertDatabaseCount('invoice_payments', 0);
        $this->assertDatabaseCount('finance_ledger_events', 1);
        $this->assertDatabaseCount('finance_journals', 0);
        $this->assertDatabaseMissing('activity_logs', ['event' => 'invoice.payment.recorded']);
    }

    public function test_complete_payment_requires_finance_access_and_an_invoice_in_the_current_workspace(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $this->actingAsWithMfa($admin);
        $invoice = $this->issueInvoiceForCompletion($admin);
        $url = route('admin.invoices.complete-payment', $invoice['id']);

        $this->actingAsWithMfa($editor)->postJson($url)->assertForbidden();

        $otherWorkspace = Workspace::create(['slug' => 'other-company', 'name' => 'Other Company']);
        DB::table('invoices')->where('id', $invoice['id'])->update(['workspace_id' => $otherWorkspace->id]);
        $this->actingAsWithMfa($admin)->postJson($url)->assertNotFound();
        $this->assertDatabaseMissing('invoice_payments', ['invoice_id' => $invoice['id']]);
    }

    public function test_complete_payment_requires_the_original_finance_issuance_event(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($admin);
        $invoice = $this->issueInvoiceForCompletion($admin);
        DB::table('finance_ledger_events')->where('invoice_id', $invoice['id'])->where('event_type', 'issue')->delete();

        $this->postJson(route('admin.invoices.complete-payment', $invoice['id']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['invoice' => 'Review the Finance issuance record before marking this invoice complete.']);
        $this->assertDatabaseHas('invoices', ['id' => $invoice['id'], 'status' => 'issued', 'balance_due' => '100.01']);
        $this->assertDatabaseCount('invoice_payments', 0);
        $this->assertDatabaseCount('finance_journals', 0);
    }

    private function issueInvoiceForCompletion(User $admin, string $policy = 'eur-complete'): array
    {
        $this->approvePolicy($policy, 'EUR', 2, 'none', null);
        $draftId = $this->makeSavedDraft($admin, 'EUR', $policy, [
            ['id' => (string) Str::uuid(), 'description' => 'Completion test', 'quantity' => '1', 'unit_price' => '100.01', 'unit' => ''],
        ]);

        return $this->postJson(route('admin.invoice-drafts.issue', $draftId), ['issue_id' => (string) Str::uuid()])
            ->assertCreated()->json('invoice');
    }

    public function test_delivery_expiry_client_isolation_and_revoked_staff_pdf_denial(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $clientA = User::factory()->create(['role' => 'client', 'status' => 'active']);
        $clientB = User::factory()->create(['role' => 'client', 'status' => 'active']);
        $this->approvePolicy('usd-del', 'USD', 2, 'none', null);

        $draftId = $this->makeSavedDraft($admin, 'USD', 'usd-del', [
            ['id' => (string) Str::uuid(), 'description' => 'Private retainer', 'quantity' => '1', 'unit_price' => '300.00', 'unit' => ''],
        ]);

        $this->actingAsWithMfa($admin);
        $inv = $this->postJson(route('admin.invoice-drafts.issue', $draftId), [
            'issue_id' => (string) Str::uuid(),
            'client_id' => $clientA->id,
        ])->assertStatus(201)->json('invoice');

        // Deliberate delivery generates expiring shared link
        $delivery = $this->postJson(route('admin.invoices.deliver', $inv['id']), [
            'recipient_email' => 'ap@vertex.test',
            'expires_hours' => 2,
        ])->assertStatus(201)->json();

        $this->get($delivery['share_url'])->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee($inv['invoice_number']);

        // Past expiry fails
        $this->travel(3)->hours();
        $this->get($delivery['share_url'])->assertForbidden();

        // Client B cannot download Client A's PDF; Client A can
        $this->actingAsInPortal($clientB, Portal::Client)
            ->get(route('portal.client.invoices.pdf', $inv['id']))
            ->assertNotFound();

        $this->actingAsInPortal($clientA, Portal::Client)
            ->get(route('portal.client.invoices.pdf', $inv['id']))
            ->assertOk();

        // Revoked staff loses PDF access immediately even with an active open session
        $this->actingAsWithMfa($admin);
        $admin->forceFill(['status' => 'suspended'])->save();
        $this->get(route('admin.invoices.pdf', $inv['id']))->assertRedirect(route('admin.login'));
        $revokedJson = $this->getJson(route('admin.invoices.pdf', $inv['id']));
        $this->assertTrue(in_array($revokedJson->status(), [401, 403], true));
    }
}
