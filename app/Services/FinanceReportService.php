<?php

namespace App\Services;

use App\Models\Workspace;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

final class FinanceReportService
{
    public function currencies(int $workspaceId): array
    {
        $currencies = DB::table('finance_journals')
            ->where('workspace_id', $workspaceId)->where('status', 'posted')
            ->distinct()->orderBy('original_currency')->pluck('original_currency')->all();

        return $currencies ?: ['USD', 'BDT'];
    }

    public function build(int $workspaceId, string $currency, string $from, string $to): array
    {
        $accounts = DB::table('finance_journal_lines as line')
            ->join('finance_journals as journal', 'journal.id', '=', 'line.journal_id')
            ->join('finance_accounts as account', 'account.id', '=', 'line.account_id')
            ->where('journal.workspace_id', $workspaceId)->where('account.workspace_id', $workspaceId)
            ->where('journal.status', 'posted')->where('line.currency', $currency)
            ->where('journal.entry_date', '<=', $to)
            ->select('account.code', 'account.name', 'account.type')
            ->selectRaw('SUM(CASE WHEN journal.entry_date < ? THEN line.debit_amount - line.credit_amount ELSE 0 END) as opening', [$from])
            ->selectRaw('SUM(CASE WHEN journal.entry_date >= ? THEN line.debit_amount ELSE 0 END) as debits', [$from])
            ->selectRaw('SUM(CASE WHEN journal.entry_date >= ? THEN line.credit_amount ELSE 0 END) as credits', [$from])
            ->groupBy('account.code', 'account.name', 'account.type')->orderBy('account.code')->get();

        $zero = BigDecimal::zero()->toScale(2);
        $types = ['revenue', 'expense', 'asset', 'liability', 'equity'];
        $byType = array_fill_keys($types, []);
        $totals = array_fill_keys($types, $zero);
        $accumulatedEarnings = $zero;
        $openingEquity = $equityMovement = $zero;
        $cashOpening = $cashIn = $cashOut = $zero;
        $trialRows = [];
        $trialTotals = array_fill(0, 4, $zero);

        foreach ($accounts as $account) {
            $opening = self::decimal($account->opening);
            $debits = self::decimal($account->debits);
            $credits = self::decimal($account->credits);
            $movement = $debits->minus($credits);
            $closing = $opening->plus($movement);
            $label = $account->code.'  '.$account->name;
            $type = $account->type;

            if ($type === 'revenue' || $type === 'expense') {
                $accumulatedEarnings = $accumulatedEarnings->minus($closing);
                $openingEquity = $openingEquity->minus($opening);
                $balance = $type === 'revenue' ? $movement->negated() : $movement;
            } else {
                $balance = $type === 'asset' ? $closing : $closing->negated();
            }
            if ($type === 'equity') {
                $openingEquity = $openingEquity->minus($opening);
                $equityMovement = $equityMovement->minus($movement);
            }
            if (isset($byType[$type]) && ! $balance->isZero()) {
                $byType[$type][] = self::row($label, $balance);
                $totals[$type] = $totals[$type]->plus($balance);
            }
            if ($account->code === '1000') {
                [$cashOpening, $cashIn, $cashOut] = [$opening, $debits, $credits];
            }

            $trialAmounts = [
                $debits,
                $credits,
                $closing->isPositive() ? $closing : $zero,
                $closing->isNegative() ? $closing->abs() : $zero,
            ];
            foreach ($trialAmounts as $index => $value) {
                $trialTotals[$index] = $trialTotals[$index]->plus($value);
            }
            $trialRows[] = self::row($label, ...$trialAmounts);
        }

        $profit = $totals['revenue']->minus($totals['expense']);
        $equity = $totals['equity']->plus($accumulatedEarnings);
        $liabilitiesAndEquity = $totals['liability']->plus($equity);
        $difference = $totals['asset']->minus($liabilitiesAndEquity);
        $netCash = $cashIn->minus($cashOut);
        $closingCash = $cashOpening->plus($netCash);

        $statements = [
            [
                'title' => 'Profit and loss',
                'detail' => 'Revenue and operating expenses posted during the selected period.',
                'columns' => ['Account', 'Amount'],
                'rows' => [
                    ...$byType['revenue'],
                    self::total('Total revenue', $totals['revenue']),
                    ...$byType['expense'],
                    self::total('Total expenses', $totals['expense']),
                    self::total('Net income', $profit),
                ],
            ],
            [
                'title' => 'Balance sheet',
                'detail' => 'Asset, liability and equity balances as of '.$to.'.',
                'columns' => ['Account', 'Closing balance'],
                'rows' => [
                    ...$byType['asset'],
                    self::total('Total assets', $totals['asset']),
                    ...$byType['liability'],
                    self::total('Total liabilities', $totals['liability']),
                    ...$byType['equity'],
                    self::row('Accumulated earnings', $accumulatedEarnings),
                    self::total('Total equity', $equity),
                    self::total('Total liabilities and equity', $liabilitiesAndEquity),
                    self::row('Balance sheet difference', $difference),
                ],
            ],
            [
                'title' => 'Cash flow',
                'detail' => 'Receipts and payments posted to Cash & Bank, account 1000.',
                'columns' => ['Cash movement', 'Amount'],
                'rows' => [
                    self::row('Opening cash and bank', $cashOpening),
                    self::row('Cash received', $cashIn),
                    self::row('Cash paid', $cashOut->negated()),
                    self::total('Net cash movement', $netCash),
                    self::total('Closing cash and bank', $closingCash),
                ],
            ],
            [
                'title' => 'Changes in equity',
                'detail' => 'Opening equity, direct equity postings, and earnings for the selected period.',
                'columns' => ['Equity movement', 'Amount'],
                'rows' => [
                    self::row('Opening equity', $openingEquity),
                    self::row('Equity transactions', $equityMovement),
                    self::row('Net income for the period', $profit),
                    self::total('Closing equity', $equity),
                ],
            ],
            [
                'title' => 'Trial balance',
                'detail' => 'Debits and credits for the selected period, with closing balances at the report date.',
                'columns' => ['Account', 'Period debit', 'Period credit', 'Closing debit', 'Closing credit'],
                'rows' => [...$trialRows, self::total('Ledger totals', ...$trialTotals)],
            ],
        ];

        return [
            'company' => Workspace::query()->findOrFail($workspaceId, ['name'])->name,
            'currency' => $currency,
            'from' => $from,
            'to' => $to,
            'metrics' => [
                ['Net income', self::format($profit)],
                ['Closing cash', self::format($closingCash)],
                ['Total assets', self::format($totals['asset'])],
            ],
            'statements' => $statements,
            'notes' => [
                'This management report uses posted journal entries in their original currency.',
                'Profit and loss covers the selected dates. Balance sheet and closing trial balance include posted activity through the report end date.',
            ],
        ];
    }

    private static function decimal(string|int|float $amount): BigDecimal
    {
        return BigDecimal::of((string) $amount)->toScale(2, RoundingMode::HalfUp);
    }

    private static function row(string $label, BigDecimal ...$amounts): array
    {
        return [
            'cells' => [$label, ...array_map(self::format(...), $amounts)],
            'total' => false,
        ];
    }

    private static function total(string $label, BigDecimal ...$amounts): array
    {
        return ['total' => true] + self::row($label, ...$amounts);
    }

    private static function format(BigDecimal $amount): string
    {
        [$whole, $fraction] = explode('.', (string) $amount);

        return preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole).'.'.$fraction;
    }
}
