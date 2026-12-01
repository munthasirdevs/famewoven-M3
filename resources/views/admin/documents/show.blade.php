@extends('admin.layouts.app')

@section('title', $doc->title . ' — Documents')

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#1E241B] pb-4">
        <div>
            <a href="{{ route('admin.documents.index') }}" class="text-xs text-[#9AA391] hover:text-[#D4F54F]">&larr; Documents</a>
            <div class="mt-1 flex items-center gap-2">
                <h1 class="text-xl font-semibold text-[#F2F5EC]">{{ $doc->title }}</h1>
                <span class="rounded bg-[#182015] px-2 py-0.5 text-xs text-[#D4F54F]">{{ strtoupper($doc->review_status) }} &middot; v{{ $doc->revision }}</span>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            @if(in_array($perm->role, ['owner', 'editor']))
                <form method="POST" action="{{ route('admin.documents.lease', $doc->id) }}">
                    @csrf
                    <button class="rounded-lg border border-[#262E22] bg-[#141A10] px-3 py-1.5 text-xs text-[#F2F5EC]">Acquire Lease</button>
                </form>
                <form method="POST" action="{{ route('admin.documents.review-status', $doc->id) }}" class="flex gap-1">
                    @csrf
                    <select name="review_status" class="rounded border border-[#262E22] bg-[#080A07] px-2 py-1 text-xs text-[#F2F5EC]">
                        @foreach(['draft','in_review','approved','archived'] as $st)
                            <option value="{{ $st }}" @selected($doc->review_status === $st)>{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
                        @endforeach
                    </select>
                    <button class="rounded-lg border border-[#262E22] bg-[#141A10] px-2.5 py-1 text-xs text-[#D4F54F]">Set State</button>
                </form>
                <form method="POST" action="{{ route('admin.documents.duplicate', $doc->id) }}" class="flex gap-1">
                    @csrf
                    <input name="title" type="text" value="{{ $doc->title }} Copy" class="w-36 rounded border border-[#262E22] bg-[#080A07] px-2 py-1 text-xs text-[#F2F5EC]">
                    <button class="rounded-lg border border-[#262E22] bg-[#141A10] px-2.5 py-1 text-xs text-[#F2F5EC]">Duplicate</button>
                </form>
            @endif
            @if($perm->can_export)
                <a href="{{ route('admin.documents.export-pdf', $doc->id) }}" class="rounded-lg bg-[#D4F54F] px-3 py-1.5 text-xs font-semibold text-[#080A07]">Export Clean PDF</a>
            @endif
        </div>
    </div>

    @if(session('status'))
        <div class="rounded-lg border border-[#D4F54F]/40 bg-[#141A10] px-4 py-2.5 text-sm text-[#D4F54F]">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('admin.documents.save', $doc->id) }}" class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-5 space-y-3">
        @csrf
        <input type="hidden" name="expected_revision" value="{{ $doc->revision }}">
        <input name="title" type="text" value="{{ $doc->title }}" class="w-full rounded border border-[#262E22] bg-[#080A07] px-3 py-2 text-sm text-[#F2F5EC]">
        <textarea name="content_html" rows="12" class="w-full rounded border border-[#262E22] bg-[#080A07] px-3 py-2 text-sm text-[#F2F5EC] font-mono">{{ $doc->content_html }}</textarea>
        <div class="flex items-center justify-between">
            <span class="text-xs text-[#9AA391]">{{ number_format($doc->word_count) }} / {{ number_format(\App\Services\DocumentService::MAX_WORDS) }} words</span>
            <button type="submit" class="rounded-lg bg-[#D4F54F] px-4 py-2 text-xs font-semibold text-[#080A07]">Save Revision</button>
        </div>
    </form>

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-4 space-y-3">
            <h2 class="text-sm font-medium text-[#F2F5EC]">Anchored Comments</h2>
            @if(in_array($perm->role, ['owner', 'editor', 'commenter']))
                <form method="POST" action="{{ route('admin.documents.comments.store', $doc->id) }}" class="space-y-2 border-b border-[#1E241B] pb-3">
                    @csrf
                    <input name="anchor_quote" type="text" placeholder="Exact phrase to anchor (optional)" class="w-full rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1 text-xs text-[#F2F5EC]">
                    <div class="flex gap-2">
                        <input name="body" type="text" required placeholder="Comment body..." class="flex-1 rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1 text-xs text-[#F2F5EC]">
                        <button type="submit" class="rounded bg-[#D4F54F] px-3 py-1 text-xs font-semibold text-[#080A07]">Comment</button>
                    </div>
                </form>
            @endif
            @foreach($comments as $c)
                <div class="rounded border border-[#1E241B] bg-[#080A07] p-3 text-xs">
                    @if($c->anchor_quote)
                        <div class="mb-1 text-[#9AA391]">Quote: "{{ $c->anchor_quote }}" @if($c->detached) <span class="text-amber-400">(Anchor changed / detached)</span> @endif</div>
                    @endif
                    <p class="text-[#F2F5EC]">{{ $c->body }}</p>
                    <div class="mt-1 flex items-center justify-between text-[#9AA391]">
                        <span>{{ $c->author_name }} &middot; {{ $c->status }}</span>
                        @if($c->status === 'open')
                            <form method="POST" action="{{ route('admin.documents.comments.resolve', ['document' => $doc->id, 'comment' => $c->id]) }}">
                                @csrf
                                <button class="text-[#D4F54F] hover:underline">Resolve</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        <div class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-4 space-y-3">
            <h2 class="text-sm font-medium text-[#F2F5EC]">Shares &amp; Version History</h2>
            @if($perm->role === 'owner')
                <form method="POST" action="{{ route('admin.documents.shares.store', $doc->id) }}" class="flex flex-wrap gap-2 border-b border-[#1E241B] pb-3 text-xs">
                    @csrf
                    <select name="user_id" class="rounded border border-[#262E22] bg-[#080A07] px-2 py-1 text-[#F2F5EC]">
                        @foreach($staff as $member)
                            <option value="{{ $member->id }}">{{ $member->name }}</option>
                        @endforeach
                    </select>
                    <select name="role" class="rounded border border-[#262E22] bg-[#080A07] px-2 py-1 text-[#F2F5EC]">
                        <option value="editor">Editor</option>
                        <option value="commenter">Commenter</option>
                        <option value="viewer">Viewer</option>
                    </select>
                    <label class="flex items-center gap-1 text-[#9AA391]">
                        <input type="checkbox" name="can_export" value="1"> Export
                    </label>
                    <button type="submit" class="rounded bg-[#D4F54F] px-3 py-1 font-semibold text-[#080A07]">Share</button>
                </form>
            @endif
            @foreach($shares as $s)
                <div class="flex items-center justify-between text-xs text-[#9AA391]">
                    <span>{{ $s->name ?? 'Link Token' }} ({{ $s->role }}{{ $s->can_export ? ', export' : '' }})</span>
                    @if($perm->role === 'owner' && (int) ($s->user_id ?? 0) !== (int) auth()->id())
                        <form method="POST" action="{{ route('admin.documents.shares.revoke', ['document' => $doc->id, 'share' => $s->id]) }}">
                            @csrf
                            <button class="text-red-400 hover:underline">Revoke</button>
                        </form>
                    @endif
                </div>
            @endforeach
            <div class="border-t border-[#1E241B] pt-2">
                @foreach($versions as $v)
                    <div class="flex items-center justify-between border-b border-[#1E241B] py-1.5 text-xs">
                        <span class="text-[#9AA391]">v{{ $v->revision }} — {{ $v->summary }}</span>
                        <form method="POST" action="{{ route('admin.documents.versions.restore', ['document' => $doc->id, 'version' => $v->id]) }}">
                            @csrf
                            <button class="text-[#D4F54F] hover:underline">Restore</button>
                        </form>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection
