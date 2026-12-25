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
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.forms.clone', $form->id) }}" class="flex gap-1.5">
                @csrf
                <input name="title" type="text" value="{{ $form->title }} Clone" class="rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1 text-xs text-[#F2F5EC]">
                <button type="submit" class="rounded-lg border border-[#262E22] bg-[#141A10] px-3 py-1.5 text-xs text-[#F2F5EC]">Clone Form</button>
            </form>
            <a href="{{ route('admin.forms.responses', $form->id) }}" class="rounded-lg border border-[#262E22] bg-[#141A10] px-3 py-1.5 text-xs text-[#F2F5EC]">Responses ({{ $form->response_count }})</a>
            <a href="{{ route('forms.public.show', $form->slug) }}" target="_blank" class="rounded-lg bg-[#D4F54F] px-3 py-1.5 text-xs font-semibold text-[#080A07]">Open Public Form</a>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.forms.publish', $form->id) }}" class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-5 space-y-4">
        @csrf
        <div class="grid gap-3 md:grid-cols-4">
            <div>
                <label class="block text-xs text-[#9AA391]">Publish State</label>
                <select name="status" class="mt-1 w-full rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-xs text-[#F2F5EC]">
                    @foreach(['draft','scheduled','open','paused','closed','archived'] as $st)
                        <option value="{{ $st }}" @selected(old('status', $form->status) === $st)>{{ ucfirst($st) }}</option>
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
                <label class="block text-xs text-[#9AA391]">Duplicate Handling</label>
                <select name="duplicate_policy" class="mt-1 w-full rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-xs text-[#F2F5EC]">
                    <option value="allow" @selected($form->duplicate_policy === 'allow')>Allow repeats</option>
                    <option value="one_per_user" @selected($form->duplicate_policy === 'one_per_user')>One per user</option>
                    <option value="one_per_email" @selected($form->duplicate_policy === 'one_per_email')>One per email</option>
                </select>
            </div>
            <div>
                <label class="block text-xs text-[#9AA391]">Max Responses</label>
                <input name="max_responses" type="number" min="1" value="{{ old('max_responses', $form->max_responses) }}"
                       class="mt-1 w-full rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-xs text-[#F2F5EC]">
            </div>
        </div>

        @if($errors->any())
            <p role="alert" class="text-sm text-red-400">{{ $errors->first() }}</p>
        @endif
        @if($form->status === 'scheduled' && ! $form->opens_at)
            <p role="status">This form is unavailable. Set an opening time and timezone to finish scheduling it.</p>
        @endif
        <div class="grid gap-3 sm:grid-cols-3">
            @foreach(['opens_at' => 'Opens at (required for scheduled forms)', 'closes_at' => 'Closes at (optional)'] as $key => $label)
                <label class="text-xs text-[#9AA391]">{{ $label }}
                    <input type="datetime-local" step="1" name="{{ $key }}" class="workspace-field w-full"
                        value="{{ old($key, str_replace(' ', 'T', $form->$key ?? '')) }}">
                </label>
            @endforeach
            <label class="text-xs text-[#9AA391]">Timezone
                <select name="timezone" class="workspace-field w-full" required>
                    @foreach(timezone_identifiers_list() as $zone)
                        <option @selected($zone === old('timezone', $form->timezone))>{{ $zone }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        <section class="border-t border-[#1E241B] pt-4 space-y-3" id="question-editor"
                 data-choices="{{ implode(',', \App\Services\FormBuilderService::CHOICE_TYPES) }}">
            <h2 class="text-sm font-medium text-[#F2F5EC]">Questions</h2>
            <div data-questions class="space-y-3">
                @foreach(old('questions', $questions ?: [['type' => 'short_text', 'label' => 'Full Name', 'required' => true]]) as $idx => $question)
                    @include('admin.forms.question', ['index' => $idx, 'item' => $question])
                @endforeach
            </div>
            <template id="new-question">@include('admin.forms.question', ['index' => 0, 'item' => []])</template>
            <button type="button" class="workspace-action" data-action="add">Add question</button>
        </section>
        <script src="{{ asset('js/form-builder.js') }}" defer></script>

        <button type="submit" class="rounded-lg bg-[#D4F54F] px-4 py-2 text-xs font-semibold text-[#080A07]">Publish New Version</button>
    </form>

    <div class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-5 space-y-3">
        <h2 class="text-sm font-medium text-[#F2F5EC]">Collaborators</h2>
        <ul class="space-y-2 text-xs">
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
        @if($perm->role === 'owner')
            <form method="POST" action="{{ route('admin.forms.shares.store', $form->id) }}" class="flex flex-wrap gap-2 pt-2">
                @csrf
                <select name="user_id" class="rounded border border-[#262E22] bg-[#080A07] px-2 py-1 text-xs text-[#F2F5EC]">
                    @foreach($staff as $member)
                        <option value="{{ $member->id }}">{{ $member->name }}</option>
                    @endforeach
                </select>
                <select name="role" class="rounded border border-[#262E22] bg-[#080A07] px-2 py-1 text-xs text-[#F2F5EC]">
                    <option value="editor">Editor</option>
                    <option value="responder_viewer">Response Viewer</option>
                </select>
                <label class="flex items-center gap-1 text-xs text-[#9AA391]">
                    <input type="checkbox" name="can_view_responses" value="1" checked> Responses
                </label>
                <label class="flex items-center gap-1 text-xs text-[#9AA391]">
                    <input type="checkbox" name="can_export" value="1"> Export
                </label>
                <button type="submit" class="rounded bg-[#D4F54F] px-3 py-1 text-xs font-semibold text-[#080A07]">Add Collaborator</button>
            </form>
        @endif
    </div>
</div>
@endsection
