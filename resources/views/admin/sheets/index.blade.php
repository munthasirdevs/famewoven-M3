@extends('admin.layouts.app')

@section('title', 'Sheets & Workbooks')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4 border-b border-[#1E241B] pb-4">
        <div>
            <h1 class="text-2xl font-semibold text-[#F2F5EC]">Sheets & Workbooks</h1>
            <p class="mt-1 text-sm text-[#9AA391]">Controlled dark-mode workbooks with protected tabs, formula engine, revision safety, and safe CSV export.</p>
        </div>
    </div>

    @if(session('status'))
        <div class="rounded-lg border border-[#D4F54F]/40 bg-[#141A10] px-4 py-3 text-sm text-[#D4F54F]">
            {{ session('status') }}
        </div>
    @endif

    <form method="POST" action="{{ route('admin.sheets.store') }}" class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-5">
        @csrf
        <h2 class="text-sm font-medium uppercase tracking-wider text-[#9AA391]">Create Workbook</h2>
        <div class="mt-3 grid gap-3 sm:grid-cols-3">
            <div class="sm:col-span-2">
                <label for="wb-title" class="sr-only">Workbook title</label>
                <input id="wb-title" name="title" type="text" required placeholder="e.g. Q4 Client Revenue Ledger"
                       class="w-full rounded-lg border border-[#262E22] bg-[#080A07] px-3 py-2 text-sm text-[#F2F5EC] placeholder-[#9AA391]/60 focus:border-[#D4F54F] focus:outline-none">
            </div>
            <div class="flex gap-2">
                <label for="wb-cap" class="sr-only">Cell limit</label>
                <input id="wb-cap" name="capacity_max_cells" type="number" min="10" max="100000" value="10000"
                       class="w-28 rounded-lg border border-[#262E22] bg-[#080A07] px-3 py-2 text-sm text-[#F2F5EC] focus:border-[#D4F54F] focus:outline-none">
                <button type="submit"
                        class="flex-1 rounded-lg bg-[#D4F54F] px-4 py-2 text-sm font-semibold text-[#080A07] hover:bg-[#e1fb75] focus:outline-none focus:ring-2 focus:ring-[#D4F54F]">
                    New Workbook
                </button>
            </div>
        </div>
    </form>

    <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        @forelse($workbooks as $wb)
            <a href="{{ route('admin.sheets.show', ['workbook' => $wb->id]) }}"
               class="block rounded-xl border border-[#1E241B] bg-[#0E120C] p-5 transition hover:border-[#D4F54F]/60 focus:outline-none focus:ring-2 focus:ring-[#D4F54F]">
                <div class="flex items-start justify-between gap-2">
                    <h3 class="font-semibold text-[#F2F5EC]">{{ $wb->title }}</h3>
                    @if($wb->archived_at)
                        <span class="rounded bg-[#262E22] px-2 py-0.5 text-xs text-[#9AA391]">Archived</span>
                    @endif
                </div>
                <p class="mt-2 text-xs text-[#9AA391]">
                    Revision v{{ $wb->revision }} &middot; Role: {{ $wb->shared_role ?? 'owner' }} &middot; Cap {{ number_format($wb->capacity_max_cells) }} cells
                </p>
            </a>
        @empty
            <div class="col-span-full rounded-xl border border-dashed border-[#262E22] bg-[#0E120C] p-8 text-center text-sm text-[#9AA391]">
                No workbooks accessible yet. Create one above to begin.
            </div>
        @endforelse
    </div>
</div>
@endsection
