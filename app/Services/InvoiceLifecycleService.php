<?php

namespace App\Services;

use App\Models\User;
use App\Models\Workspace;
use App\Support\InvoiceCalculationPolicies;
use App\Support\InvoiceCalculator;
use App\Support\InvoiceDrafts;
use App\Support\InvoicePdfGenerator;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use stdClass;
use Throwable;

class InvoiceLifecycleService
{
    public function __construct(
        private readonly GeneralSettingsService $settings
    ) {}

    /**
     * Issue a draft into a permanent, sequentially numbered invoice with idempotent replay protection,
     * immutable customer/org/line-item/template snapshots, single finance posting, and recoverable PDF generation.
     */
    public function issueFromDraft(User $actor, string $draftId, string $issueId, ?int $clientId = null, bool $simulatePdfFailure = false): stdClass
    {
        $workspaceId = Workspace::defaultId();

        $invoice = DB::transaction(function () use ($actor, $workspaceId, $draftId, $issueId, $clientId): stdClass {
            $existing = DB::table('invoices')
                ->where('workspace_id', $workspaceId)
                ->where('issue_id', $issueId)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $draftRow = InvoiceDrafts::record($workspaceId, $draftId, lock: true);
            $draft = InvoiceDrafts::presentation($draftRow)->document;

            $errors = [];
            if (trim($draft['customer_name']) === '') {
                $errors['customer_name'] = 'Customer name is required before issuing an invoice.';
            }
            if (trim($draft['issue_date']) === '' || trim($draft['due_date']) === '') {
                $errors['due_date'] = 'Issue date and due date are required before issuing an invoice.';
            } elseif ($draft['due_date'] < $draft['issue_date']) {
                $errors['due_date'] = 'Due date must be on or after the issue date.';
            }
            if ($draft['items'] === []) {
                $errors['items'] = 'At least one line item is required before issuing an invoice.';
            }

            $policyKey = (string) ($draft['calculation_policy'] ?? '');
            $policy = InvoiceCalculationPolicies::resolvePolicy($workspaceId, $policyKey);
            if ($policy === null) {
                $errors['calculation_policy'] = 'An approved calculation policy is required before issuing an invoice.';
            } elseif (strtoupper($draft['currency']) !== $policy['currency']) {
                $errors['currency'] = "Draft currency must match selected calculation policy ({$policy['currency']}).";
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $discount = ($draft['discount_kind'] ?? '') !== '' && ($draft['discount_value'] ?? '') !== ''
                ? ['kind' => $draft['discount_kind'], 'value' => $draft['discount_value']]
                : null;

            $calcLines = array_map(static fn (array $item): array => [
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
            ], $draft['items']);

            try {
                $calculation = InvoiceCalculator::calculate(
                    $calcLines,
                    $policy['currency'],
                    $policy['currency_scale'],
                    $policy['money_rounding'],
                    $policy['tax_rounding'],
                    $policy['tax_mode'],
                    $policy['tax_rate'],
                    $discount
                );
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['items' => $e->getMessage()]);
            }

            $general = $this->settings->values($workspaceId);
            $orgSnapshot = [
                'org_legal_name' => $general['org_legal_name'] ?? 'FameWoven Operations LLC',
                'org_address' => $general['org_address'] ?? '',
                'org_tax_id' => $general['org_tax_id'] ?? '',
            ];
            $customerSnapshot = [
                'client_name' => $draft['customer_name'],
                'client_email' => $draft['customer_billing_email'] ?? '',
                'client_address' => $draft['customer_billing_address'] ?? '',
                'contact_name' => $draft['customer_contact_name'] ?? '',
                'tax_id' => $draft['customer_tax_id'] ?? '',
                'reference' => $draft['customer_reference'] ?? '',
            ];

            $snapshotItems = [];
            foreach ($draft['items'] as $idx => $item) {
                $snapshotItems[] = [
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'] ?? '',
                    'unit_price' => $item['unit_price'],
                    'amount' => $calculation['line_amounts'][$idx],
                    'sort_order' => $idx + 1,
                ];
            }

            $templateRevId = DB::table('invoice_template_revisions')
                ->where('workspace_id', $workspaceId)
                ->where('layout', $draft['layout'] ?: 'standard')
                ->orderByDesc('id')
                ->value('id');

            $number = $this->nextInvoiceNumber($workspaceId);
            $now = now()->toDateTimeString();

            $invoiceId = DB::table('invoices')->insertGetId([
                'workspace_id' => $workspaceId,
                'issue_id' => $issueId,
                'draft_id' => $draftId,
                'user_id' => $actor->getKey(),
                'client_id' => $clientId,
                'invoice_number' => $number,
                'reference' => $draft['customer_reference'] ?: null,
                'project_reference' => $draft['project_reference'] ?: null,
                'status' => 'issued',
                'issue_date' => $draft['issue_date'],
                'due_date' => $draft['due_date'],
                'client_name' => $draft['customer_name'],
                'client_email' => $draft['customer_billing_email'] ?: null,
                'client_address' => $draft['customer_billing_address'] ?: null,
                'currency' => $calculation['currency'],
                'subtotal' => $calculation['subtotal'],
                'tax_rate' => $policy['tax_rate'] ?? '0.00',
                'tax_amount' => $calculation['tax'],
                'discount_amount' => $calculation['discount'],
                'net_amount' => $calculation['net'],
                'tax_mode' => $policy['tax_mode'],
                'total' => $calculation['total'],
                'paid_amount' => '0.00',
                'credit_applied_amount' => '0.00',
                'overpayment_credit_amount' => '0.00',
                'balance_due' => $calculation['total'],
                'template' => $draft['layout'] ?: 'standard',
                'calculation_policy' => $policyKey,
                'template_revision_id' => $templateRevId,
                'notes' => $draft['notes'] ?: null,
                'payment_terms' => $draft['terms'] ?: null,
                'org_snapshot_json' => json_encode($orgSnapshot, JSON_THROW_ON_ERROR),
                'customer_snapshot_json' => json_encode($customerSnapshot, JSON_THROW_ON_ERROR),
                'line_items_snapshot_json' => json_encode($snapshotItems, JSON_THROW_ON_ERROR),
                'pdf_status' => 'pending',
                'issued_at' => $now,
                'shared_with_client_at' => $clientId !== null ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($snapshotItems as $item) {
                DB::table('invoice_items')->insert([
                    'invoice_id' => $invoiceId,
                    'description' => Str::limit((string) $item['description'], 255, ''),
                    'quantity' => is_numeric($item['quantity']) ? $item['quantity'] : 1,
                    'unit_price' => is_numeric($item['unit_price']) ? $item['unit_price'] : 0,
                    'amount' => is_numeric($item['amount']) ? $item['amount'] : 0,
                    'sort_order' => $item['sort_order'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // INV11: Connect Finance once (earned vs deferred per approved policy)
            $this->recordFinanceEventOnce(
                $workspaceId,
                "issue:{$invoiceId}",
                'issue',
                $invoiceId,
                'accounts_receivable',
                $policy['revenue_recognition'] === 'deferred' ? 'deferred_revenue' : 'earned_revenue',
                $calculation['currency'],
                $calculation['total'],
                $policy['revenue_recognition'],
                $actor,
                "Issued invoice {$number} via policy {$policyKey}"
            );

            ActivityLogger::log(
                'invoice.issued',
                "Issued invoice {$number} ({$calculation['total']} {$calculation['currency']}).",
                ['invoice_id' => $invoiceId, 'issue_id' => $issueId, 'policy' => $policyKey],
                $actor
            );

            return DB::table('invoices')->where('id', $invoiceId)->first();
        });

        // Recoverable PDF generation (outside or tolerant so failures never roll back or duplicate the issued invoice!)
        if ($invoice->pdf_status === 'pending') {
            $this->generateOrRetryPdf($actor, (int) $invoice->id, $simulatePdfFailure);
        }

        return DB::table('invoices')->where('id', $invoice->id)->first();
    }

    /**
     * Render and store PDF from the invoice's immutable snapshots (INV06).
     */
    public function generateOrRetryPdf(User $actor, int $invoiceId, bool $simulateFailure = false): stdClass
    {
        $invoice = DB::table('invoices')->where('id', $invoiceId)->firstOrFail();

        try {
            if ($simulateFailure || (app()->runningUnitTests() && request()->boolean('simulate_pdf_failure'))) {
                throw new RuntimeException('Simulated PDF renderer timeout.');
            }

            $org = $invoice->org_snapshot_json ? json_decode($invoice->org_snapshot_json, true) : [];
            $cust = $invoice->customer_snapshot_json ? json_decode($invoice->customer_snapshot_json, true) : [];
            $items = $invoice->line_items_snapshot_json
                ? json_decode($invoice->line_items_snapshot_json, true)
                : DB::table('invoice_items')->where('invoice_id', $invoice->id)->orderBy('sort_order')->get()->map(fn ($r) => (array) $r)->all();

            $binary = InvoicePdfGenerator::render([
                'invoice_number' => $invoice->invoice_number,
                'status' => $invoice->status,
                'org_legal_name' => $org['org_legal_name'] ?? 'FameWoven Operations LLC',
                'org_address' => $org['org_address'] ?? '',
                'org_tax_id' => $org['org_tax_id'] ?? '',
                'template' => $invoice->template,
                'client_name' => $cust['client_name'] ?? $invoice->client_name,
                'customer_billing_address' => $cust['client_address'] ?? $invoice->client_address,
                'issue_date' => $invoice->issue_date,
                'due_date' => $invoice->due_date,
                'currency' => $invoice->currency,
                'items' => $items,
                'subtotal' => $invoice->subtotal,
                'discount_amount' => $invoice->discount_amount,
                'net_amount' => $invoice->net_amount ?? $invoice->subtotal,
                'tax_mode' => $invoice->tax_mode ?? 'none',
                'tax_rate' => $invoice->tax_rate,
                'tax_amount' => $invoice->tax_amount,
                'total' => $invoice->total,
                'payment_terms' => $invoice->payment_terms,
                'notes' => $invoice->notes,
            ]);

            $relativePath = "private/invoices/invoice-{$invoice->id}.pdf";
            Storage::disk('local')->put($relativePath, $binary);

            DB::table('invoices')->where('id', $invoice->id)->update([
                'pdf_status' => 'ready',
                'pdf_path' => $relativePath,
                'pdf_error' => null,
                'pdf_generated_at' => now()->toDateTimeString(),
                'updated_at' => now()->toDateTimeString(),
            ]);

            ActivityLogger::log('invoice.pdf.ready', "Generated PDF for {$invoice->invoice_number}.", ['invoice_id' => $invoice->id], $actor);
        } catch (Throwable $e) {
            DB::table('invoices')->where('id', $invoice->id)->update([
                'pdf_status' => 'failed',
                'pdf_error' => Str::limit($e->getMessage(), 250, ''),
                'updated_at' => now()->toDateTimeString(),
            ]);

            ActivityLogger::log('invoice.pdf.failed', "PDF generation failed for {$invoice->invoice_number}: {$e->getMessage()}", ['invoice_id' => $invoice->id], $actor);
        }

        return DB::table('invoices')->where('id', $invoice->id)->first();
    }

    /**
     * Record a payment receipt with source-transaction deduplication, pending/confirmed separation, and overpayment tracking (INV08).
     */
    public function recordPayment(User $actor, int $invoiceId, array $input): stdClass
    {
        $workspaceId = Workspace::defaultId();

        return DB::transaction(function () use ($actor, $workspaceId, $invoiceId, $input): stdClass {
            $invoice = DB::table('invoices')->where('workspace_id', $workspaceId)->where('id', $invoiceId)->lockForUpdate()->firstOrFail();

            if (in_array($invoice->status, ['draft', 'voided'], true)) {
                throw ValidationException::withMessages(['invoice' => 'Payments cannot be recorded on draft or voided invoices.']);
            }
            if ($invoice->written_off_at !== null) {
                throw ValidationException::withMessages(['invoice' => 'Written-off invoices require formal recovery reversal rather than marking paid directly.']);
            }

            $currency = strtoupper(trim((string) ($input['currency'] ?? $invoice->currency)));
            if ($currency !== strtoupper((string) $invoice->currency)) {
                throw ValidationException::withMessages(['currency' => "Payment currency ({$currency}) must match invoice currency ({$invoice->currency})."]);
            }

            $amount = $this->positiveMoney($input['amount'] ?? null, 'amount');
            $source = (string) ($input['source'] ?? 'manual');
            $providerAccount = isset($input['provider_account_id']) && trim((string) $input['provider_account_id']) !== ''
                ? trim((string) $input['provider_account_id'])
                : null;
            $sourceTxId = isset($input['source_transaction_id']) && trim((string) $input['source_transaction_id']) !== ''
                ? trim((string) $input['source_transaction_id'])
                : null;
            $refNumber = isset($input['reference_number']) && trim((string) $input['reference_number']) !== ''
                ? trim((string) $input['reference_number'])
                : null;

            if ($source !== 'manual' && ($providerAccount === null || $sourceTxId === null)) {
                throw ValidationException::withMessages([
                    'source_transaction_id' => 'External receipts require both provider_account_id and source_transaction_id.',
                ]);
            }

            // Scoped deduplication for provider/account/tx (not global uniqueness on reference string)
            if ($providerAccount !== null && $sourceTxId !== null) {
                $dup = DB::table('invoice_payments')
                    ->where('provider_account_id', $providerAccount)
                    ->where('source', $source)
                    ->where('source_transaction_id', $sourceTxId)
                    ->exists();
                if ($dup) {
                    throw ValidationException::withMessages([
                        'source_transaction_id' => 'Duplicate external transaction for this provider account.',
                    ]);
                }
            }

            // Detect ambiguous manual reference reused across another invoice in workspace
            $ambiguousRef = false;
            if ($source === 'manual' && $refNumber !== null) {
                $ambiguousRef = DB::table('invoice_payments')
                    ->join('invoices', 'invoices.id', '=', 'invoice_payments.invoice_id')
                    ->where('invoices.workspace_id', $workspaceId)
                    ->where('invoice_payments.invoice_id', '!=', $invoice->id)
                    ->where('invoice_payments.reference_number', $refNumber)
                    ->whereNull('invoice_payments.reversed_at')
                    ->exists();
            }

            $confirmed = (bool) ($input['confirmed'] ?? true);
            $now = now()->toDateTimeString();

            $paymentId = DB::table('invoice_payments')->insertGetId([
                'invoice_id' => $invoice->id,
                'recorded_by' => $actor->getKey(),
                'amount' => (string) $amount,
                'currency' => $currency,
                'payment_method' => (string) ($input['payment_method'] ?? 'bank_transfer'),
                'source' => $source,
                'provider_account_id' => $providerAccount,
                'source_transaction_id' => $sourceTxId,
                'ambiguous_reference' => $ambiguousRef,
                'reference_number' => $refNumber,
                'payment_date' => (string) ($input['payment_date'] ?? now()->toDateString()),
                'notes' => isset($input['notes']) ? (string) $input['notes'] : null,
                'confirmed_at' => $confirmed ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($confirmed) {
                $this->recordFinanceEventOnce(
                    $workspaceId,
                    "payment:{$paymentId}",
                    'payment',
                    $invoice->id,
                    'cash_clearing',
                    'accounts_receivable',
                    $currency,
                    (string) $amount,
                    'n/a',
                    $actor,
                    "Confirmed payment receipt #{$paymentId}"
                );
                $this->recalculateInvoiceBalances($invoice->id);
            }

            ActivityLogger::log(
                $confirmed ? 'invoice.payment.recorded' : 'invoice.payment.pending',
                "Recorded ".($confirmed ? 'confirmed' : 'pending')." payment ({$amount} {$currency}) on {$invoice->invoice_number}.",
                ['invoice_id' => $invoice->id, 'payment_id' => $paymentId, 'ambiguous_reference' => $ambiguousRef],
                $actor
            );

            return DB::table('invoice_payments')->where('id', $paymentId)->first();
        });
    }

    public function confirmPayment(User $actor, int $paymentId, ?int $expectedInvoiceId = null): stdClass
    {
        $workspaceId = Workspace::defaultId();

        return DB::transaction(function () use ($actor, $workspaceId, $paymentId, $expectedInvoiceId): stdClass {
            $paymentQuery = DB::table('invoice_payments')->where('id', $paymentId);
            if ($expectedInvoiceId !== null) {
                $paymentQuery->where('invoice_id', $expectedInvoiceId);
            }
            $payment = $paymentQuery->lockForUpdate()->firstOrFail();
            $invoice = DB::table('invoices')->where('workspace_id', $workspaceId)->where('id', $payment->invoice_id)->lockForUpdate()->firstOrFail();

            if ($payment->reversed_at !== null) {
                throw ValidationException::withMessages(['payment' => 'Reversed payments cannot be confirmed.']);
            }
            if ($payment->confirmed_at !== null) {
                return $payment;
            }

            $now = now()->toDateTimeString();
            DB::table('invoice_payments')->where('id', $payment->id)->update(['confirmed_at' => $now, 'updated_at' => $now]);

            $this->recordFinanceEventOnce(
                $workspaceId,
                "payment:{$payment->id}",
                'payment',
                $invoice->id,
                'cash_clearing',
                'accounts_receivable',
                $payment->currency,
                (string) $payment->amount,
                'n/a',
                $actor,
                "Confirmed pending payment #{$payment->id}"
            );

            $this->recalculateInvoiceBalances($invoice->id);

            return DB::table('invoice_payments')->where('id', $payment->id)->first();
        });
    }

    public function reversePayment(User $actor, int $paymentId, string $reason, ?int $expectedInvoiceId = null): stdClass
    {
        $workspaceId = Workspace::defaultId();
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required to reverse a payment allocation.']);
        }

        return DB::transaction(function () use ($actor, $workspaceId, $paymentId, $cleanReason, $expectedInvoiceId): stdClass {
            $paymentQuery = DB::table('invoice_payments')->where('id', $paymentId);
            if ($expectedInvoiceId !== null) {
                $paymentQuery->where('invoice_id', $expectedInvoiceId);
            }
            $payment = $paymentQuery->lockForUpdate()->firstOrFail();
            $invoice = DB::table('invoices')->where('workspace_id', $workspaceId)->where('id', $payment->invoice_id)->lockForUpdate()->firstOrFail();

            if ($payment->reversed_at !== null) {
                throw ValidationException::withMessages(['payment' => 'Payment is already reversed.']);
            }

            $now = now()->toDateTimeString();
            $wasConfirmed = $payment->confirmed_at !== null;
            DB::table('invoice_payments')->where('id', $payment->id)->update([
                'reversed_at' => $now,
                'reversed_by' => $actor->getKey(),
                'reversal_reason' => Str::limit($cleanReason, 255, ''),
                'updated_at' => $now,
            ]);

            if ($wasConfirmed) {
                $this->recordFinanceEventOnce(
                    $workspaceId,
                    "payment_reversal:{$payment->id}",
                    'payment_reversal',
                    $invoice->id,
                    'accounts_receivable',
                    'cash_clearing',
                    $payment->currency,
                    (string) $payment->amount,
                    'n/a',
                    $actor,
                    $cleanReason,
                    $payment->id
                );
                $this->recalculateInvoiceBalances($invoice->id);
            }

            ActivityLogger::log('invoice.payment.reversed', "Reversed payment #{$payment->id} on {$invoice->invoice_number}.", ['invoice_id' => $invoice->id, 'reason' => $cleanReason], $actor);

            return DB::table('invoice_payments')->where('id', $payment->id)->first();
        });
    }

    /**
     * Issue linked credit note (INV09 — reduces owed balance without creating cash receipt).
     */
    public function issueCreditNote(User $actor, int $invoiceId, string $amountRaw, string $reason): stdClass
    {
        $workspaceId = Workspace::defaultId();
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required to issue a credit note.']);
        }

        return DB::transaction(function () use ($actor, $workspaceId, $invoiceId, $amountRaw, $cleanReason): stdClass {
            $invoice = DB::table('invoices')->where('workspace_id', $workspaceId)->where('id', $invoiceId)->lockForUpdate()->firstOrFail();
            if (in_array($invoice->status, ['draft', 'voided'], true)) {
                throw ValidationException::withMessages(['invoice' => 'Credits can only be issued against active issued invoices.']);
            }

            $amount = $this->positiveMoney($amountRaw, 'amount');
            $outstanding = BigDecimal::of((string) $invoice->balance_due)->toScale(2);
            if ($amount->isGreaterThan($outstanding)) {
                throw ValidationException::withMessages(['amount' => 'Credit note cannot exceed current outstanding balance.']);
            }

            $now = now()->toDateTimeString();
            $creditNumber = 'CRN-'.now()->format('Y').'-'.str_pad((string) (DB::table('invoice_credits')->count() + 1), 4, '0', STR_PAD_LEFT);
            $creditId = DB::table('invoice_credits')->insertGetId([
                'workspace_id' => $workspaceId,
                'invoice_id' => $invoice->id,
                'credit_number' => $creditNumber,
                'amount' => (string) $amount,
                'currency' => $invoice->currency,
                'reason' => Str::limit($cleanReason, 255, ''),
                'status' => 'applied',
                'issued_by' => $actor->getKey(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->recordFinanceEventOnce(
                $workspaceId,
                "credit:{$creditId}",
                'credit_note',
                $invoice->id,
                'credit_notes',
                'accounts_receivable',
                $invoice->currency,
                (string) $amount,
                'n/a',
                $actor,
                $cleanReason,
                null,
                $creditId
            );

            $this->recalculateInvoiceBalances($invoice->id);
            ActivityLogger::log('invoice.credit.issued', "Issued credit note {$creditNumber} on {$invoice->invoice_number}.", ['invoice_id' => $invoice->id], $actor);

            return DB::table('invoice_credits')->where('id', $creditId)->first();
        });
    }

    public function recordRefund(User $actor, int $invoiceId, array $input): stdClass
    {
        $workspaceId = Workspace::defaultId();
        $cleanReason = trim((string) ($input['reason'] ?? ''));
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'Approval reason is required for refunds.']);
        }

        return DB::transaction(function () use ($actor, $workspaceId, $invoiceId, $input, $cleanReason): stdClass {
            $invoice = DB::table('invoices')->where('workspace_id', $workspaceId)->where('id', $invoiceId)->lockForUpdate()->firstOrFail();
            $amount = $this->positiveMoney($input['amount'] ?? null, 'amount');

            $confirmedPaid = $this->confirmedPaidSum($invoice->id);
            $alreadyRefunded = $this->refundedSum($invoice->id);
            $refundable = $confirmedPaid->minus($alreadyRefunded);
            if ($amount->isGreaterThan($refundable)) {
                throw ValidationException::withMessages(['amount' => 'Refund cannot exceed net confirmed receipts on this invoice.']);
            }

            $paymentId = ! empty($input['payment_id']) ? (int) $input['payment_id'] : null;
            if ($paymentId !== null) {
                $paymentValid = DB::table('invoice_payments')
                    ->where('id', $paymentId)
                    ->where('invoice_id', $invoice->id)
                    ->whereNotNull('confirmed_at')
                    ->whereNull('reversed_at')
                    ->exists();
                abort_unless($paymentValid, 404, 'Confirmed payment not found for this invoice.');
            }

            $now = now()->toDateTimeString();
            $refundId = DB::table('invoice_refunds')->insertGetId([
                'workspace_id' => $workspaceId,
                'invoice_id' => $invoice->id,
                'payment_id' => $paymentId,
                'amount' => (string) $amount,
                'currency' => $invoice->currency,
                'payment_method' => (string) ($input['payment_method'] ?? 'bank_transfer'),
                'reference_number' => isset($input['reference_number']) ? (string) $input['reference_number'] : null,
                'reason' => Str::limit($cleanReason, 255, ''),
                'approved_by' => $actor->getKey(),
                'refunded_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->recordFinanceEventOnce(
                $workspaceId,
                "refund:{$refundId}",
                'refund',
                $invoice->id,
                'refunds_payable',
                'cash_clearing',
                $invoice->currency,
                (string) $amount,
                'n/a',
                $actor,
                $cleanReason,
                null,
                null,
                $refundId
            );

            ActivityLogger::log('invoice.refund.recorded', "Recorded refund of {$amount} {$invoice->currency} for {$invoice->invoice_number}.", ['invoice_id' => $invoice->id], $actor);

            return DB::table('invoice_refunds')->where('id', $refundId)->first();
        });
    }

    public function writeOff(User $actor, int $invoiceId, string $reason): stdClass
    {
        $workspaceId = Workspace::defaultId();
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'Reason is required for invoice write-off.']);
        }

        return DB::transaction(function () use ($actor, $workspaceId, $invoiceId, $cleanReason): stdClass {
            $invoice = DB::table('invoices')->where('workspace_id', $workspaceId)->where('id', $invoiceId)->lockForUpdate()->firstOrFail();
            if ($invoice->status === 'draft' || $invoice->status === 'voided' || $invoice->status === 'paid') {
                abort(409, 'Only issued invoices with remaining balance can be written off.');
            }
            if ($invoice->written_off_at !== null) {
                return $invoice;
            }

            $now = now()->toDateTimeString();
            DB::table('invoices')->where('id', $invoice->id)->update([
                'written_off_at' => $now,
                'written_off_reason' => Str::limit($cleanReason, 255, ''),
                'written_off_by' => $actor->getKey(),
                'updated_at' => $now,
            ]);

            $this->recordFinanceEventOnce(
                $workspaceId,
                "write_off:{$invoice->id}",
                'write_off',
                $invoice->id,
                'write_off_loss',
                'accounts_receivable',
                $invoice->currency,
                (string) $invoice->balance_due,
                'n/a',
                $actor,
                $cleanReason
            );

            ActivityLogger::log('invoice.written_off', "Wrote off {$invoice->invoice_number} ({$invoice->balance_due} {$invoice->currency}).", ['invoice_id' => $invoice->id], $actor);

            return DB::table('invoices')->where('id', $invoice->id)->first();
        });
    }

    public function voidInvoice(User $actor, int $invoiceId, string $reason): stdClass
    {
        $workspaceId = Workspace::defaultId();
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required to void an issued invoice.']);
        }

        return DB::transaction(function () use ($actor, $workspaceId, $invoiceId, $cleanReason): stdClass {
            $invoice = DB::table('invoices')->where('workspace_id', $workspaceId)->where('id', $invoiceId)->lockForUpdate()->firstOrFail();
            if ($invoice->status !== 'issued' || $invoice->written_off_at !== null) {
                abort(409, 'Voiding is only permitted on active unpaid issued invoices; use credit notes or refunds instead.');
            }

            $hasPayments = DB::table('invoice_payments')->where('invoice_id', $invoice->id)->whereNull('reversed_at')->exists();
            $hasCredits = DB::table('invoice_credits')->where('invoice_id', $invoice->id)->where('status', 'applied')->exists();
            $hasRefunds = DB::table('invoice_refunds')->where('invoice_id', $invoice->id)->exists();
            if ($hasPayments || $hasCredits || $hasRefunds) {
                abort(409, 'Voiding blocked: payments, credits, or refunds exist — use credit notes or refunds instead.');
            }

            $now = now()->toDateTimeString();
            DB::table('invoices')->where('id', $invoice->id)->update([
                'status' => 'voided',
                'voided_at' => $now,
                'voided_by' => $actor->getKey(),
                'void_reason' => Str::limit($cleanReason, 255, ''),
                'updated_at' => $now,
            ]);

            $this->recordFinanceEventOnce(
                $workspaceId,
                "void:{$invoice->id}",
                'void',
                $invoice->id,
                'revenue_reversal',
                'accounts_receivable',
                $invoice->currency,
                (string) $invoice->total,
                'n/a',
                $actor,
                $cleanReason
            );

            ActivityLogger::log('invoice.voided', "Voided invoice {$invoice->invoice_number}.", ['invoice_id' => $invoice->id, 'reason' => $cleanReason], $actor);

            return DB::table('invoices')->where('id', $invoice->id)->first();
        });
    }

    /**
     * Explicit deliberate delivery creating an expiring signed view link (INV10).
     *
     * @return array{delivery: stdClass, token: string, expires_at: string}
     */
    public function deliver(User $actor, int $invoiceId, string $recipientEmail, int $expiresHours = 48): array
    {
        $workspaceId = Workspace::defaultId();
        $invoice = DB::table('invoices')->where('workspace_id', $workspaceId)->where('id', $invoiceId)->firstOrFail();
        if (in_array($invoice->status, ['draft', 'voided'], true)) {
            abort(409, 'Only issued invoices can be delivered to recipients.');
        }
        $email = strtolower(trim($recipientEmail));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['recipient_email' => 'Enter a valid recipient email address.']);
        }
        $hours = max(1, min(168, $expiresHours));
        $rawToken = Str::random(48);
        $now = now();
        $expiresAt = $now->copy()->addHours($hours);
        $deliveryUuid = (string) Str::uuid();

        $id = DB::table('invoice_deliveries')->insertGetId([
            'delivery_id' => $deliveryUuid,
            'workspace_id' => $workspaceId,
            'invoice_id' => $invoice->id,
            'recipient_email' => $email,
            'status' => 'sent',
            'access_token_hash' => hash('sha256', $rawToken),
            'expires_at' => $expiresAt->toDateTimeString(),
            'sent_by' => $actor->getKey(),
            'sent_at' => $now->toDateTimeString(),
            'created_at' => $now->toDateTimeString(),
            'updated_at' => $now->toDateTimeString(),
        ]);

        ActivityLogger::log('invoice.delivered', "Sent invoice {$invoice->invoice_number} access link to {$email}.", ['invoice_id' => $invoice->id, 'delivery_id' => $deliveryUuid], $actor);

        return [
            'delivery' => DB::table('invoice_deliveries')->where('id', $id)->first(),
            'token' => $rawToken,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    public function resolveSharedToken(string $rawToken): stdClass
    {
        $hash = hash('sha256', $rawToken);
        $delivery = DB::table('invoice_deliveries')->where('access_token_hash', $hash)->first();
        if ($delivery === null || $delivery->revoked_at !== null || $delivery->expires_at <= now()->toDateTimeString()) {
            abort(403, 'This invoice link has expired or been revoked.');
        }

        return DB::table('invoices')->where('id', $delivery->invoice_id)->firstOrFail();
    }

    public function recalculateInvoiceBalances(int $invoiceId): void
    {
        $invoice = DB::table('invoices')->where('id', $invoiceId)->lockForUpdate()->firstOrFail();
        $total = BigDecimal::of((string) $invoice->total)->toScale(2);
        $paid = $this->confirmedPaidSum($invoice->id);
        $credited = $this->appliedCreditSum($invoice->id);
        $applied = $paid->plus($credited);

        $balance = $total->minus($applied);
        $overpayment = BigDecimal::of('0.00');
        if ($balance->isNegative()) {
            $overpayment = $balance->abs();
            $balance = BigDecimal::of('0.00');
        }

        $status = $invoice->status;
        if ($invoice->written_off_at === null && ! in_array($status, ['draft', 'voided'], true)) {
            $status = match (true) {
                $balance->isZero() && $paid->isPositive() => 'paid',
                $balance->isZero() && $credited->isPositive() => 'issued',
                $paid->isPositive() => 'partially_paid',
                default => 'issued',
            };
        }

        DB::table('invoices')->where('id', $invoice->id)->update([
            'paid_amount' => (string) $paid,
            'credit_applied_amount' => (string) $credited,
            'overpayment_credit_amount' => (string) $overpayment,
            'balance_due' => (string) $balance,
            'status' => $status,
            'paid_at' => $status === 'paid' && $invoice->paid_at === null ? now()->toDateTimeString() : $invoice->paid_at,
            'updated_at' => now()->toDateTimeString(),
        ]);
    }

    private function confirmedPaidSum(int $invoiceId): BigDecimal
    {
        $sum = BigDecimal::of('0.00');
        $rows = DB::table('invoice_payments')
            ->where('invoice_id', $invoiceId)
            ->whereNotNull('confirmed_at')
            ->whereNull('reversed_at')
            ->pluck('amount');
        foreach ($rows as $amt) {
            $sum = $sum->plus(BigDecimal::of((string) $amt)->toScale(2));
        }

        return $sum;
    }

    private function appliedCreditSum(int $invoiceId): BigDecimal
    {
        $sum = BigDecimal::of('0.00');
        $rows = DB::table('invoice_credits')
            ->where('invoice_id', $invoiceId)
            ->where('status', 'applied')
            ->pluck('amount');
        foreach ($rows as $amt) {
            $sum = $sum->plus(BigDecimal::of((string) $amt)->toScale(2));
        }

        return $sum;
    }

    private function refundedSum(int $invoiceId): BigDecimal
    {
        $sum = BigDecimal::of('0.00');
        $rows = DB::table('invoice_refunds')->where('invoice_id', $invoiceId)->pluck('amount');
        foreach ($rows as $amt) {
            $sum = $sum->plus(BigDecimal::of((string) $amt)->toScale(2));
        }

        return $sum;
    }

    private function recordFinanceEventOnce(
        int $workspaceId,
        string $eventKey,
        string $eventType,
        int $invoiceId,
        string $debitAccount,
        string $creditAccount,
        string $currency,
        string $amount,
        string $recognition,
        User $actor,
        string $reason,
        ?int $paymentId = null,
        ?int $creditId = null,
        ?int $refundId = null
    ): void {
        DB::table('finance_ledger_events')->insertOrIgnore([
            'workspace_id' => $workspaceId,
            'event_key' => $eventKey,
            'event_type' => $eventType,
            'invoice_id' => $invoiceId,
            'payment_id' => $paymentId,
            'credit_id' => $creditId,
            'refund_id' => $refundId,
            'debit_account' => $debitAccount,
            'credit_account' => $creditAccount,
            'currency' => strtoupper($currency),
            'amount' => $amount,
            'revenue_recognition' => $recognition,
            'actor_user_id' => $actor->getKey(),
            'reason' => Str::limit($reason, 255, ''),
            'created_at' => now()->toDateTimeString(),
        ]);
    }

    private function nextInvoiceNumber(int $workspaceId): string
    {
        $year = now()->format('Y');
        $seq = (int) DB::table('invoices')->where('workspace_id', $workspaceId)->count() + 1;
        do {
            $candidate = sprintf('INV-%s-%04d', $year, $seq);
            $seq++;
        } while (DB::table('invoices')->where('invoice_number', $candidate)->exists());

        return $candidate;
    }

    private function positiveMoney(mixed $raw, string $field): BigDecimal
    {
        $str = is_string($raw) || is_numeric($raw) ? trim((string) $raw) : '';
        if ($str === '' || ! is_numeric($str)) {
            throw ValidationException::withMessages([$field => 'Enter a valid numeric amount.']);
        }
        $dec = BigDecimal::of($str)->toScale(2);
        if (! $dec->isPositive()) {
            throw ValidationException::withMessages([$field => 'Amount must be greater than zero.']);
        }

        return $dec;
    }
}
