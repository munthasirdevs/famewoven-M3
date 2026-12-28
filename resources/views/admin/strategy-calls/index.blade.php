@extends('admin.layouts.app')

@section('title', 'Clients')
@section('header_title', 'Clients')

@section('content')
  @include('admin.partials.dashboard-record-range', ['dateRange' => $dashboardDateRange ?? null])
<div class="space-y-6">
  @if (auth()->user()->isAdmin())
    @include('admin.intake.tabs', ['intake' => 'Clients'])
  @endif

  <!-- Header & Actions -->
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
      <h2 class="font-head text-2xl font-bold text-[#F2F5EC]">Strategy inquiries</h2>
    </div>
    <div class="flex items-center gap-3">
      @if (\App\Support\PageAccess::visible('admin.strategy-calls.export'))<a href="{{ route('admin.strategy-calls.export', $exportParameters) }}"
        class="glass px-4 py-2.5 rounded-xl text-xs font-mono text-[#F2F5EC] hover:text-[#D4F54F] border border-white/10 flex items-center gap-2 transition-colors">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
        <span>Export CSV</span>
      </a>@endif
    </div>
  </div>

  <x-workspace.intake-form title="Add client" :action="route('admin.strategy-calls.store')" submit="Save client">
    <div class="grid gap-4 sm:grid-cols-2">
      <x-workspace.intake-field name="name" label="Contact name" :required="true" maxlength="255" />
      <x-workspace.intake-field name="company_name" label="Company or brand" :required="true" maxlength="255" />
      <x-workspace.intake-field name="email" label="Work email" type="email" :required="true" maxlength="255" />
      <x-workspace.intake-field name="phone" label="Phone or WhatsApp" type="tel" :required="true" maxlength="50" />
      <x-workspace.intake-field name="goal" label="Campaign goal" :required="true" maxlength="255" />
      <x-workspace.intake-field name="budget" label="Estimated budget" :required="true" maxlength="255" />
    </div>
    <x-workspace.intake-field name="details" label="Campaign details" type="textarea" :required="true" rows="4" />
  </x-workspace.intake-form>

  <!-- Filter & Search Bar -->
  <div class="glass p-4 rounded-2xl border border-white/10 flex flex-col md:flex-row md:items-center justify-between gap-4">
    
    <!-- Status Filter Pills -->
    <div class="flex flex-wrap items-center gap-2">
      @if (\App\Support\PageAccess::visible('admin.strategy-calls.index'))<a href="{{ route('admin.strategy-calls.index', array_merge(request()->except(['status', 'page']), ['status' => 'all'])) }}"
        class="px-3.5 py-1.5 rounded-full text-xs font-mono transition-colors {{ (!request('status') || request('status') === 'all') ? 'bg-[#D4F54F] text-[#101210] font-bold' : 'text-[#9AA391] hover:text-[#F2F5EC] bg-white/[0.04]' }}">
        All ({{ $counts['all'] }})
      </a>@endif
      @if (\App\Support\PageAccess::visible('admin.strategy-calls.index'))<a href="{{ route('admin.strategy-calls.index', array_merge(request()->except(['status', 'page']), ['status' => 'pending'])) }}"
        class="px-3.5 py-1.5 rounded-full text-xs font-mono transition-colors {{ request('status') === 'pending' ? 'bg-amber-500 text-[#101210] font-bold' : 'text-amber-400 bg-amber-500/10 border border-amber-500/20' }}">
        Pending ({{ $counts['pending'] }})
      </a>@endif
      @if (\App\Support\PageAccess::visible('admin.strategy-calls.index'))<a href="{{ route('admin.strategy-calls.index', array_merge(request()->except(['status', 'page']), ['status' => 'reviewed'])) }}"
        class="px-3.5 py-1.5 rounded-full text-xs font-mono transition-colors {{ request('status') === 'reviewed' ? 'bg-cyan-500 text-[#101210] font-bold' : 'text-cyan-400 bg-cyan-500/10 border border-cyan-500/20' }}">
        Reviewed ({{ $counts['reviewed'] }})
      </a>@endif
      @if (\App\Support\PageAccess::visible('admin.strategy-calls.index'))<a href="{{ route('admin.strategy-calls.index', array_merge(request()->except(['status', 'page']), ['status' => 'contacted'])) }}"
        class="px-3.5 py-1.5 rounded-full text-xs font-mono transition-colors {{ request('status') === 'contacted' ? 'bg-[#D4F54F] text-[#101210] font-bold' : 'text-[#D4F54F] bg-[#D4F54F]/10 border border-[#D4F54F]/20' }}">
        Contacted ({{ $counts['contacted'] }})
      </a>@endif
      @if (\App\Support\PageAccess::visible('admin.strategy-calls.index'))<a href="{{ route('admin.strategy-calls.index', array_merge(request()->except(['status', 'page']), ['status' => 'closed'])) }}"
        class="px-3.5 py-1.5 rounded-full text-xs font-mono transition-colors {{ request('status') === 'closed' ? 'bg-white/30 text-white font-bold' : 'text-[#9AA391] bg-white/[0.04]' }}">
        Closed ({{ $counts['closed'] }})
      </a>@endif
    </div>

    <!-- Search input -->
    <form action="{{ route('admin.strategy-calls.index') }}" method="GET" class="flex flex-wrap items-end gap-2">
      @include('admin.partials.dashboard-range-inputs', ['dateRange' => $dashboardDateRange ?? null])
      @if(request('status'))
      <input type="hidden" name="status" value="{{ request('status') }}">
      @endif
      <label class="workspace-label">Service
        <select name="service" class="workspace-field">
          <option value="">All services</option>
          @foreach(config('service_catalog') as $slug => $label)
            <option value="{{ $slug }}" @selected(request('service') === $slug)>{{ $label }}</option>
          @endforeach
        </select>
      </label>
      <div class="min-w-0">
        <label for="strategy-call-search" class="workspace-label">Search strategy calls</label>
        <input id="strategy-call-search" type="search" name="search" value="{{ request('search') }}" placeholder="Company or name"
          class="workspace-field w-full sm:w-64">
      </div>
      <button type="submit" class="workspace-action">
        Filter
      </button>
      @if(request('search'))
      @if (\App\Support\PageAccess::visible('admin.strategy-calls.index'))<a href="{{ route('admin.strategy-calls.index', request()->except(['search', 'page'])) }}" class="text-xs text-[#9AA391] hover:text-white font-mono">✕ Clear</a>@endif
      @endif
    </form>
  </div>

  <!-- Table -->
  <div class="workspace-panel overflow-hidden">
    <div class="overflow-x-auto" role="region" aria-label="Strategy call results" tabindex="0">
      <table class="workspace-table w-full text-left border-collapse">
        <thead>
          <tr class="border-b border-white/[0.08] bg-white/[0.02] text-[#9AA391] font-mono uppercase tracking-wider">
            <th scope="col" class="py-4 px-6">Company & Client</th>
            <th scope="col" class="py-4 px-6">Email / Phone</th>
            <th scope="col" class="py-4 px-6">Goal</th>
            <th scope="col" class="py-4 px-6">Budget Tier</th>
            <th scope="col" class="py-4 px-6">Status</th>
            <th scope="col" class="py-4 px-6">Received</th>
            <th scope="col" class="py-4 px-6 text-right">Action</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-white/[0.06]">
          @forelse($calls as $call)
          <tr class="hover:bg-white/[0.02] transition-colors">
            <td class="py-4 px-6">
              <div class="font-head font-bold text-sm text-[#F2F5EC]">{{ $call->company_name }}</div>
              <div class="text-[#9AA391] mt-0.5">{{ $call->name }}</div>
            </td>
            <td class="py-4 px-6 font-mono">
              <div class="text-[#F2F5EC]">{{ $call->email }}</div>
              <div class="text-[#9AA391] mt-0.5">{{ $call->phone }}</div>
            </td>
            <td class="py-4 px-6">
              <span class="px-2.5 py-1 rounded-md bg-white/[0.04] border border-white/5 font-mono text-[11px] text-[#F2F5EC]">
                {{ $call->goal }}
                @if($call->service)
                  <span class="block text-xs text-[#9AA391]">{{ config('service_catalog')[$call->service] ?? $call->service }}</span>
                @endif
              </span>
            </td>
            <td class="py-4 px-6 font-mono font-semibold text-[#D4F54F]">
              {{ $call->budget }}
            </td>
            <td class="py-4 px-6">
              <span class="px-2.5 py-1 rounded-full text-[10px] font-mono uppercase font-bold tracking-wider {{ $call->status === 'pending' ? 'bg-amber-500/10 text-amber-400 border border-amber-500/30' : ($call->status === 'reviewed' ? 'bg-cyan-500/10 text-cyan-400 border border-cyan-500/30' : ($call->status === 'contacted' ? 'bg-[#D4F54F]/10 text-[#D4F54F] border border-[#D4F54F]/30' : 'bg-white/10 text-[#9AA391]')) }}">
                {{ $call->status }}
              </span>
            </td>
            <td class="py-4 px-6 font-mono text-[#9AA391]">
              {{ $call->created_at->format('M d, Y') }}<br>
              <span class="text-[10px]">{{ $call->created_at->format('h:i A') }}</span>
            </td>
            <td class="py-4 px-6 text-right">
              @if (\App\Support\PageAccess::visible('admin.strategy-calls.show'))<a href="{{ route('admin.strategy-calls.show', ['strategyCall' => $call] + $recordParameters) }}" data-review-record-link
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white/5 hover:bg-[#D4F54F] hover:text-[#101210] text-[#F2F5EC] font-mono text-xs font-semibold transition-all">
                <span>Review</span>
                <span>→</span>
              </a>@endif
            </td>
          </tr>
          @empty
          <tr>
            <td colspan="7" class="workspace-empty">
              {{ $dashboardDateRange || request()->filled('search') || request()->filled('status') ? 'No strategy calls match these filters.' : 'No strategy calls yet.' }}
            </td>
          </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    <!-- Pagination -->
    @if($calls->hasPages())
    <div class="p-4 border-t border-white/[0.08]">
      {{ $calls->links() }}
    </div>
    @endif
  </div>

</div>
@endsection
