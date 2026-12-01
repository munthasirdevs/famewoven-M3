@extends('admin.layouts.app')

@section('title', $form->title . ' — Form Builder')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4 border-b border-[#1E241B] pb-4">
        <div>
            <a href="{{ route('admin.forms.index') }}" class="text-xs text-[#9AA391] hover:text-[#D4F54F]">&larr; All Forms</a>
            <h1 class="mt-1 text-xl font-semibold text-[#F2F5EC]">{{ $form->title }}</h1>
            <p class="text-xs text-[#9AA391]">Status: {{ $effectiveStatus }} (stored: {{ $form->status }}) &middot; Audience: {{ $form->audience }} &middot; Policy: {{ $form->duplicate_policy }}</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('admin.forms.responses', $form->id) }}" class="rounded-lg border border-[#262E22] bg-[#141A10] px-3 py-1.5 text-xs text-[#F2F5EC]">Responses ({{ $form->response_count }})</a>
            <a href="{{ route('forms.public.show', $form->slug) }}" target="_blank" class="rounded-lg bg-[#D4F54F] px-3 py-1.5 text-xs font-semibold text-[#080A07]">Open Public Form</a>
        </div>
    </div>

    @if(session('status'))
        <div class="rounded-lg border border-[#D4F54F]/40 bg-[#141A10] px-4 py-2.5 text-sm text-[#D4F54F]">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('admin.forms.publish', $form->id) }}" class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-5 space-y-4">
        @csrf
        <div class="grid gap-3 md:grid-cols-3">
            <div>
                <label class="block text-xs text-[#9AA391]">Publish State</label>
                <select name="status" class="mt-1 w-full rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-xs text-[#F2F5EC]">
                    @foreach(['draft','scheduled','open','paused','closed','archived'] as $st)
                        <option value="{{ $st }}" @selected($form->status === $st)>{{ ucfirst($st) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-[#9AA391]">Audience</label>
                <select name="audience" class="mt-1 w-full rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-xs text-[#F2F5EC]">
                    @foreach(['public','signed_in','invited','role'] as $aud)
                        <option value="{{ $aud }}" @selected($form->audience === $aud)>{{ $aud }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-[#9AA391]">Max Responses (optional)</label>
                <input name="max_responses" type="number" min="1" value="{{ $form->max_responses }}"
                       class="mt-1 w-full rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-xs text-[#F2F5EC]">
            </div>
        </div>

        <div class="border-t border-[#1E241B] pt-4">
            <h2 class="text-sm font-medium text-[#F2F5EC]">Sample Question Slot</h2>
            @php($q0 = $questions[0] ?? ['question_id' => '', 'type' => 'short_text', 'label' => 'Full Name', 'required' => true])
            <input type="hidden" name="questions[0][question_id]" value="{{ $q0['question_id'] ?? '' }}">
            <div class="mt-2 grid gap-2 sm:grid-cols-3">
                <input name="questions[0][label]" type="text" value="{{ $q0['label'] }}" required class="rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-xs text-[#F2F5EC]">
                <select name="questions[0][type]" class="rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-xs text-[#F2F5EC]">
                    @foreach(\App\Services\FormBuilderService::FIELD_TYPES as $ft)
                        <option value="{{ $ft }}" @selected(($q0['type'] ?? '') === $ft)>{{ $ft }}</option>
                    @endforeach
                </select>
                <label class="flex items-center gap-2 text-xs text-[#9AA391]">
                    <input type="checkbox" name="questions[0][required]" value="1" @checked($q0['required'] ?? false)> Required
                </label>
            </div>
        </div>

        <button type="submit" class="rounded-lg bg-[#D4F54F] px-4 py-2 text-xs font-semibold text-[#080A07]">Publish New Version</button>
    </form>

    <div class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-5">
        <h2 class="text-sm font-medium text-[#F2F5EC]">Collaborators</h2>
        <ul class="mt-2 space-y-2 text-xs">
            @foreach($collaborators as $c)
                <li class="flex items-center justify-between border-b border-[#1E241B] pb-1.5">
                    <span class="text-[#F2F5EC]">{{ $c->name }} ({{ $c->role }}{{ $c->can_view_responses ? ', responses' : '' }}{{ $c->can_export ? ', export' : '' }})</span>
                    @if($perm->role === 'owner' && (int) $c->user_id !== (int) auth()->id())
                        <form method="POST" action="{{ route('admin.forms.shares.revoke', ['form' => $form->id, 'user' => $c->user_id]) }}">
                            @csrf
                            <button class="text-red-400 hover:underline">Revoke</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
</div>
@endsection
