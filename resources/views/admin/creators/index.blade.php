@extends('admin.layouts.app')

@section('title', 'Creator Applications')
@section('header_title', 'Creators')

@section('content')
  @include('admin.partials.dashboard-record-range', ['dateRange' => $dashboardDateRange ?? null])
<div class="space-y-6">
  @if (auth()->user()->isAdmin())
    @include('admin.intake.tabs', ['intake' => 'Creators'])
  @endif

  <!-- Header & Actions -->
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
      <div class="label-caps text-cyan-400 mb-1">Talent Supply Architecture</div>
      <h2 class="font-head text-2xl font-bold text-[#F2F5EC]">Creator Network Applicants</h2>
    </div>
    <div class="flex items-center gap-3">
      @if (\App\Support\PageAccess::visible('admin.creators.export'))<a href="{{ route('admin.creators.export', $exportParameters) }}"
        class="glass px-4 py-2.5 rounded-xl text-xs font-mono text-[#F2F5EC] hover:text-cyan-400 border border-white/10 flex items-center gap-2 transition-colors">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
        <span>Export CSV</span>
      </a>@endif
    </div>
  </div>

  <x-workspace.intake-form title="Add creator" :action="route('admin.creators.store')" submit="Save creator">
    <div class="grid gap-4 sm:grid-cols-2">
      <x-workspace.intake-field name="name" label="Creator name" :required="true" maxlength="255" />
      <x-workspace.intake-field name="email" label="Email" type="email" :required="true" maxlength="255" />
      <x-workspace.intake-field name="handle" label="Handle" :required="true" maxlength="255" />
      <x-workspace.intake-field name="platform" label="Platform" placeholder="X" maxlength="50" />
      <x-workspace.intake-field name="profile_link" label="Profile URL" type="url" maxlength="500" />
      <x-workspace.intake-field name="follower_count" label="Follower count" type="number" :required="true" min="0" max="1000000000" />
      <x-workspace.intake-field name="niche" label="Niche" maxlength="100" />
      <x-workspace.intake-field name="preferred_contact" label="Preferred contact method" default="Email" :required="true" maxlength="100" />
    </div>
  </x-workspace.intake-form>

  <!-- Filter & Search Bar -->
  <div class="glass p-4 rounded-2xl border border-white/10 flex flex-col md:flex-row md:items-center justify-between gap-4">
    
    <!-- Status Filter Pills -->
    <div class="flex flex-wrap items-center gap-2">
      @if (\App\Support\PageAccess::visible('admin.creators.index'))<a href="{{ route('admin.creators.index', array_merge(request()->except(['status', 'page']), ['status' => 'all'])) }}"
        class="px-3.5 py-1.5 rounded-full text-xs font-mono transition-colors {{ (!request('status') || request('status') === 'all') ? 'bg-[#D4F54F] text-[#101210] font-bold' : 'text-[#9AA391] hover:text-[#F2F5EC] bg-white/[0.04]' }}">
        All ({{ $counts['all'] }})
      </a>@endif
      @if (\App\Support\PageAccess::visible('admin.creators.index'))<a href="{{ route('admin.creators.index', array_merge(request()->except(['status', 'page']), ['status' => 'pending'])) }}"
        class="px-3.5 py-1.5 rounded-full text-xs font-mono transition-colors {{ request('status') === 'pending' ? 'bg-amber-500 text-[#101210] font-bold' : 'text-amber-400 bg-amber-500/10 border border-amber-500/20' }}">
        To Vet ({{ $counts['pending'] }})
      </a>@endif
      @if (\App\Support\PageAccess::visible('admin.creators.index'))<a href="{{ route('admin.creators.index', array_merge(request()->except(['status', 'page']), ['status' => 'accepted'])) }}"
        class="px-3.5 py-1.5 rounded-full text-xs font-mono transition-colors {{ request('status') === 'accepted' ? 'bg-[#D4F54F] text-[#101210] font-bold' : 'text-[#D4F54F] bg-[#D4F54F]/10 border border-[#D4F54F]/20' }}">
        Accepted ({{ $counts['accepted'] }})
      </a>@endif
      @if (\App\Support\PageAccess::visible('admin.creators.index'))<a href="{{ route('admin.creators.index', array_merge(request()->except(['status', 'page']), ['status' => 'active'])) }}"
        class="px-3.5 py-1.5 rounded-full text-xs font-mono transition-colors {{ request('status') === 'active' ? 'bg-cyan-500 text-[#101210] font-bold' : 'text-cyan-400 bg-cyan-500/10 border border-cyan-500/20' }}">
        Active Roster ({{ $counts['active'] }})
      </a>@endif
      @if (\App\Support\PageAccess::visible('admin.creators.index'))<a href="{{ route('admin.creators.index', array_merge(request()->except(['status', 'page']), ['status' => 'rejected'])) }}"
        class="px-3.5 py-1.5 rounded-full text-xs font-mono transition-colors {{ request('status') === 'rejected' ? 'bg-red-500 text-white font-bold' : 'text-red-400 bg-red-500/10 border border-red-500/20' }}">
        Rejected ({{ $counts['rejected'] }})
      </a>@endif
    </div>

    <!-- Search input -->
    <form action="{{ route('admin.creators.index') }}" method="GET" class="flex items-center gap-2">
      @include('admin.partials.dashboard-range-inputs', ['dateRange' => $dashboardDateRange ?? null])
      @isset($recordParameters['list_niche'])
        <input type="hidden" name="niche" value="{{ $recordParameters['list_niche'] }}">
      @endisset
      @if(request('status'))
      <input type="hidden" name="status" value="{{ request('status') }}">
      @endif
      <div class="relative">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Search name, handle..."
          class="px-3.5 py-1.5 bg-white/[0.04] border border-white/10 rounded-xl text-xs text-[#F2F5EC] focus:border-[#D4F54F] outline-none placeholder:text-white/20 w-48 sm:w-64">
      </div>
      <button type="submit" class="px-3 py-1.5 rounded-xl bg-white/10 hover:bg-white/20 text-xs font-mono text-[#F2F5EC] transition-colors">
        Filter
      </button>
      @if(request('search'))
      @if (\App\Support\PageAccess::visible('admin.creators.index'))<a href="{{ route('admin.creators.index', request()->except(['search', 'page'])) }}" class="text-xs text-[#9AA391] hover:text-white font-mono">✕ Clear</a>@endif
      @endif
    </form>
  </div>

  <!-- Table -->
  <div class="glass rounded-3xl border border-white/10 overflow-hidden">
    <div class="overflow-x-auto" role="region" aria-label="Creator application results" tabindex="0">
      <table class="workspace-table w-full text-left border-collapse text-xs">
        <thead>
          <tr class="border-b border-white/[0.08] bg-white/[0.02] text-[#9AA391] font-mono uppercase tracking-wider">
            <th class="py-4 px-6">Creator & Handle</th>
            <th class="py-4 px-6">Platform</th>
            <th class="py-4 px-6">Niche</th>
            <th class="py-4 px-6">Audience Size</th>
            <th class="py-4 px-6">Status</th>
            <th class="py-4 px-6">Applied</th>
            <th class="py-4 px-6 text-right">Action</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-white/[0.06]">
          @forelse($creators as $creator)
          <tr class="hover:bg-white/[0.02] transition-colors">
            <td class="py-4 px-6">
              <div class="font-head font-bold text-sm text-[#F2F5EC]">{{ $creator->name }}</div>
              <div class="font-mono text-cyan-400 mt-0.5">{{ $creator->handle }}</div>
            </td>
            <td class="py-4 px-6">
              <span class="px-2.5 py-1 rounded-md bg-white/[0.04] border border-white/5 font-mono text-[11px] text-[#F2F5EC] uppercase">
                {{ $creator->platform }}
              </span>
            </td>
            <td class="py-4 px-6 font-mono text-[#F2F5EC]">
              {{ ucfirst($creator->niche) }}
            </td>
            <td class="py-4 px-6 font-mono font-semibold text-[#D4F54F]">
              {{ $creator->audience_size }}
            </td>
            <td class="py-4 px-6">
              <span class="px-2.5 py-1 rounded-full text-[10px] font-mono uppercase font-bold tracking-wider {{ $creator->status === 'pending' ? 'bg-amber-500/10 text-amber-400 border border-amber-500/30' : ($creator->status === 'accepted' ? 'bg-[#D4F54F]/10 text-[#D4F54F] border border-[#D4F54F]/30' : ($creator->status === 'active' ? 'bg-cyan-500/10 text-cyan-400 border border-cyan-500/30' : 'bg-red-500/10 text-red-400 border border-red-500/30')) }}">
                {{ $creator->status }}
              </span>
            </td>
            <td class="py-4 px-6 font-mono text-[#9AA391]">
              {{ $creator->created_at->format('M d, Y') }}
            </td>
            <td class="py-4 px-6 text-right">
              @if (\App\Support\PageAccess::visible('admin.creators.show'))<a href="{{ route('admin.creators.show', ['creator' => $creator] + $recordParameters) }}" data-review-record-link
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white/5 hover:bg-cyan-400 hover:text-[#101210] text-[#F2F5EC] font-mono text-xs font-semibold transition-all">
                <span>Dossier</span>
                <span>→</span>
              </a>@endif
            </td>
          </tr>
          @empty
          <tr>
            <td colspan="7" class="py-12 text-center text-xs font-mono text-[#9AA391]">
              No creator applications found matching your criteria.
            </td>
          </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if($creators->hasPages())
    <div class="p-4 border-t border-white/[0.08]">
      {{ $creators->links() }}
    </div>
    @endif
  </div>

</div>
@endsection
