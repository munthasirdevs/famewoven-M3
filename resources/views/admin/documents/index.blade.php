@extends('admin.layouts.app')

@section('title', 'Documents Library')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4 border-b border-[#1E241B] pb-4">
        <div>
            <h1 class="text-2xl font-semibold text-[#F2F5EC]">Documents</h1>
            <p class="mt-1 text-sm text-[#9AA391]">Dark-theme editor with revision locking, anchored comments, approval tracking, and clean white-page PDF exports.</p>
        </div>
        <form method="GET" action="{{ route('admin.documents.index') }}" class="flex w-full min-w-0 gap-2 sm:w-auto">
            <input name="q" type="search" value="{{ $search }}" placeholder="Search permitted docs..."
                   class="min-w-0 flex-1 rounded-lg border border-[#262E22] bg-[#080A07] px-3 py-1.5 text-xs text-[#F2F5EC]">
            <button type="submit" class="rounded-lg border border-[#262E22] bg-[#141A10] px-3 py-1.5 text-xs text-[#F2F5EC]">Search</button>
        </form>
    </div>

    @if(session('status'))
        <div class="rounded-lg border border-[#D4F54F]/40 bg-[#141A10] px-4 py-2.5 text-sm text-[#D4F54F]">{{ session('status') }}</div>
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        <form method="POST" action="{{ route('admin.documents.store') }}" class="min-w-0 lg:col-span-2 rounded-xl border border-[#1E241B] bg-[#0E120C] p-5 flex flex-wrap gap-3">
            @csrf
            <input name="title" type="text" required placeholder="New document title..."
                   class="w-full min-w-0 flex-1 sm:min-w-[200px] rounded-lg border border-[#262E22] bg-[#080A07] px-3 py-2 text-sm text-[#F2F5EC]">
            <select name="folder_id" class="w-full min-w-0 sm:w-auto rounded-lg border border-[#262E22] bg-[#080A07] px-3 py-2 text-xs text-[#F2F5EC]">
                <option value="">No Folder</option>
                @foreach($folders as $folder)
                    <option value="{{ $folder->id }}">{{ $folder->name }}</option>
                @endforeach
            </select>
            <button type="submit" class="rounded-lg bg-[#D4F54F] px-4 py-2 text-sm font-semibold text-[#080A07]">New Document</button>
        </form>

        <form method="POST" action="{{ route('admin.documents.folders.store') }}" class="min-w-0 rounded-xl border border-[#1E241B] bg-[#0E120C] p-5 flex gap-2">
            @csrf
            <input name="name" type="text" required placeholder="New folder name..."
                   class="min-w-0 flex-1 rounded-lg border border-[#262E22] bg-[#080A07] px-3 py-2 text-xs text-[#F2F5EC]">
            <button type="submit" class="rounded-lg border border-[#262E22] bg-[#141A10] px-3 py-2 text-xs text-[#D4F54F]">+ Folder</button>
        </form>
    </div>

    @if($folders->isNotEmpty())
        <div class="flex flex-wrap gap-2 text-xs">
            <a href="{{ route('admin.documents.index') }}" class="rounded border border-[#262E22] bg-[#141A10] px-3 py-1 text-[#F2F5EC]">All Folders</a>
            @foreach($folders as $folder)
                <a href="{{ route('admin.documents.index', ['folder' => $folder->id]) }}" class="rounded border border-[#262E22] bg-[#0E120C] px-3 py-1 text-[#9AA391] hover:text-[#D4F54F]">{{ $folder->name }}</a>
            @endforeach
        </div>
    @endif

    <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        @forelse($documents as $d)
            <a href="{{ route('admin.documents.show', $d->id) }}"
               class="block rounded-xl border border-[#1E241B] bg-[#0E120C] p-5 hover:border-[#D4F54F]/60">
                <div class="flex items-start justify-between gap-2">
                    <h3 class="font-semibold text-[#F2F5EC]">{{ $d->title }}</h3>
                    <span class="rounded bg-[#182015] px-2 py-0.5 text-xs text-[#D4F54F]">{{ $d->review_status }}</span>
                </div>
                <p class="mt-2 text-xs text-[#9AA391]">v{{ $d->revision }} &middot; {{ number_format($d->word_count) }} words</p>
            </a>
        @empty
            <div class="col-span-full rounded-xl border border-dashed border-[#262E22] bg-[#0E120C] p-8 text-center text-sm text-[#9AA391]">
                No documents accessible yet.
            </div>
        @endforelse
    </div>
</div>
@endsection
