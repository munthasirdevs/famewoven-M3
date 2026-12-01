@extends('admin.layouts.app')

@section('title', 'Visitor Telemetry Stream — Famewoven Command')
@section('header_title', 'All Visitor Logs & Request Dossiers')

@section('content')
  @include('admin.partials.dashboard-record-range', ['dateRange' => $dashboardDateRange ?? null])
<div class="space-y-8">

  <!-- Header & Navigation -->
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
      <h2 class="font-head text-2xl font-bold text-[#F2F5EC]">Visitor Request Dossiers</h2>
      <p class="text-xs text-[#9AA391] mt-1">Recorded traffic by page path, referrer, and broad device category.</p>
    </div>

    <div class="flex items-center gap-3">
      <a href="{{ route('admin.traffic.index') }}"
         class="px-4 py-2 rounded-xl bg-white/[0.04] hover:bg-white/[0.08] text-[#F2F5EC] border border-white/10 text-xs font-mono flex items-center gap-1.5 transition-colors">
        <span>← Overview Dashboard</span>
      </a>

      <a href="{{ route('admin.traffic.export', request()->all()) }}"
         class="px-4 py-2 rounded-xl bg-[#D4F54F] text-[#101210] font-mono text-xs font-bold uppercase tracking-wider hover:bg-[#F0FFB0] transition-colors flex items-center gap-1.5 shadow-lg shadow-[#D4F54F]/10">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
        <span>Export Stream CSV</span>
      </a>
    </div>
  </div>

  <!-- Telemetry Counts Summary Bar -->
  <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
    <div class="glass p-3.5 rounded-2xl border border-white/10">
      <div class="text-[10px] font-mono text-[#9AA391] uppercase">Total Recorded Hits</div>
      <div class="font-head text-xl font-bold text-white mt-1">{{ number_format($counts['total_hits']) }}</div>
    </div>
    <div class="glass p-3.5 rounded-2xl border border-white/10">
      <div class="text-[10px] font-mono text-[#9AA391] uppercase">Distinct visitor tokens</div>
      <div class="font-head text-xl font-bold text-cyan-400 mt-1">{{ number_format($counts['unique_visitors']) }}</div>
    </div>
    <div class="glass p-3.5 rounded-2xl border border-white/10">
      <div class="text-[10px] font-mono text-[#9AA391] uppercase">No bot signal</div>
      <div class="font-head text-xl font-bold text-emerald-400 mt-1">{{ number_format($counts['human_hits']) }}</div>
    </div>
    <div class="glass p-3.5 rounded-2xl border border-white/10">
      <div class="text-[10px] font-mono text-[#9AA391] uppercase">Bot signal detected</div>
      <div class="font-head text-xl font-bold text-amber-400 mt-1">{{ number_format($counts['bot_hits']) }}</div>
    </div>
    <div class="glass p-3.5 rounded-2xl border border-white/10">
      <div class="text-[10px] font-mono text-[#9AA391] uppercase">Hits Today</div>
      <div class="font-head text-xl font-bold text-[#D4F54F] mt-1">{{ number_format($counts['today_hits']) }}</div>
    </div>
  </div>

  <!-- Search & Filter Controls -->
  <div class="glass p-5 rounded-2xl border border-white/10">
    <form action="{{ route('admin.traffic.visitors') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
      @include('admin.partials.dashboard-range-inputs', ['dateRange' => $dashboardDateRange ?? null])
      <!-- Search Input -->
      <div class="lg:col-span-2">
        <label for="visitor-search" class="block text-[10px] font-mono uppercase tracking-wider text-[#9AA391] mb-1">Search Keywords</label>
        <input id="visitor-search" type="search" name="search" value="{{ request('search') }}" placeholder="Search page paths, visitor tokens, or referrer domains"
               class="w-full px-3.5 py-2 bg-white/[0.04] border border-white/10 rounded-xl text-xs font-mono text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
      </div>

      <!-- Device Category -->
      <div>
        <label for="visitor-device" class="block text-[10px] font-mono uppercase tracking-wider text-[#9AA391] mb-1">Device category</label>
        <select id="visitor-device" name="device" class="w-full px-3 py-2 bg-[#101210] border border-white/10 rounded-xl text-xs font-mono text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
          <option value="all" {{ request('device') === 'all' || !request('device') ? 'selected' : '' }}>All devices</option>
          <option value="desktop" {{ request('device') === 'desktop' ? 'selected' : '' }}>Desktop</option>
          <option value="mobile" {{ request('device') === 'mobile' ? 'selected' : '' }}>Mobile</option>
          <option value="tablet" {{ request('device') === 'tablet' ? 'selected' : '' }}>Tablet</option>
          <option value="unknown" {{ request('device') === 'unknown' ? 'selected' : '' }}>Unknown</option>
        </select>
      </div>

      <!-- Bot Filter -->
      <div>
        <label for="visitor-bot-filter" class="block text-[10px] font-mono uppercase tracking-wider text-[#9AA391] mb-1">Bot detection</label>
        <select id="visitor-bot-filter" name="bot_filter" class="w-full px-3 py-2 bg-[#101210] border border-white/10 rounded-xl text-xs font-mono text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
          <option value="" {{ !request('bot_filter') ? 'selected' : '' }}>Public traffic (excl. internal)</option>
          <option value="humans" {{ request('bot_filter') === 'humans' ? 'selected' : '' }}>Human verified</option>
          <option value="uncertain" {{ request('bot_filter') === 'uncertain' ? 'selected' : '' }}>Uncertain signal</option>
          <option value="bots" {{ in_array(request('bot_filter'), ['bots', 'known_bots'], true) ? 'selected' : '' }}>Known bot signal</option>
          <option value="internal" {{ request('bot_filter') === 'internal' ? 'selected' : '' }}>Internal staff</option>
          <option value="all" {{ request('bot_filter') === 'all' ? 'selected' : '' }}>All classifications</option>
        </select>
      </div>

      <!-- Submit / Reset -->
      <div class="flex items-end gap-2">
        <button type="submit"
                class="flex-1 py-2 bg-[#D4F54F] text-[#101210] font-mono text-xs font-bold uppercase tracking-wider rounded-xl hover:bg-[#F0FFB0] transition-colors">
          Filter
        </button>
        <a href="{{ route('admin.traffic.visitors') }}"
           class="px-3 py-2 bg-white/[0.04] text-[#9AA391] hover:text-white rounded-xl text-xs font-mono border border-white/10 transition-colors">
          Reset
        </a>
      </div>
    </form>
  </div>

  <!-- Visitors Stream Table -->
  <div class="glass rounded-3xl border border-white/10 overflow-hidden">
    <div class="overflow-x-auto" role="region" aria-label="Visitor activity results" tabindex="0">
      <table class="workspace-table w-full text-left text-xs font-mono">
        <thead class="bg-white/[0.02] text-[#9AA391] uppercase tracking-wider border-b border-white/[0.08]">
          <tr>
            <th class="py-3.5 px-4">Visitor Token</th>
            <th class="py-3.5 px-4">Route Path</th>
            <th class="py-3.5 px-4">Device category / OS</th>
            <th class="py-3.5 px-4">Browser</th>
            <th class="py-3.5 px-4">Referrer Origin</th>
            <th class="py-3.5 px-4">Masked IP address</th>
            <th class="py-3.5 px-4">Timestamp</th>
            <th class="py-3.5 px-4 text-right">Inspect</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-white/[0.04] text-[#F2F5EC]">
          @forelse($visitors as $hit)
            @php
              $pageUrl = $hit->url;
              $referrerOrigin = $hit->referer;
            @endphp
            <tr class="hover:bg-white/[0.02] transition-colors">
              <!-- Visitor Token -->
              <td class="py-3.5 px-4">
                <div class="flex items-center gap-1.5">
                  <span class="w-1.5 h-1.5 rounded-full {{ $hit->is_bot ? 'bg-amber-400' : 'bg-emerald-400' }}" aria-hidden="true"></span>
                  <span class="sr-only">{{ $hit->is_bot ? 'Bot signal detected' : 'No bot signal' }}</span>
                  <span class="font-mono text-white text-[11px] bg-white/[0.04] px-2 py-0.5 rounded border border-white/10">
                    {{ substr($hit->visitor_id, 0, 12) }}...
                  </span>
                </div>
              </td>

              <!-- Path with status badge -->
              <td class="py-3.5 px-4 max-w-[220px]">
                <div class="flex items-center gap-1.5 truncate">
                  <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $hit->status_code === 200 ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20' : 'bg-amber-500/10 text-amber-400 border border-amber-500/20' }}">
                    {{ $hit->method }} {{ $hit->status_code }}
                  </span>
                  <span class="font-medium truncate text-white" title="{{ $hit->path }}">{{ $hit->path }}</span>
                </div>
              </td>

              <!-- Device & OS -->
              <td class="py-3.5 px-4 text-[#9AA391] whitespace-nowrap">
                <span class="text-white">{{ ucfirst($hit->device_type ?? 'unknown') }}</span>
                <span class="text-white/40">/</span>
                <span>{{ $hit->os ?? 'Unknown' }}</span>
              </td>

              <!-- Browser -->
              <td class="py-3.5 px-4 text-[#9AA391] whitespace-nowrap">
                {{ $hit->browser ?? 'Unknown' }}
              </td>

              <!-- Referrer -->
              <td class="py-3.5 px-4 text-[#9AA391] max-w-[160px] truncate" @if ($referrerOrigin) title="{{ $referrerOrigin }}" @endif>
                {{ $hit->referer_domain }}
              </td>

              <!-- Masked IP -->
              <td class="py-3.5 px-4 text-[#9AA391] whitespace-nowrap">
                <span class="inline-flex items-center gap-1">
                  <span>{{ $hit->ip_address ?? 'Unavailable' }}</span>
                </span>
              </td>

              <!-- Timestamp -->
              <td class="py-3.5 px-4 text-[#9AA391] whitespace-nowrap">
                <div title="{{ $hit->created_at->format('Y-m-d H:i:s T') }}">
                  {{ $hit->created_at->diffForHumans() }}
                </div>
              </td>

              <!-- Inspect Action -->
              <td class="py-3.5 px-4 text-right">
                <button type="button"
                        onclick="document.getElementById('hit-modal-{{ $hit->id }}').classList.remove('hidden')"
                        class="px-2.5 py-1 rounded-lg bg-white/[0.04] hover:bg-white/[0.1] text-xs font-mono text-[#D4F54F] border border-white/10 transition-colors">
                  Dossier
                </button>

                <!-- Dossier Modal for Individual Hit -->
                <div id="hit-modal-{{ $hit->id }}" class="hidden fixed inset-0 z-50 bg-black/80 grid place-items-center p-4 text-left">
                  <div class="glass p-6 sm:p-8 rounded-3xl max-w-xl w-full border border-white/10 relative">
                    <div class="flex items-center justify-between mb-4 pb-3 border-b border-white/10">
                      <div>
                        <div class="label-caps text-[#D4F54F] mb-1">Inbound Hit #{{ $hit->id }}</div>
                        <h4 class="font-head text-lg font-bold text-white">Visitor Request Dossier</h4>
                      </div>
                      <button onclick="document.getElementById('hit-modal-{{ $hit->id }}').classList.add('hidden')" class="text-[#9AA391] hover:text-white">✕</button>
                    </div>

                    <dl class="space-y-3 text-xs font-mono">
                      <div class="flex justify-between py-1 border-b border-white/[0.04]">
                        <dt class="text-[#9AA391]">Visitor Token</dt>
                        <dd class="text-white select-all">{{ $hit->visitor_id }}</dd>
                      </div>
                      <div class="flex justify-between py-1 border-b border-white/[0.04]">
                        <dt class="text-[#9AA391]">Analytics session token</dt>
                        <dd class="text-white select-all">{{ $hit->session_id ?? 'N/A' }}</dd>
                      </div>
                      <div class="flex justify-between py-1 border-b border-white/[0.04]">
                        <dt class="text-[#9AA391]">Path &amp; Status</dt>
                        <dd class="text-[#D4F54F]">{{ $hit->method }} {{ $hit->path }} ({{ $hit->status_code }})</dd>
                      </div>
                      <div class="flex justify-between py-1 border-b border-white/[0.04]">
                        <dt class="text-[#9AA391]">Page URL</dt>
                        <dd class="text-white truncate max-w-[320px]" @if ($pageUrl) title="{{ $pageUrl }}" @endif>{{ $pageUrl ?? 'Unavailable' }}</dd>
                      </div>
                      <div class="flex justify-between py-1 border-b border-white/[0.04]">
                        <dt class="text-[#9AA391]">Referrer origin</dt>
                        <dd class="text-white truncate max-w-[320px]" @if ($referrerOrigin) title="{{ $referrerOrigin }}" @endif>{{ $referrerOrigin ?? 'Direct / None' }}</dd>
                      </div>
                      <div class="flex justify-between py-1 border-b border-white/[0.04]">
                        <dt class="text-[#9AA391]">Masked IP address</dt>
                        <dd class="text-white">{{ $hit->ip_address ?? 'Unavailable' }}</dd>
                      </div>
                      <div class="flex justify-between py-1 border-b border-white/[0.04]">
                        <dt class="text-[#9AA391]">Device category / OS / browser</dt>
                        <dd class="text-white">{{ ucfirst($hit->device_type ?? 'unknown') }} · {{ $hit->os ?? 'Unknown' }} · {{ $hit->browser ?? 'Unknown' }}</dd>
                      </div>
                      <div class="flex justify-between py-1 border-b border-white/[0.04]">
                        <dt class="text-[#9AA391]">Traffic Classification</dt>
                        <dd class="{{ $hit->is_bot ? 'text-amber-400' : 'text-emerald-400' }}">
                          {{ $hit->is_bot ? 'Bot signal detected' : 'No bot signal' }}
                        </dd>
                      </div>
                      <div class="flex justify-between py-1 border-b border-white/[0.04]">
                        <dt class="text-[#9AA391]">Exact Timestamp</dt>
                        <dd class="text-white">{{ $hit->created_at->format('Y-m-d H:i:s T') }}</dd>
                      </div>
                    </dl>

                    <div class="mt-6 flex justify-end">
                      <button type="button"
                              onclick="document.getElementById('hit-modal-{{ $hit->id }}').classList.add('hidden')"
                              class="px-4 py-2 bg-white/[0.05] hover:bg-white/[0.1] text-xs font-mono rounded-xl text-white">
                        Close Dossier
                      </button>
                    </div>
                  </div>
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="8" class="py-12 text-center text-[#9AA391]">
                No visitor traffic logs found matching the filter criteria.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    <!-- Pagination -->
    @if($visitors->hasPages())
      <div class="p-4 border-t border-white/[0.08] flex items-center justify-between text-xs font-mono">
        {{ $visitors->links() }}
      </div>
    @endif
  </div>

  <!-- Retention & Data Rights Policy Card (Super Admin / Admin) -->
  @if(auth()->user()->isAdmin())
    <div class="glass p-6 rounded-3xl border border-white/10 space-y-5">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h4 class="font-head text-base font-bold text-white">Traffic retention &amp; data rights</h4>
          <p class="text-xs font-mono text-[#9AA391] mt-1">
            Default schedule: 30-day event detail &amp; security IP retention, 13-month aggregate trends ({{ number_format($aggregateDaysCount ?? 0) }} day buckets stored), 24h statistical exceptions.
          </p>
        </div>
        <form action="{{ route('admin.traffic.purge') }}" method="POST" onsubmit="return confirm('Enforce retention schedule (aggregate trends and remove expired records older than 30 days)?');">
          @csrf
          <input type="hidden" name="days" value="30">
          <button type="submit"
                  class="px-4 py-2 rounded-xl bg-red-500/10 hover:bg-red-500/20 text-red-400 border border-red-500/20 text-xs font-mono font-medium transition-colors">
            Enforce 30-Day Retention Purge
          </button>
        </form>
      </div>

      <div class="pt-4 border-t border-white/[0.08] grid grid-cols-1 lg:grid-cols-2 gap-4">
        <form action="{{ route('admin.traffic.rights.delete') }}" method="POST" class="flex flex-wrap items-center gap-2">
          @csrf
          <label for="rights-visitor-id" class="sr-only">Visitor token for rights erasure</label>
          <input id="rights-visitor-id" type="text" name="visitor_id" required placeholder="Visitor ID token (fw_...)"
                 class="flex-1 min-w-[200px] px-3 py-2 bg-white/[0.04] border border-white/10 rounded-xl text-xs font-mono text-[#F2F5EC]">
          <button type="submit"
                  class="px-3.5 py-2 rounded-xl bg-amber-500/10 hover:bg-amber-500/20 text-amber-300 border border-amber-500/20 text-xs font-mono">
            Erase Visitor Data
          </button>
        </form>
        <div class="text-xs font-mono text-[#9AA391] flex items-center justify-between">
          <span>Fulfilled rights requests (hashed audit):</span>
          <span class="text-[#F2F5EC] font-bold">{{ isset($rightsRequests) ? $rightsRequests->count() : 0 }} recent</span>
        </div>
      </div>
    </div>
  @endif

</div>

<!-- Modal Esc & Backdrop handler -->
<script>
  document.addEventListener('DOMContentLoaded', function () {
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        document.querySelectorAll('[id^="hit-modal-"]').forEach(function (modal) {
          modal.classList.add('hidden');
        });
      }
    });
    document.querySelectorAll('[id^="hit-modal-"]').forEach(function (modal) {
      modal.addEventListener('click', function (e) {
        if (e.target === modal) {
          modal.classList.add('hidden');
        }
      });
    });
  });
</script>
@endsection

