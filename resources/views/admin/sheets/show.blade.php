@extends('admin.layouts.app')

@section('title', $workbook->title . ' — Sheets')

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#1E241B] pb-4">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('admin.sheets.index') }}" class="text-xs text-[#9AA391] hover:text-[#D4F54F]">&larr; All Sheets</a>
                <span class="text-xs text-[#9AA391]">/</span>
                <span class="rounded bg-[#182015] px-2 py-0.5 text-xs text-[#D4F54F]">v{{ $workbook->revision }} ({{ $role }})</span>
                @if($workbook->archived_at)
                    <span class="rounded bg-amber-900/40 px-2 py-0.5 text-xs text-amber-200">Archived (Read-Only)</span>
                @endif
            </div>
            <h1 class="mt-1 text-xl font-semibold text-[#F2F5EC]">{{ $workbook->title }}</h1>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(in_array($role, ['owner', 'editor']) && ! $workbook->archived_at)
                <form method="POST" action="{{ route('admin.sheets.lease', ['workbook' => $workbook->id]) }}">
                    @csrf
                    <button type="submit" class="rounded-lg border border-[#262E22] bg-[#141A10] px-3 py-1.5 text-xs font-medium text-[#F2F5EC] hover:border-[#D4F54F]">
                        Acquire Edit Lease
                    </button>
                </form>
            @endif
            @if($activeTab)
                <a href="{{ route('admin.sheets.export', ['workbook' => $workbook->id, 'tab' => $activeTab->id]) }}"
                   class="rounded-lg border border-[#262E22] bg-[#141A10] px-3 py-1.5 text-xs font-medium text-[#D4F54F] hover:bg-[#1D2518]">
                    Export Safe CSV
                </a>
            @endif
        </div>
    </div>

    @if(session('status'))
        <div class="rounded-lg border border-[#D4F54F]/40 bg-[#141A10] px-4 py-2.5 text-sm text-[#D4F54F]">{{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="rounded-lg border border-red-500/40 bg-red-950/40 px-4 py-2.5 text-sm text-red-200">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="flex flex-wrap gap-2 border-b border-[#1E241B] pb-2">
        @foreach($tabs as $tab)
            <a href="{{ route('admin.sheets.show', ['workbook' => $workbook->id, 'tab' => $tab->id]) }}"
               class="rounded-lg px-3 py-1.5 text-xs font-medium {{ $activeTab && $activeTab->id === $tab->id ? 'bg-[#D4F54F] text-[#080A07]' : 'bg-[#0E120C] text-[#9AA391] hover:text-[#F2F5EC]' }}">
                {{ $tab->title }} @if($tab->is_protected || $tab->tab_type === 'raw_responses') (Locked) @endif
            </a>
        @endforeach
    </div>

    @if($activeTab)
        <form method="POST" action="{{ route('admin.sheets.cells.update', ['workbook' => $workbook->id]) }}" class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-4">
            @csrf
            <input type="hidden" name="tab_id" value="{{ $activeTab->id }}">
            <input type="hidden" name="expected_revision" value="{{ $workbook->revision }}">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div class="text-xs text-[#9AA391]">
                    Edit cell (e.g. row 2, col 1) or paste formula like <code class="text-[#D4F54F]">=SUM(A1:A5)</code>.
                </div>
                <div class="flex items-center gap-2">
                    <input name="summary" type="text" placeholder="Change summary" value="Grid edit"
                           class="rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1 text-xs text-[#F2F5EC]">
                    <button type="submit" class="rounded bg-[#D4F54F] px-3 py-1 text-xs font-semibold text-[#080A07]">Save Cell</button>
                </div>
            </div>
            <div class="grid gap-2 sm:grid-cols-3 mb-4">
                <input name="edits[0][row_index]" type="number" min="1" value="1" aria-label="Row index"
                       class="rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-xs text-[#F2F5EC]">
                <input name="edits[0][col_index]" type="number" min="1" value="1" aria-label="Column index"
                       class="rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-xs text-[#F2F5EC]">
                <input name="edits[0][raw_value]" type="text" placeholder="Value or =FORMULA" aria-label="Cell value"
                       class="rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-xs text-[#F2F5EC]">
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full border-collapse text-xs">
                    <thead>
                    <tr class="bg-[#141A10] text-[#9AA391]">
                        <th class="border border-[#1E241B] px-2 py-1 text-left">#</th>
                        @for($c = 1; $c <= $grid['max_col']; $c++)
                            <th class="border border-[#1E241B] px-2 py-1 text-left">{{ chr(64 + $c) }}</th>
                        @endfor
                    </tr>
                    </thead>
                    <tbody>
                    @php($rowNums = $grid['rows'] !== [] ? array_keys($grid['rows']) : [1, 2, 3])
                    @foreach($rowNums as $rIdx)
                        <tr>
                            <td class="border border-[#1E241B] bg-[#141A10] px-2 py-1 text-[#9AA391]">{{ $rIdx }}</td>
                            @for($c = 1; $c <= $grid['max_col']; $c++)
                                @php($cell = $grid['rows'][$rIdx][$c] ?? null)
                                <td class="border border-[#1E241B] px-2 py-1 text-[#F2F5EC]" title="{{ $cell?->raw_value }}">
                                    @if($cell && $cell->error_code)
                                        <span class="text-red-400">{{ $cell->error_code }}</span>
                                    @else
                                        {{ $cell?->computed_value ?? '' }}
                                    @endif
                                </td>
                            @endfor
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </form>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-4">
            <h2 class="text-sm font-medium text-[#F2F5EC]">Collaborators & Export Permission</h2>
            <ul class="mt-2 space-y-2 text-xs">
                @foreach($shares as $share)
                    <li class="flex items-center justify-between border-b border-[#1E241B] pb-1.5">
                        <span class="text-[#F2F5EC]">{{ $share->name }} ({{ $share->role }}{{ $share->can_export ? ', export' : '' }})</span>
                        @if($role === 'owner' && (int) $share->user_id !== (int) auth()->id())
                            <form method="POST" action="{{ route('admin.sheets.shares.revoke', ['workbook' => $workbook->id, 'user' => $share->user_id]) }}">
                                @csrf
                                <button class="text-red-400 hover:underline">Revoke</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if($role === 'owner')
                <form method="POST" action="{{ route('admin.sheets.shares.store', ['workbook' => $workbook->id]) }}" class="mt-3 flex flex-wrap gap-2">
                    @csrf
                    <select name="user_id" class="rounded border border-[#262E22] bg-[#080A07] px-2 py-1 text-xs text-[#F2F5EC]">
                        @foreach($staff as $member)
                            <option value="{{ $member->id }}">{{ $member->name }}</option>
                        @endforeach
                    </select>
                    <select name="role" class="rounded border border-[#262E22] bg-[#080A07] px-2 py-1 text-xs text-[#F2F5EC]">
                        <option value="editor">Editor</option>
                        <option value="commenter">Commenter</option>
                        <option value="viewer">Viewer</option>
                    </select>
                    <label class="flex items-center gap-1 text-xs text-[#9AA391]">
                        <input type="checkbox" name="can_export" value="1"> Export
                    </label>
                    <button type="submit" class="rounded bg-[#D4F54F] px-3 py-1 text-xs font-semibold text-[#080A07]">Share</button>
                </form>
            @endif
        </div>

        <div class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-4">
            <h2 class="text-sm font-medium text-[#F2F5EC]">Version History</h2>
            <ul class="mt-2 max-h-48 space-y-2 overflow-y-auto text-xs">
                @foreach($versions as $ver)
                    <li class="flex items-center justify-between border-b border-[#1E241B] pb-1.5">
                        <span class="text-[#9AA391]">v{{ $ver->revision }} — {{ $ver->summary }}</span>
                        @if(in_array($role, ['owner', 'editor']))
                            <form method="POST" action="{{ route('admin.sheets.versions.restore', ['workbook' => $workbook->id, 'version' => $ver->id]) }}">
                                @csrf
                                <button class="text-[#D4F54F] hover:underline">Restore</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</div>
@endsection
