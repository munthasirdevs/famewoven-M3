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
        <div class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-4">
            <h2 class="text-sm font-medium text-[#F2F5EC]">Accounting Periods</h2>
            <ul class="mt-2 space-y-2 text-xs">
                @foreach($periods as $p)
                    <li class="flex items-center justify-between border-b border-[#1E241B] pb-1.5">
                        <span class="text-[#F2F5EC]">{{ $p->period_key }} ({{ $p->status }})</span>
                        @if($p->status !== 'closed')
                            <form method="POST" action="{{ route('admin.finance.periods.close', $p->period_key) }}">
                                @csrf
                                <button class="text-amber-300 hover:underline">Lock Period</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>

        <div class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-4">
            <h2 class="text-sm font-medium text-[#F2F5EC]">Recent Posted Journals</h2>
            <ul class="mt-2 space-y-1.5 text-xs">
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
