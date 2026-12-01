<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\FinanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class FinanceController extends Controller
{
    public function __construct(private readonly FinanceService $finance) {}

    public function index(Request $request): View
    {
        $wsId = Workspace::defaultId();
        $this->finance->ensureChartAndPeriod($wsId, now()->format('Y-m'));

        return view('admin.finance.index', [
            'accounts' => DB::table('finance_accounts')->where('workspace_id', $wsId)->orderBy('code')->get(),
            'periods' => DB::table('finance_periods')->where('workspace_id', $wsId)->orderByDesc('period_key')->get(),
            'journals' => DB::table('finance_journals')->where('workspace_id', $wsId)->orderByDesc('posted_at')->limit(25)->get(),
            'expenses' => DB::table('finance_expenses')->where('workspace_id', $wsId)->orderByDesc('created_at')->limit(25)->get(),
            'summary' => $this->finance->summaryByCurrency(),
            'bankLines' => DB::table('finance_bank_lines')->where('workspace_id', $wsId)->orderByDesc('tx_date')->limit(25)->get(),
        ]);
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
        $validated = $request->validate([
            'vendor_name' => ['required', 'string', 'max:160'],
            'category_kind' => ['required', 'string', 'in:expense,asset,loan_repayment,owner_draw'],
            'incurred_date' => ['required', 'date'],
            'currency' => ['nullable', 'string', 'size:3'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'description' => ['required', 'string', 'max:255'],
        ]);

        $this->finance->createExpense($request->user(), $validated);

        return back()->with('status', 'Expense submitted for approval.');
    }

    public function approveExpense(Request $request, string $expense): RedirectResponse
    {
        $this->finance->approveAndPostExpense(
            $request->user(),
            $expense,
            $request->input('sole_owner_override_reason')
        );

        return back()->with('status', 'Expense approved and posted to double-entry ledger.');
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
