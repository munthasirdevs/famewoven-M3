@extends('admin.layouts.app')

@section('title', 'Finance System — General Ledger & Reconciliation')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4 border-b border-[#1E241B] pb-4">
        <div>
            <h1 class="text-2xl font-semibold text-[#F2F5EC]">Finance System</h1>
            <p class="mt-1 text-sm text-[#9AA391]">Balanced double-entry ledger, expense approval separation, period locks, multi-currency FX isolation &amp; bank reconciliation. Recording only — no automatic fund disbursement.</p>
        </div>
        <div class="flex gap-2">
            <form method="POST" action="{{ route('admin.finance.sync-invoices') }}">
                @csrf
                <button class="rounded-lg border border-[#262E22] bg-[#141A10] px-3 py-1.5 text-xs text-[#F2F5EC] hover:border-[#D4F54F]">Sync Invoice Events</button>
            </form>
            <form method="POST" action="{{ route('admin.finance.exports.create') }}">
                @csrf
                <button class="rounded-lg bg-[#D4F54F] px-3 py-1.5 text-xs font-semibold text-[#080A07]">Download Multi-Currency Report</button>
            </form>
        </div>
    </div>

    @if(session('status'))
        <div class="rounded-lg border border-[#D4F54F]/40 bg-[#141A10] px-4 py-2.5 text-sm text-[#D4F54F]">{{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="rounded-lg border border-red-500/40 bg-red-950/40 px-4 py-2.5 text-sm text-red-200">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
        @forelse($summary as $cur => $m)
            <div class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-4 space-y-1">
                <div class="text-xs font-semibold text-[#D4F54F]">{{ $cur }} Ledger</div>
                <div class="text-sm text-[#F2F5EC]">Cash: {{ number_format($m['cash_balance'], 2) }} {{ $cur }}</div>
                <div class="text-xs text-[#9AA391]">Receivables: {{ number_format($m['receivables'], 2) }}</div>
                <div class="text-xs text-[#9AA391]">Earned: {{ number_format($m['earned_revenue'], 2) }} &middot; Deferred: {{ number_format($m['deferred_revenue'], 2) }}</div>
                <div class="text-xs text-[#9AA391]">Expenses: {{ number_format($m['expenses'], 2) }}</div>
            </div>
        @empty
            <div class="col-span-full rounded-xl border border-[#1E241B] bg-[#0E120C] p-5 text-sm text-[#9AA391]">No posted ledger journals yet. Sync invoice events or post an expense.</div>
        @endforelse
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <form method="POST" action="{{ route('admin.finance.expenses.store') }}" class="min-w-0 rounded-xl border border-[#1E241B] bg-[#0E120C] p-4 space-y-3">
            @csrf
            <h2 class="text-sm font-medium text-[#F2F5EC]">Submit Expense / Asset / Draw</h2>
            <div class="grid min-w-0 grid-cols-1 gap-2 sm:grid-cols-2 text-xs [&>input]:min-w-0 [&>select]:min-w-0">
                <input name="vendor_name" type="text" required placeholder="Vendor / Supplier" class="rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-[#F2F5EC]">
                <select name="category_kind" class="rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-[#F2F5EC]">
                    <option value="expense">Operating Expense (5000)</option>
                    <option value="asset">Equipment / Asset (1200)</option>
                    <option value="loan_repayment">Loan Repayment (2000)</option>
                    <option value="owner_draw">Owner Draw (3000)</option>
                </select>
                <input name="incurred_date" type="date" value="{{ now()->toDateString() }}" required class="rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-[#F2F5EC]">
                <div class="flex gap-1.5">
                    <input name="currency" type="text" value="USD" maxlength="3" required class="w-16 rounded border border-[#262E22] bg-[#080A07] px-2 py-1.5 text-[#F2F5EC]">
                    <input name="amount" type="number" step="0.01" min="0.01" required placeholder="Amount" class="min-w-0 flex-1 rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-[#F2F5EC]">
                </div>
            </div>
            <div class="flex flex-col gap-2 text-xs sm:flex-row">
                <input name="description" type="text" required placeholder="Description &amp; evidence note" class="min-w-0 w-full flex-1 rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-[#F2F5EC]">
                <button type="submit" class="rounded bg-[#D4F54F] px-3 py-1.5 font-semibold text-[#080A07]">Submit</button>
            </div>
        </form>

        <div class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-4 space-y-2">
            <h2 class="text-sm font-medium text-[#F2F5EC]">Expenses Queue</h2>
            <ul class="max-h-48 space-y-2 overflow-y-auto text-xs">
                @forelse($expenses as $exp)
                    <li class="flex items-center justify-between border-b border-[#1E241B] pb-1.5">
                        <span class="text-[#F2F5EC]">{{ $exp->expense_number }} &middot; {{ $exp->vendor_name }} ({{ $exp->category_kind }}: {{ $exp->amount }} {{ $exp->currency }}) — {{ $exp->status }}</span>
                        @if(in_array($exp->status, ['draft', 'submitted']))
                            <form method="POST" action="{{ route('admin.finance.expenses.approve', $exp->id) }}" class="flex gap-1">
                                @csrf
                                <button class="rounded border border-[#262E22] bg-[#141A10] px-2 py-0.5 text-[#D4F54F]">Approve</button>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="text-[#9AA391]">No expenses submitted yet.</li>
                @endforelse
            </ul>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-4 space-y-2">
            <h2 class="text-sm font-medium text-[#F2F5EC]">Accounting Periods</h2>
            <ul class="space-y-2 text-xs">
                @foreach($periods as $p)
                    <li class="flex flex-wrap items-center justify-between gap-2 border-b border-[#1E241B] pb-1.5">
                        <span class="text-[#F2F5EC]">{{ $p->period_key }} ({{ $p->status }})</span>
                        @if($p->status !== 'closed')
                            <form method="POST" action="{{ route('admin.finance.periods.close', $p->period_key) }}">
                                @csrf
                                <button class="text-amber-300 hover:underline">Lock Period</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('admin.finance.periods.reopen', $p->period_key) }}" class="flex gap-1">
                                @csrf
                                <input name="reason" type="text" required placeholder="Audit reason to reopen" class="rounded border border-[#262E22] bg-[#080A07] px-2 py-0.5 text-[#F2F5EC]">
                                <button class="text-[#D4F54F] hover:underline">Reopen</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>

        <div class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-4 space-y-2">
            <h2 class="text-sm font-medium text-[#F2F5EC]">Recent Posted Journals</h2>
            <ul class="max-h-48 space-y-1.5 overflow-y-auto text-xs">
                @foreach($journals as $j)
                    <li class="flex justify-between border-b border-[#1E241B] pb-1">
                        <span class="text-[#F2F5EC]">{{ $j->journal_number }} — {{ $j->description }}</span>
                        <span class="text-[#9AA391]">{{ $j->entry_date }} ({{ $j->original_currency }})</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</div>
@endsection
