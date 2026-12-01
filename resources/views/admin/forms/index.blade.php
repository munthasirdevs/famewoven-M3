@extends('admin.layouts.app')

@section('title', 'Form Builder')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4 border-b border-[#1E241B] pb-4">
        <div>
            <h1 class="text-2xl font-semibold text-[#F2F5EC]">Forms & Intake Builder</h1>
            <p class="mt-1 text-sm text-[#9AA391]">Versioned forms with conditional logic, idempotent retries, atomic response caps, and protected Raw responses Sheet sync.</p>
        </div>
    </div>

    @if(session('status'))
        <div class="rounded-lg border border-[#D4F54F]/40 bg-[#141A10] px-4 py-2.5 text-sm text-[#D4F54F]">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('admin.forms.store') }}" class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-5 space-y-3">
        @csrf
        <h2 class="text-sm font-medium uppercase tracking-wider text-[#9AA391]">Create Form</h2>
        <div class="grid gap-3 md:grid-cols-3">
            <input name="title" type="text" required placeholder="e.g. Creator Onboarding Intake"
                   class="rounded-lg border border-[#262E22] bg-[#080A07] px-3 py-2 text-sm text-[#F2F5EC]">
            <select name="audience" class="rounded-lg border border-[#262E22] bg-[#080A07] px-3 py-2 text-sm text-[#F2F5EC]">
                <option value="public">Public link</option>
                <option value="signed_in">Signed-in users</option>
                <option value="invited">Invited emails</option>
                <option value="role">Specific role</option>
            </select>
            <div class="flex items-center gap-3">
                <label class="flex items-center gap-1.5 text-xs text-[#9AA391]">
                    <input type="checkbox" name="create_linked_sheet" value="1" checked> Create Linked Sheet
                </label>
                <button type="submit" class="rounded-lg bg-[#D4F54F] px-4 py-2 text-sm font-semibold text-[#080A07]">New Form</button>
            </div>
        </div>
    </form>

    <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        @forelse($forms as $f)
            <div class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-5 space-y-2">
                <div class="flex items-start justify-between gap-2">
                    <h3 class="font-semibold text-[#F2F5EC]">{{ $f->title }}</h3>
                    <span class="rounded bg-[#182015] px-2 py-0.5 text-xs text-[#D4F54F]">{{ $f->status }}</span>
                </div>
                <p class="text-xs text-[#9AA391]">Audience: {{ $f->audience }} &middot; Responses: {{ $f->response_count }}</p>
                <div class="flex gap-3 pt-2 text-xs">
                    <a href="{{ route('admin.forms.edit', $f->id) }}" class="text-[#D4F54F] hover:underline">Builder</a>
                    @if(($f->can_view_responses ?? false) || (int) $f->owner_user_id === (int) auth()->id())
                        <a href="{{ route('admin.forms.responses', $f->id) }}" class="text-[#F2F5EC] hover:underline">Responses</a>
                    @endif
                    <a href="{{ route('forms.public.show', $f->slug) }}" class="text-[#9AA391] hover:underline" target="_blank">Public Link</a>
                </div>
            </div>
        @empty
            <div class="col-span-full rounded-xl border border-dashed border-[#262E22] bg-[#0E120C] p-8 text-center text-sm text-[#9AA391]">
                No forms created yet.
            </div>
        @endforelse
    </div>
</div>
@endsection
