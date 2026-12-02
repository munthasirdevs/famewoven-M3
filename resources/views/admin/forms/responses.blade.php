@extends('admin.layouts.app')

@section('title', $form->title . ' — Responses')

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#1E241B] pb-4">
        <div>
            <a href="{{ route('admin.forms.edit', $form->id) }}" class="text-xs text-[#9AA391] hover:text-[#D4F54F]">&larr; Back to Builder</a>
            <h1 class="mt-1 text-xl font-semibold text-[#F2F5EC]">{{ $form->title }} — Responses</h1>
        </div>
        @if($perm->can_export)
            <a href="{{ route('admin.forms.export', $form->id) }}" class="rounded-lg bg-[#D4F54F] px-3 py-1.5 text-xs font-semibold text-[#080A07]">Export Safe CSV</a>
        @endif
    </div>

    <div class="rounded-xl border border-[#1E241B] bg-[#0E120C] overflow-x-auto">
        <table class="min-w-full text-xs">
            <thead class="bg-[#141A10] text-[#9AA391]">
            <tr>
                <th class="px-4 py-2 text-left">Submitted At</th>
                <th class="px-4 py-2 text-left">Email</th>
                <th class="px-4 py-2 text-left">Sheet Sync</th>
                <th class="px-4 py-2 text-right">Actions</th>
            </tr>
            </thead>
            <tbody class="divide-y divide-[#1E241B] text-[#F2F5EC]">
            @forelse($responses as $resp)
                <tr>
                    <td class="px-4 py-2">{{ $resp->submitted_at }}</td>
                    <td class="px-4 py-2">{{ $resp->respondent_email ?? 'Anonymous' }}</td>
                    <td class="px-4 py-2">
                        <span class="rounded bg-[#182015] px-2 py-0.5">{{ $resp->sheet_sync_status }}</span>
                        @if($resp->sheet_sync_status === 'failed')
                            <form method="POST" action="{{ route('admin.forms.responses.retry-sync', ['form' => $form->id, 'response' => $resp->id]) }}" class="inline ml-2">
                                @csrf
                                <button class="text-[#D4F54F] hover:underline">Retry Sync</button>
                            </form>
                        @endif
                    </td>
                    <td class="px-4 py-2 text-right">
                        <form method="POST" action="{{ route('admin.forms.responses.destroy', ['form' => $form->id, 'response' => $resp->id]) }}" class="inline">
                            @csrf
                            @method('DELETE')
                            <button class="text-red-400 hover:underline">Archive</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="px-4 py-6 text-center text-[#9AA391]">No responses yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $responses->links() }}
</div>
@endsection
