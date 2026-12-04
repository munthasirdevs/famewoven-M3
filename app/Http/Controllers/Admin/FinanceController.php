<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\FinanceReportService;
use App\Services\FinanceService;
use App\Support\FinanceReportPdfGenerator;
use App\Support\InvoiceWorkspace;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class FinanceController extends Controller
{
    private const MONTHLY_RANGES = ['3m' => 3, '6m' => 6, '1y' => 12];

    private const DAILY_RANGES = ['1d' => 1, '1w' => 7, '1m' => 30];

    private const EXPENSE_STATUSES = ['draft', 'submitted', 'approved', 'rejected', 'posted', 'reversed'];

    public function __construct(
        private readonly FinanceService $finance,
        private readonly FinanceReportService $reports,
    ) {}

    public function index(Request $request): View
    {
        $wsId = Workspace::defaultId();
        $currentMonth = now()->format('Y-m');
        $this->finance->ensureChartAndPeriod($wsId, $currentMonth);
        $summary = $this->finance->summaryByCurrency();
        ksort($summary);
        $currency = $request->query('currency');
        if (! is_string($currency) || ! array_key_exists($currency, $summary)) {
            $currency = isset($summary['USD']) ? 'USD' : array_key_first($summary);
        }
        $range = $request->query('range', '1y');
        if (! is_string($range) || ! isset((self::MONTHLY_RANGES + self::DAILY_RANGES)[$range])) {
            $range = '1y';
        }
        $activity = $request->query('activity', 'all');
        if (! in_array($activity, ['all', 'in', 'out'], true)) {
            $activity = 'all';
        }

        return view('admin.finance.index', [
            'currentPeriod' => DB::table('finance_periods')->where('workspace_id', $wsId)->where('period_key', $currentMonth)->first(),
            'journals' => $this->recentJournals($wsId, 4, $activity, withCashMovement: true),
            'activity' => $activity,
            'summary' => $summary,
            'currency' => $currency,
            'range' => $range,
            'incomeAndExpenses' => $currency === null ? [] : $this->finance->incomeAndExpensesByMonth($currency),
            'cashTrend' => match (true) {
                $currency === null => [],
                isset(self::DAILY_RANGES[$range]) => $this->finance->dailyCashBalances($currency, self::DAILY_RANGES[$range]),
                default => $this->finance->monthlyCashBalances($currency, self::MONTHLY_RANGES[$range]),
            },
        ]);
    }

    public function section(Request $request, string $section): View
    {
        $wsId = Workspace::defaultId();
        if (in_array($section, ['journals', 'periods'], true)) {
            $this->finance->ensureChartAndPeriod($wsId, now()->format('Y-m'));
        }

        $data = match ($section) {
            'journals' => [
                'journals' => $this->recentJournals($wsId, 25),
                'accounts' => DB::table('finance_accounts')->where('workspace_id', $wsId)->where('is_active', true)->orderBy('code')->get(['code', 'name']),
            ],
            'income' => $this->activity($request, $wsId, 'revenue'),
            'expenses' => $this->activity($request, $wsId, 'expense') + $this->expenseQueue($request, $wsId),
            'pending' => $this->pending($wsId),
            'periods' => [
                'periods' => DB::table('finance_periods')->where('workspace_id', $wsId)->orderByDesc('period_key')->get(),
            ],
            'bank' => [
                'imports' => DB::table('finance_bank_imports')->where('workspace_id', $wsId)
                    ->orderByDesc('committed_at')->orderByDesc('id')->limit(25)->get(),
                'bankLines' => DB::table('finance_bank_lines as line')
                    ->join('finance_bank_imports as statement', 'statement.id', '=', 'line.import_id')
                    ->where('line.workspace_id', $wsId)->where('statement.workspace_id', $wsId)
                    ->orderByDesc('line.tx_date')->orderByDesc('line.id')->limit(25)
                    ->get(['line.*', 'statement.bank_account_name', 'statement.currency']),
            ],
            'reports' => $this->report($request, $wsId),
        };

        return view('admin.finance.index', ['section' => $section, ...$data]);
    }

    public function downloadReportPdf(Request $request): Response
    {
        ['report' => $report] = $this->report($request, Workspace::defaultId());
        $currency = preg_replace('/[^A-Z0-9]/', '-', strtoupper($report['currency']));
        $filename = 'famewoven-financial-report-'.$currency.'-'.$report['from'].'-to-'.$report['to'].'.pdf';

        return response(FinanceReportPdfGenerator::render($report), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function report(Request $request, int $workspaceId): array
    {
        try {
            $dates = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
            $to = $dates['to'] ?? now()->toDateString();
            $from = $dates['from'] ?? substr($to, 0, 4).'-01-01';
            if ($from > $to) {
                throw ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
            }
        } catch (ValidationException $error) {
            throw $error->redirectTo(route('admin.finance.section', 'reports'));
        }

        $currencies = $this->reports->currencies($workspaceId);
        $currency = $this->selectedCurrency($request, $currencies);

        return [
            'currencies' => $currencies,
            'currency' => $currency,
            'report' => $this->reports->build($workspaceId, $currency, $from, $to),
        ];
    }

    private function activity(Request $request, int $workspaceId, string $type): array
    {
        $currencies = $this->reports->currencies($workspaceId);
        $filters = $this->listFilters($request, $type === 'revenue' ? 'income' : 'expenses', $currencies);
        $currency = $this->selectedCurrency($request, $currencies);
        $movement = $type === 'revenue' ? 'line.credit_amount - line.debit_amount' : 'line.debit_amount - line.credit_amount';
        $amount = 'ROUND(SUM('.$movement.'), 2)';
        $entries = DB::table('finance_journal_lines as line')
            ->join('finance_journals as journal', 'journal.id', '=', 'line.journal_id')
            ->join('finance_accounts as account', 'account.id', '=', 'line.account_id')
            ->where('journal.workspace_id', $workspaceId)->where('account.workspace_id', $workspaceId)
            ->where('journal.status', 'posted')->where('line.currency', $currency)->where('account.type', $type)
            ->select('journal.id', 'journal.journal_number', 'journal.entry_date', 'journal.description')
            ->selectRaw($amount.' as amount')
            ->groupBy('journal.id', 'journal.journal_number', 'journal.entry_date', 'journal.description')
            ->havingRaw($amount.' <> 0')
            ->when(isset($filters['from']), fn (Builder $query) => $query->where('journal.entry_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $query) => $query->where('journal.entry_date', '<=', $filters['to']))
            ->when(isset($filters['min_amount']), fn (Builder $query) => $query->havingRaw($amount.' >= CAST(? AS DECIMAL(16, 2))', [$filters['min_amount']]))
            ->when(isset($filters['max_amount']), fn (Builder $query) => $query->havingRaw($amount.' <= CAST(? AS DECIMAL(16, 2))', [$filters['max_amount']]));

        if (isset($filters['q'])) {
            $entries->where(function (Builder $search) use ($filters, $type, $workspaceId): void {
                $this->searchListColumns($search, $filters['q'], 'journal.description', 'journal.journal_number');
                if ($type === 'expense') {
                    $search->orWhereExists(function (Builder $expense) use ($filters, $workspaceId): void {
                        $expense->selectRaw('1')->from('finance_expenses as expense')
                            ->where('expense.workspace_id', $workspaceId)
                            ->whereColumn('expense.id', 'journal.source_id')
                            ->whereColumn('expense.posted_journal_id', 'journal.id')
                            ->where(fn (Builder $text) => $this->searchListColumns($text, $filters['q'],
                                'expense.description', 'expense.expense_number', 'expense.receipt_reference', 'expense.vendor_name'));
                    });
                }
            });
        }

        return [
            'currencies' => $currencies,
            'currency' => $currency,
            'postedFilters' => $filters,
            'postedActivity' => $entries->orderByDesc('journal.entry_date')->orderByDesc('journal.id')
                ->simplePaginate(15)->withQueryString()->fragment('finance-posted-list'),
            'incomeAndExpenses' => $this->finance->incomeAndExpensesByMonth($currency),
        ];
    }

    private function expenseQueue(Request $request, int $workspaceId): array
    {
        $expenses = DB::table('finance_expenses')->where('workspace_id', $workspaceId);
        $currencies = (clone $expenses)->distinct()->orderBy('currency')->pluck('currency')->all();
        $filters = $this->listFilters($request, 'expenses', $currencies, 'queue_');

        if (isset($filters['queue_q'])) {
            $expenses->where(fn (Builder $text) => $this->searchListColumns($text, $filters['queue_q'],
                'description', 'expense_number', 'receipt_reference', 'vendor_name'));
        }

        foreach ([
            'queue_currency' => ['currency', '='],
            'queue_status' => ['status', '='],
            'queue_category' => ['category_kind', '='],
            'queue_from' => ['incurred_date', '>='],
            'queue_to' => ['incurred_date', '<='],
            'queue_min_amount' => ['amount', '>='],
            'queue_max_amount' => ['amount', '<='],
        ] as $key => [$column, $operator]) {
            if (isset($filters[$key])) {
                $expenses->where($column, $operator, $filters[$key]);
            }
        }

        return [
            'queueCurrencies' => $currencies,
            'queueFilters' => $filters,
            'expenseStatuses' => self::EXPENSE_STATUSES,
            'expenseCategories' => FinanceService::EXPENSE_KINDS,
            'expenses' => $expenses->latest()->orderByDesc('id')
                ->simplePaginate(15, pageName: 'queue_page')->withQueryString()->fragment('finance-expense-queue'),
        ];
    }

    private function listFilters(Request $request, string $section, array $currencies, string $prefix = ''): array
    {
        $amountRules = ['bail', 'nullable', 'numeric', 'decimal:0,2', $prefix === ''
            ? 'between:-99999999999999.99,99999999999999.99'
            : 'between:0,999999999999.99'];
        $rules = [
            'q' => ['nullable', 'string', 'max:160'],
            'currency' => ['nullable', 'string', Rule::in($currencies)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['bail', 'nullable', 'date_format:Y-m-d', Rule::when($request->filled($prefix.'from'), 'after_or_equal:'.$prefix.'from')],
            'min_amount' => $amountRules,
            'max_amount' => [...$amountRules, Rule::when($request->filled($prefix.'min_amount'), 'gte:'.$prefix.'min_amount')],
        ];
        $attributes = ['q' => 'search', 'currency' => 'currency', 'from' => 'start date', 'to' => 'end date',
            'min_amount' => 'minimum amount', 'max_amount' => 'maximum amount'];
        if ($prefix !== '') {
            $rules['status'] = ['nullable', 'string', Rule::in(self::EXPENSE_STATUSES)];
            $rules['category'] = ['nullable', 'string', Rule::in(FinanceService::EXPENSE_KINDS)];
            $attributes += ['status' => 'approval status', 'category' => 'category'];
        }
        $keys = array_map(fn (string $key) => $prefix.$key, array_keys($rules));

        try {
            $filters = $request->validate(array_combine($keys, $rules), attributes: array_combine($keys, $attributes));
        } catch (ValidationException $error) {
            throw $error->redirectTo(route('admin.finance.section', $section));
        }

        return array_filter($filters, static fn ($value) => $value !== null && $value !== '');
    }

    private function searchListColumns(Builder $query, string $search, string ...$columns): void
    {
        $pattern = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        foreach ($columns as $column) {
            $query->orWhereRaw("LOWER({$column}) LIKE ? ESCAPE '!'", [$pattern]);
        }
    }

    private function selectedCurrency(Request $request, array $currencies): string
    {
        $currency = $request->query('currency');

        return in_array($currency, $currencies, true)
            ? $currency
            : (in_array('USD', $currencies, true) ? 'USD' : $currencies[0]);
    }

    private function pending(int $workspaceId): array
    {
        $asOf = now()->toDateTimeString();
        $scope = InvoiceWorkspace::scope(null, $asOf);
        $outstanding = InvoiceWorkspace::filter($scope, ['state' => 'outstanding'], $asOf);

        return [
            'pendingExpenses' => DB::table('finance_expenses')->where('workspace_id', $workspaceId)
                ->whereIn('status', ['draft', 'submitted'])->latest()->orderByDesc('id')
                ->simplePaginate(12, pageName: 'expenses_page')->withQueryString(),
            'openInvoices' => InvoiceWorkspace::page($outstanding, [], $asOf)->withQueryString(),
            'unmatchedBankLines' => DB::table('finance_bank_lines as line')
                ->join('finance_bank_imports as statement', 'statement.id', '=', 'line.import_id')
                ->where('line.workspace_id', $workspaceId)->where('statement.workspace_id', $workspaceId)
                ->where('line.reconcile_status', 'unmatched')->orderByDesc('line.tx_date')->orderByDesc('line.id')
                ->simplePaginate(12, ['line.*', 'statement.bank_account_name', 'statement.currency'], 'bank_page')->withQueryString(),
        ];
    }

    private function recentJournals(int $workspaceId, int $limit, string $activity = 'all', bool $withCashMovement = false): Collection
    {
        $journals = DB::table('finance_journals')->where('workspace_id', $workspaceId)->where('status', 'posted')
            ->orderByDesc('posted_at')->orderByDesc('entry_date')->orderByDesc('id')->limit($limit);
        if ($activity === 'all' && ! $withCashMovement) {
            return $journals->get();
        }

        $cashLines = DB::table('finance_journal_lines as line')
            ->join('finance_accounts as account', 'account.id', '=', 'line.account_id')
            ->where('account.workspace_id', $workspaceId)->where('account.code', '1000');

        if ($withCashMovement) {
            $journals->select('finance_journals.*')->selectSub(
                (clone $cashLines)->whereColumn('line.journal_id', 'finance_journals.id')
                    ->selectRaw('SUM(line.debit_amount - line.credit_amount)'),
                'cash_movement',
            );
        }
        if ($activity !== 'all') {
            $cashMovements = $cashLines->select('line.journal_id')->groupBy('line.journal_id');
            $cashMovements->havingRaw($activity === 'in'
                ? 'SUM(line.debit_amount) > SUM(line.credit_amount)'
                : 'SUM(line.credit_amount) > SUM(line.debit_amount)');
            $journals->whereIn('id', $cashMovements);
        }

        return $journals->get();
    }

    public function syncInvoices(Request $request): RedirectResponse
    {
        $count = $this->finance->syncInvoiceLedgerEvents($request->user());

        return back()->with('status', "Synced {$count} invoice ledger events into balanced double-entry journals.");
    }

    public function postJournal(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'entry_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'original_currency' => ['nullable', 'string', 'size:3'],
            'reporting_currency' => ['nullable', 'string', 'size:3'],
            'fx_rate' => ['nullable', 'numeric', 'gt:0'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_code' => ['required', 'string', 'max:24'],
            'lines.*.debit' => ['required', 'numeric', 'min:0'],
            'lines.*.credit' => ['required', 'numeric', 'min:0'],
        ]);

        $this->finance->postBalancedJournal($request->user(), $validated);

        return back()->with('status', 'Balanced journal entry posted.');
    }

    public function storeExpense(Request $request): RedirectResponse
    {
        $fromEditor = $request->input('register_entry_type') === 'expense';
        $editor = $fromEditor ? route('admin.invoices.create', ['entry_type' => 'expense']) : null;
        $markPaid = $request->input('payment_state') === 'paid';
        $amountRules = ['required', 'numeric', 'gt:0'];
        if ($markPaid) {
            $amountRules[] = 'decimal:0,2';
            $amountRules[] = 'max:999999999999.99';
        }

        try {
            $validated = $request->validate([
                'vendor_name' => ['required', 'string', 'max:160'],
                'category_kind' => ['required', 'string', 'in:expense,asset,loan_repayment,owner_draw'],
                'incurred_date' => ['required', 'date'],
                'currency' => ['nullable', 'string', 'size:3'],
                'amount' => $amountRules,
                'description' => ['required', 'string', 'max:255'],
                'payment_state' => ['nullable', 'string', 'in:pending,paid'],
                'register_entry_type' => ['nullable', 'string', 'in:expense'],
            ]);

            $actor = $request->user();
            $expense = DB::transaction(function () use ($actor, $validated, $markPaid) {
                $expense = $this->finance->createExpense($actor, $validated);

                return $markPaid && ! $expense->requires_dual_approval
                    ? $this->finance->approveAndPostExpense($actor, $expense->id)
                    : $expense;
            }, 3);
        } catch (ValidationException $exception) {
            throw $editor === null ? $exception : $exception->redirectTo($editor);
        } catch (HttpExceptionInterface $exception) {
            if ($editor === null || $request->expectsJson() || $exception->getStatusCode() !== 409) {
                throw $exception;
            }

            return redirect()->to($editor)->withInput()->withErrors(['payment_state' => $exception->getMessage()]);
        }

        $status = match (true) {
            $expense->status === 'posted' => 'Expense recorded as paid and posted to the ledger.',
            $markPaid => 'Expense submitted. A second approver is required before it can be posted as paid.',
            default => 'Expense submitted for approval.',
        };

        return ($fromEditor ? redirect()->to(InvoiceWorkspace::registerReturnUrl('expense', null)) : back())->with('status', $status);
    }

    public function approveExpense(Request $request, string $expense): RedirectResponse
    {
        $register = $request->has('register_entry_type')
            ? InvoiceWorkspace::registerReturnUrl($request->input('register_entry_type'), $request->input('register_payment'))
            : null;
        try {
            $validated = $request->validate(['sole_owner_override_reason' => ['nullable', 'string', 'max:255']]);
            $this->finance->approveAndPostExpense($request->user(), $expense, $validated['sole_owner_override_reason'] ?? null);
        } catch (ValidationException $exception) {
            throw $register === null ? $exception : $exception->redirectTo($register);
        } catch (HttpExceptionInterface $exception) {
            if ($register === null || $request->expectsJson() || $exception->getStatusCode() !== 409) {
                throw $exception;
            }

            return redirect()->to($register)->withErrors(['expense' => $exception->getMessage()]);
        }

        return ($register === null ? back() : redirect()->to($register))
            ->with('status', 'Expense approved and posted to double-entry ledger.');
    }

    public function closePeriod(Request $request, string $period): RedirectResponse
    {
        $this->finance->closePeriod($request->user(), $period);

        return back()->with('status', "Accounting period {$period} locked.");
    }

    public function reopenPeriod(Request $request, string $period): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->finance->reopenPeriod($request->user(), $period, $validated['reason']);

        return back()->with('status', "Accounting period {$period} formally reopened.");
    }

    public function importBank(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'bank_account_name' => ['required', 'string', 'max:120'],
            'currency' => ['required', 'string', 'size:3'],
            'opening_balance' => ['required', 'numeric'],
            'closing_balance' => ['required', 'numeric'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.tx_date' => ['required', 'date'],
            'rows.*.description' => ['required', 'string', 'max:255'],
            'rows.*.amount' => ['required', 'numeric'],
            'rows.*.reference' => ['nullable', 'string', 'max:120'],
        ]);

        $res = $this->finance->importBankStatement(
            $request->user(),
            $validated['bank_account_name'],
            $validated['currency'],
            (string) $validated['opening_balance'],
            (string) $validated['closing_balance'],
            $validated['rows']
        );

        return back()->with('status', "Imported {$res['inserted']} bank lines ({$res['duplicates_skipped']} duplicates skipped).");
    }

    public function createExport(Request $request): RedirectResponse
    {
        $job = $this->finance->createExpiringExport($request->user());

        return redirect()->route('admin.finance.exports.download', $job->id);
    }

    public function downloadExport(Request $request, string $export): Response
    {
        $csv = $this->finance->downloadExport($request->user(), $export);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="finance-summary-'.$export.'.csv"',
        ]);
    }
}
