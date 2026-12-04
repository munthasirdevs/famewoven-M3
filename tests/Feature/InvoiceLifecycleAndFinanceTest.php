<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Models\User;
use App\Models\Workspace;
use App\Services\GeneralSettingsService;
use App\Services\InvoiceLifecycleService;
use App\Support\InvoiceDrafts;
use App\Support\InvoicePdfGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class InvoiceLifecycleAndFinanceTest extends TestCase
{
    use RefreshDatabase;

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

        $this->get($delivery['share_url'])->assertOk()->assertSee($inv['invoice_number']);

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
