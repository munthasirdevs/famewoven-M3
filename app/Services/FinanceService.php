<?php

namespace App\Services;

use App\Models\User;
use App\Models\Workspace;
use App\Support\SheetFormulaEngine;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class FinanceService
{
    public const APPROVAL_THRESHOLD = '500.00';

    public const EXPENSE_KINDS = ['expense', 'asset', 'loan_repayment', 'owner_draw'];

    public function ensureChartAndPeriod(int $wsId, string $periodKey): void
    {
        $now = now()->toDateTimeString();
        $defaults = [
            ['code' => '1000', 'name' => 'Cash & Bank', 'type' => 'asset'],
            ['code' => '1100', 'name' => 'Accounts Receivable', 'type' => 'asset'],
            ['code' => '1200', 'name' => 'Equipment & Assets', 'type' => 'asset'],
            ['code' => '2000', 'name' => 'Accounts Payable', 'type' => 'liability'],
            ['code' => '2100', 'name' => 'Deferred Revenue', 'type' => 'liability'],
            ['code' => '2200', 'name' => 'Tax Payable', 'type' => 'liability'],
            ['code' => '3000', 'name' => 'Owner Draw & Equity', 'type' => 'equity'],
            ['code' => '4000', 'name' => 'Earned Service Revenue', 'type' => 'revenue'],
            ['code' => '5000', 'name' => 'Operating Expenses', 'type' => 'expense'],
        ];

        $accounts = array_map(static fn (array $account): array => $account + [
            'workspace_id' => $wsId, 'currency' => 'USD', 'is_system' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ], $defaults);
        DB::table('finance_accounts')->upsert($accounts, ['workspace_id', 'code']);

        $start = "{$periodKey}-01";
        DB::table('finance_periods')->insertOrIgnore([
            'workspace_id' => $wsId,
            'period_key' => $periodKey,
            'start_date' => $start,
            'end_date' => date('Y-m-t', strtotime($start)),
            'status' => 'open',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function postBalancedJournal(User $actor, array $payload): stdClass
    {
        $wsId = Workspace::defaultId();
        $entryDate = (string) ($payload['entry_date'] ?? now()->toDateString());
        $periodKey = substr($entryDate, 0, 7);

        if (! empty($payload['idempotency_key'])) {
            $existing = DB::table('finance_journals')->where('idempotency_key', $payload['idempotency_key'])->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        $lines = $payload['lines'] ?? [];
        if (count($lines) < 2) {
            throw ValidationException::withMessages(['lines' => 'A balanced journal requires at least two lines.']);
        }

        $totalDebit = BigDecimal::zero();
        $totalCredit = BigDecimal::zero();
        foreach ($lines as $index => $line) {
            $debit = $this->storableAmount((string) ($line['debit'] ?? '0'), 'lines');
            $credit = $this->storableAmount((string) ($line['credit'] ?? '0'), 'lines');
            if ($debit->isNegative() || $credit->isNegative() || ($debit->isZero() && $credit->isZero())) {
                throw ValidationException::withMessages(['lines' => 'Each journal line must have a positive debit or credit amount.']);
            }
            $original = ($line['original_amount'] ?? '') === ''
                ? ($debit->isPositive() ? $debit : $credit)
                : $this->storableAmount((string) $line['original_amount'], 'lines');
            $lines[$index]['debit'] = (string) $debit->toScale(2);
            $lines[$index]['credit'] = (string) $credit->toScale(2);
            $lines[$index]['original_amount'] = (string) $original->toScale(2);
            $totalDebit = $totalDebit->plus($debit);
            $totalCredit = $totalCredit->plus($credit);
        }

        if (! $totalDebit->isEqualTo($totalCredit)) {
            throw ValidationException::withMessages([
                'lines' => "Unbalanced journal rejected: debits ({$totalDebit}) must equal credits ({$totalCredit}).",
            ]);
        }

        $origCur = strtoupper((string) ($payload['original_currency'] ?? 'USD'));
        $repCur = strtoupper((string) ($payload['reporting_currency'] ?? 'USD'));
        $fxRate = (string) ($payload['fx_rate'] ?? '1.000000');
        if ($origCur !== $repCur && BigDecimal::of($fxRate)->isLessThanOrEqualTo('0')) {
            throw ValidationException::withMessages(['fx_rate' => 'Foreign currency journal requires an explicit positive FX rate.']);
        }

        return DB::transaction(function () use ($wsId, $actor, $payload, $entryDate, $periodKey, $lines, $origCur, $repCur, $fxRate): stdClass {
            $this->ensureChartAndPeriod($wsId, $periodKey);
            $period = DB::table('finance_periods')->where('workspace_id', $wsId)->where('period_key', $periodKey)->lockForUpdate()->firstOrFail();
            if ($period->status === 'closed') {
                abort(409, "Accounting period {$periodKey} is locked. Post an audited adjustment in an open period or formally reopen first.");
            }

            $id = (string) Str::uuid();
            $now = now()->toDateTimeString();
            $num = 'JRN-'.strtoupper(Str::random(8));

            DB::table('finance_journals')->insert([
                'id' => $id,
                'workspace_id' => $wsId,
                'journal_number' => $num,
                'idempotency_key' => $payload['idempotency_key'] ?? null,
                'entry_date' => $entryDate,
                'period_key' => $periodKey,
                'source_type' => $payload['source_type'] ?? 'manual',
                'source_id' => $payload['source_id'] ?? null,
                'description' => Str::limit((string) ($payload['description'] ?? 'Manual Journal'), 255, ''),
                'status' => 'posted',
                'original_currency' => $origCur,
                'reporting_currency' => $repCur,
                'fx_rate' => $fxRate,
                'fx_source' => $payload['fx_source'] ?? 'manual_rate',
                'fx_date' => $payload['fx_date'] ?? $entryDate,
                'created_by' => $actor->getKey(),
                'posted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($lines as $line) {
                $accountId = isset($line['account_id'])
                    ? (int) $line['account_id']
                    : (int) DB::table('finance_accounts')->where('workspace_id', $wsId)->where('code', $line['account_code'])->lockForUpdate()->value('id');

                abort_if($accountId <= 0, 422, 'Referenced chart-of-accounts code does not exist.');

                DB::table('finance_journal_lines')->insert([
                    'journal_id' => $id,
                    'account_id' => $accountId,
                    'debit_amount' => $line['debit'],
                    'credit_amount' => $line['credit'],
                    'original_amount' => $line['original_amount'],
                    'currency' => $origCur,
                    'memo' => $line['memo'] ?? null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            ActivityLogger::log('finance.journal_posted', "Posted journal {$num}.", ['journal_id' => $id], $actor);

            return DB::table('finance_journals')->where('id', $id)->first();
        });
    }

    public function syncInvoiceLedgerEvents(User $actor): int
    {
        $workspaceId = Workspace::defaultId();
        $eventKey = DB::connection()->getDriverName() === 'sqlite'
            ? "'fle:' || event.id"
            : "CONCAT('fle:', event.id)";
        $synced = 0;

        DB::table('finance_ledger_events as event')->where('event.workspace_id', $workspaceId)
            ->where(fn ($event) => $event->where('event.event_type', '!=', 'issue')->orWhere('event.amount', '!=', 0))
            ->whereNotExists(fn ($journal) => $journal->from('finance_journals')->selectRaw('1')
                ->whereRaw("finance_journals.idempotency_key = {$eventKey}"))
            ->select('event.id')
            ->eachById(function (stdClass $candidate) use ($actor, $workspaceId, &$synced): void {
                $synced += (int) DB::transaction(function () use ($actor, $workspaceId, $candidate): bool {
                    $event = DB::table('finance_ledger_events')->where('workspace_id', $workspaceId)
                        ->where('id', $candidate->id)->lockForUpdate()->firstOrFail();

                    return $this->postInvoiceLedgerEvent($actor, $event);
                }, 3);
            }, 200, 'event.id', 'id');

        return $synced;
    }

    public function syncInvoiceLedgerForInvoice(User $actor, int $invoiceId): void
    {
        $workspaceId = Workspace::defaultId();
        DB::transaction(function () use ($actor, $workspaceId, $invoiceId): void {
            // Reserve all events before posting starts so batch sync can finish any event it already holds.
            $events = DB::table('finance_ledger_events')->where('workspace_id', $workspaceId)->where('invoice_id', $invoiceId)
                ->orderBy('id')->lockForUpdate()->get();
            foreach ($events as $event) {
                $this->postInvoiceLedgerEvent($actor, $event);
            }
        });
    }

    private function postInvoiceLedgerEvent(User $actor, stdClass $event): bool
    {
        // A complimentary invoice is still issued and audited without creating a receivable.
        if ($event->event_type === 'issue' && BigDecimal::of((string) $event->amount)->isZero()) {
            return false;
        }

        $key = "fle:{$event->id}";
        if (DB::table('finance_journals')->where('idempotency_key', $key)->lockForUpdate()->first(['id']) !== null) {
            return false;
        }

        $this->postBalancedJournal($actor, [
            'idempotency_key' => $key,
            'entry_date' => substr((string) $event->created_at, 0, 10),
            'source_type' => 'invoice_event',
            'source_id' => (string) $event->id,
            'description' => "Invoice #{$event->invoice_id} {$event->event_type}: {$event->reason}",
            'original_currency' => $event->currency,
            'reporting_currency' => $event->currency,
            'lines' => [
                ['account_code' => $this->mapAccountLabelToCode($event->debit_account), 'debit' => (string) $event->amount, 'credit' => '0'],
                ['account_code' => $this->mapAccountLabelToCode($event->credit_account), 'debit' => '0', 'credit' => (string) $event->amount],
            ],
        ]);

        return true;
    }

    public function createExpense(User $actor, array $data): stdClass
    {
        $wsId = Workspace::defaultId();
        $kind = $data['category_kind'] ?? 'expense';
        if (! in_array($kind, self::EXPENSE_KINDS, true)) {
            throw ValidationException::withMessages(['category_kind' => 'Invalid expense category kind.']);
        }
        $date = (string) ($data['incurred_date'] ?? now()->toDateString());
        $this->ensureChartAndPeriod($wsId, substr($date, 0, 7));

        $id = (string) Str::uuid();
        $now = now()->toDateTimeString();
        $amount = BigDecimal::of((string) $data['amount']);
        $requiresDual = $amount->isGreaterThan(BigDecimal::of(self::APPROVAL_THRESHOLD));

        $accountCode = match ($kind) {
            'asset' => '1200',
            'loan_repayment' => '2000',
            'owner_draw' => '3000',
            default => '5000',
        };
        $accId = DB::table('finance_accounts')->where('workspace_id', $wsId)->where('code', $accountCode)->value('id');

        DB::table('finance_expenses')->insert([
            'id' => $id,
            'workspace_id' => $wsId,
            'expense_number' => 'EXP-'.strtoupper(Str::random(7)),
            'vendor_name' => Str::limit(trim((string) $data['vendor_name']), 160, ''),
            'category_kind' => $kind,
            'account_id' => $accId,
            'incurred_date' => $date,
            'currency' => strtoupper((string) ($data['currency'] ?? 'USD')),
            'amount' => (string) $amount,
            'tax_amount' => BigDecimal::of(($data['tax_amount'] ?? '') !== '' ? (string) $data['tax_amount'] : '0')->toScale(2, RoundingMode::HalfUp)->__toString(),
            'fx_rate' => (string) ($data['fx_rate'] ?? '1.000000'),
            'description' => Str::limit((string) ($data['description'] ?? 'Expense item'), 255, ''),
            'receipt_reference' => $data['receipt_reference'] ?? null,
            'status' => 'submitted',
            'requires_dual_approval' => $requiresDual,
            'submitted_by' => $actor->getKey(),
            'submitted_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::table('finance_expenses')->where('id', $id)->first();
    }

    public function approveAndPostExpense(User $approver, string $expenseId, ?string $soleOwnerReason = null): stdClass
    {
        return DB::transaction(function () use ($approver, $expenseId, $soleOwnerReason): stdClass {
            $wsId = Workspace::defaultId();
            $exp = DB::table('finance_expenses')->where('workspace_id', $wsId)->where('id', $expenseId)->lockForUpdate()->firstOrFail();
            if (! in_array($exp->status, ['draft', 'submitted'], true)) {
                abort(409, 'Expense is not awaiting approval.');
            }

            // Enforce submitter != approver above threshold unless explicit logged Sole-Owner Override (FIN05, AC1)
            $soleOwnerOverride = $exp->requires_dual_approval && (int) $exp->submitted_by === (int) $approver->getKey();
            if ($soleOwnerOverride && (! $approver->isDesignatedOwner() || trim((string) $soleOwnerReason) === '')) {
                abort(403, 'Dual approval required above threshold: submitter cannot self-approve without designated sole-owner audit override.');
            }

            $now = now()->toDateTimeString();
            $debitCode = match ($exp->category_kind) {
                'asset' => '1200',
                'loan_repayment' => '2000',
                'owner_draw' => '3000',
                default => '5000',
            };

            $journal = $this->postBalancedJournal($approver, [
                'idempotency_key' => "exp:{$exp->id}",
                'entry_date' => $exp->incurred_date,
                'source_type' => 'expense',
                'source_id' => $exp->id,
                'description' => "{$exp->expense_number} ({$exp->category_kind}) - {$exp->vendor_name}",
                'original_currency' => $exp->currency,
                'reporting_currency' => $exp->currency,
                'fx_rate' => $exp->fx_rate,
                'lines' => [
                    ['account_code' => $debitCode, 'debit' => (string) $exp->amount, 'credit' => '0'],
                    ['account_code' => '1000', 'debit' => '0', 'credit' => (string) $exp->amount],
                ],
            ]);

            DB::table('finance_expenses')->where('id', $exp->id)->update([
                'status' => 'posted',
                'sole_owner_override' => $soleOwnerOverride,
                'sole_owner_override_reason' => $soleOwnerReason,
                'approved_by' => $approver->getKey(),
                'approved_at' => $now,
                'posted_journal_id' => $journal->id,
                'updated_at' => $now,
            ]);

            return DB::table('finance_expenses')->where('id', $exp->id)->first();
        });
    }

    public function closePeriod(User $actor, string $periodKey): void
    {
        $wsId = Workspace::defaultId();
        $this->ensureChartAndPeriod($wsId, $periodKey);
        DB::table('finance_periods')->where('workspace_id', $wsId)->where('period_key', $periodKey)->update([
            'status' => 'closed',
            'closed_by' => $actor->getKey(),
            'closed_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ]);
        ActivityLogger::log('finance.period_closed', "Closed accounting period {$periodKey}.", [], $actor);
    }

    public function reopenPeriod(User $actor, string $periodKey, string $reason): void
    {
        abort_unless($actor->staffRole() === User::ROLE_SUPER_ADMIN || $actor->isDesignatedOwner(), 403, 'Elevated Finance Owner / Super Admin authority required to reopen a closed period.');
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Audit reason is required to reopen a closed accounting period.']);
        }
        $wsId = Workspace::defaultId();
        DB::table('finance_periods')->where('workspace_id', $wsId)->where('period_key', $periodKey)->update([
            'status' => 'reopened',
            'reopened_by' => $actor->getKey(),
            'reopened_at' => now()->toDateTimeString(),
            'reopen_reason' => Str::limit(trim($reason), 255, ''),
            'updated_at' => now()->toDateTimeString(),
        ]);
        ActivityLogger::log('finance.period_reopened', "Reopened accounting period {$periodKey}: {$reason}", ['reason' => $reason], $actor);
    }

    public function importBankStatement(User $actor, string $bankAccountName, string $currency, string $openingBalance, string $closingBalance, array $rows): array
    {
        $wsId = Workspace::defaultId();
        $open = $this->storableAmount($openingBalance, 'opening_balance');
        $close = $this->storableAmount($closingBalance, 'closing_balance');

        $sumRows = BigDecimal::zero();
        $prepared = [];

        foreach ($rows as $row) {
            $txDate = (string) $row['tx_date'];
            $desc = trim((string) $row['description']);
            $ref = trim((string) ($row['reference'] ?? ''));
            $amt = $this->storableAmount((string) $row['amount'], 'rows');
            $hash = hash('sha256', "{$wsId}|{$bankAccountName}|{$currency}|{$txDate}|{$desc}|{$ref}|{$amt}");
            if (isset($prepared[$hash])) {
                throw ValidationException::withMessages(['rows' => 'The statement contains repeated rows with the same transaction details.']);
            }

            $sumRows = $sumRows->plus($amt);
            $prepared[$hash] = compact('txDate', 'desc', 'ref', 'amt', 'hash');
        }

        return DB::transaction(function () use ($wsId, $actor, $bankAccountName, $currency, $open, $close, $sumRows, $prepared): array {
            Workspace::query()->whereKey($wsId)->lockForUpdate()->firstOrFail(['id']);
            $sumNewRows = $sumRows;
            $duplicates = 0;
            foreach (array_chunk(array_keys($prepared), 200) as $hashes) {
                $existing = DB::table('finance_bank_lines')->where('workspace_id', $wsId)
                    ->whereIn('line_hash', $hashes)->pluck('line_hash');
                foreach ($existing as $hash) {
                    $sumNewRows = $sumNewRows->minus($prepared[$hash]['amt']);
                    unset($prepared[$hash]);
                    $duplicates++;
                }
            }

            // An overlapping statement may use its original opening balance or the balance after prior imports.
            if (! $open->plus($sumRows)->isEqualTo($close) && ! $open->plus($sumNewRows)->isEqualTo($close)) {
                throw ValidationException::withMessages([
                    'closing_balance' => 'The opening balance plus the statement lines or new lines must equal the closing balance.',
                ]);
            }

            $importId = (string) Str::uuid();
            $now = now()->toDateTimeString();
            DB::table('finance_bank_imports')->insert([
                'id' => $importId,
                'workspace_id' => $wsId,
                'bank_account_name' => $bankAccountName,
                'currency' => strtoupper($currency),
                'opening_balance' => (string) $open,
                'closing_balance' => (string) $close,
                'status' => 'committed',
                'imported_by' => $actor->getKey(),
                'committed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach (array_chunk($prepared, 100) as $chunk) {
                DB::table('finance_bank_lines')->insert(array_map(static fn (array $item): array => [
                    'import_id' => $importId,
                    'workspace_id' => $wsId,
                    'line_hash' => $item['hash'],
                    'tx_date' => $item['txDate'],
                    'description' => Str::limit($item['desc'], 255, ''),
                    'reference' => $item['ref'] !== '' ? $item['ref'] : null,
                    'amount' => (string) $item['amt'],
                    'reconcile_status' => 'unmatched',
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk));
            }

            return ['import_id' => $importId, 'inserted' => count($prepared), 'duplicates_skipped' => $duplicates];
        }, 3);
    }

    private function storableAmount(string $raw, string $field): BigDecimal
    {
        try {
            $amount = BigDecimal::of($raw);
            $amount->toScale(2);
        } catch (MathException) {
            throw ValidationException::withMessages([$field => 'Enter valid amounts with no fractional cents.']);
        }

        if ($amount->abs()->isGreaterThan('99999999999999.99')) {
            throw ValidationException::withMessages([$field => 'An amount exceeds the supported limit.']);
        }

        return $amount;
    }

    /**
     * Multi-currency-safe report: groups balances strictly by original currency so USD and BDT never silently add together (FIN08, FIN10, AC4).
     */
    public function summaryByCurrency(): array
    {
        $wsId = Workspace::defaultId();
        $rows = DB::table('finance_journal_lines as l')
            ->join('finance_journals as j', 'j.id', '=', 'l.journal_id')
            ->join('finance_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('j.workspace_id', $wsId)
            ->where('j.status', 'posted')
            ->select(['l.currency', 'a.type', 'a.code', DB::raw('SUM(l.debit_amount) as debits'), DB::raw('SUM(l.credit_amount) as credits')])
            ->groupBy(['l.currency', 'a.type', 'a.code'])
            ->get();

        $byCurrency = [];
        foreach ($rows as $r) {
            $cur = $r->currency;
            if (! isset($byCurrency[$cur])) {
                $byCurrency[$cur] = ['cash_balance' => 0.0, 'receivables' => 0.0, 'earned_revenue' => 0.0, 'deferred_revenue' => 0.0, 'expenses' => 0.0];
            }
            $netDebit = (float) $r->debits - (float) $r->credits;
            $netCredit = (float) $r->credits - (float) $r->debits;
            if ($r->code === '1000') {
                $byCurrency[$cur]['cash_balance'] += $netDebit;
            } elseif ($r->code === '1100') {
                $byCurrency[$cur]['receivables'] += $netDebit;
            } elseif ($r->code === '2100') {
                $byCurrency[$cur]['deferred_revenue'] += $netCredit;
            } elseif ($r->type === 'revenue') {
                $byCurrency[$cur]['earned_revenue'] += $netCredit;
            } elseif ($r->type === 'expense') {
                $byCurrency[$cur]['expenses'] += $netDebit;
            }
        }

        return $byCurrency;
    }

    public function incomeAndExpensesByMonth(string $currency): array
    {
        $rows = DB::table('finance_journal_lines as line')
            ->join('finance_journals as journal', 'journal.id', '=', 'line.journal_id')
            ->join('finance_accounts as account', 'account.id', '=', 'line.account_id')
            ->where('journal.workspace_id', Workspace::defaultId())
            ->where('journal.status', 'posted')
            ->where('line.currency', $currency)
            ->whereIn('account.type', ['revenue', 'expense'])
            ->select('account.type', 'journal.period_key')
            ->selectRaw('SUM(line.debit_amount) as debits, SUM(line.credit_amount) as credits')
            ->groupBy('account.type', 'journal.period_key')
            ->orderBy('journal.period_key')
            ->get()
            ->groupBy('type');

        $charts = [];
        foreach (['revenue' => 'income', 'expense' => 'expenses'] as $type => $key) {
            $total = BigDecimal::zero()->toScale(2);
            $adjustments = $total;
            $months = [];

            foreach ($rows->get($type, []) as $row) {
                $debits = BigDecimal::of((string) $row->debits)->toScale(2, RoundingMode::HalfUp);
                $credits = BigDecimal::of((string) $row->credits)->toScale(2, RoundingMode::HalfUp);
                [$amount, $reduction] = $type === 'revenue' ? [$credits, $debits] : [$debits, $credits];

                $total = $total->plus($amount);
                $adjustments = $adjustments->plus($reduction);
                if ($amount->isPositive()) {
                    $months[$row->period_key] = (string) $amount;
                }
            }

            $charts[$key] = [
                'total' => (string) $total,
                'adjustments' => (string) $adjustments,
                'net' => (string) $total->minus($adjustments),
                'months' => $months,
            ];
        }

        return $charts;
    }

    public function monthlyCashBalances(string $currency, int $months): array
    {
        $today = now()->toImmutable();
        $start = $today->startOfMonth()->subMonths($months - 1);

        return $this->cashBalances($currency, $start, $today, $months, monthly: true);
    }

    public function dailyCashBalances(string $currency, int $days): array
    {
        $today = now()->toImmutable();
        $start = $today->subDays($days - 1);

        return $this->cashBalances($currency, $start, $today, $days, monthly: false);
    }

    private function cashBalances(string $currency, CarbonImmutable $start, CarbonImmutable $today, int $count, bool $monthly): array
    {
        $cash = DB::table('finance_journal_lines as l')
            ->join('finance_journals as j', 'j.id', '=', 'l.journal_id')
            ->join('finance_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('j.workspace_id', Workspace::defaultId())
            ->where('j.status', 'posted')
            ->where('a.code', '1000')
            ->where('l.currency', $currency)
            ->selectRaw('SUM(l.debit_amount) as debits, SUM(l.credit_amount) as credits');

        $opening = (clone $cash)->where('j.entry_date', '<', $start->toDateString())->first();
        $dateKey = $monthly ? 'SUBSTR(j.entry_date, 1, 7)' : 'j.entry_date';
        $entries = $cash->whereBetween('j.entry_date', [$start->toDateString(), $today->toDateString()])
            ->selectRaw($dateKey.' as date_key')->groupByRaw($dateKey)->get()->keyBy('date_key');

        if ($opening->debits === null && $entries->isEmpty()) {
            return [];
        }

        $balance = BigDecimal::of((string) ($opening->debits ?? '0'))->minus((string) ($opening->credits ?? '0'));
        $balances = [];
        if ($count === 1 && ! $monthly) {
            $balances[] = [
                'month' => 'Opening',
                'label' => $today->format('M j, Y').' opening',
                'amount' => (string) $balance->toScale(2, RoundingMode::HalfUp),
            ];
        }
        for ($offset = 0; $offset < $count; $offset++) {
            $date = $monthly ? $start->addMonths($offset) : $start->addDays($offset);
            $entry = $entries->get($date->format($monthly ? 'Y-m' : 'Y-m-d'));
            if ($entry !== null) {
                $balance = $balance->plus((string) $entry->debits)->minus((string) $entry->credits);
            }
            $balances[] = [
                'month' => $date->format($monthly ? 'M' : 'M j'),
                'label' => $date->format($monthly ? 'F Y' : 'M j, Y'),
                'amount' => (string) $balance->toScale(2, RoundingMode::HalfUp),
            ];
        }

        return $balances;
    }

    public function createExpiringExport(User $actor, string $reportType = 'summary', int $hours = 24): stdClass
    {
        $wsId = Workspace::defaultId();
        $data = $this->summaryByCurrency();
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['Currency', 'Cash Balance', 'Receivables', 'Earned Revenue', 'Deferred Revenue', 'Expenses']);
        foreach ($data as $cur => $metrics) {
            fputcsv($handle, [
                SheetFormulaEngine::sanitizeCsvExportValue($cur),
                number_format($metrics['cash_balance'], 2, '.', ''),
                number_format($metrics['receivables'], 2, '.', ''),
                number_format($metrics['earned_revenue'], 2, '.', ''),
                number_format($metrics['deferred_revenue'], 2, '.', ''),
                number_format($metrics['expenses'], 2, '.', ''),
            ]);
        }
        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        $id = (string) Str::uuid();
        $now = now()->toDateTimeString();
        DB::table('finance_export_jobs')->insert([
            'id' => $id,
            'workspace_id' => $wsId,
            'requested_by' => $actor->getKey(),
            'report_type' => $reportType,
            'format' => 'csv',
            'payload_content' => $csv,
            'expires_at' => now()->addHours($hours)->toDateTimeString(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::table('finance_export_jobs')->where('id', $id)->first();
    }

    public function downloadExport(User $actor, string $exportId): string
    {
        abort_unless($actor->can('view-staff-invoices'), 403, 'Finance export permission revoked or missing.');
        $job = DB::table('finance_export_jobs')->where('workspace_id', Workspace::defaultId())->where('id', $exportId)->firstOrFail();
        abort_if($job->expires_at <= now()->toDateTimeString(), 403, 'Finance export artifact has expired.');

        DB::table('finance_export_jobs')->where('id', $job->id)->update(['downloaded_at' => now()->toDateTimeString()]);

        return (string) ($job->payload_content ?? '');
    }

    private function mapAccountLabelToCode(string $label): string
    {
        $low = strtolower($label);
        if (str_contains($low, 'cash')) {
            return '1000';
        }
        if (str_contains($low, 'receivable')) {
            return '1100';
        }
        if (str_contains($low, 'deferred') || str_contains($low, 'unearned')) {
            return '2100';
        }
        if (str_contains($low, 'tax') || str_contains($low, 'payable')) {
            return '2200';
        }
        if (str_contains($low, 'revenue') || str_contains($low, 'income')) {
            return '4000';
        }

        return '5000';
    }
}
