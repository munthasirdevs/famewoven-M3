@extends('admin.layouts.app')

@section('title', 'Traffic Intelligence — Famewoven Command')
@section('header_title', 'Traffic Analytics & Visitor Intelligence')

@section('content')
@php
  $filterParams = [
    'period' => $period,
    'timezone' => $timezone,
    'filter_bot' => $filterBot ? '1' : '0',
    'include_uncertain' => $includeUncertain ? '1' : '0',
    'include_internal' => $includeInternal ? '1' : '0',
  ];
@endphp
<div class="space-y-8" data-traffic-dashboard data-snapshot-url="{{ route('admin.traffic.snapshot', $filterParams) }}">

  <!-- Header Controls: Time Period, Timezone, Bot/Uncertain/Internal Toggles, Refresh, CSV Export -->
  <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
    <div>
      <div class="label-caps text-[#D4F54F] mb-1">Audience & Reach Telemetry</div>
      <h2 class="font-head text-2xl font-bold text-[#F2F5EC]">Platform Traffic Intelligence</h2>
      <p class="text-xs text-[#9AA391] mt-1">Recorded public traffic by page, source category, and device category.</p>
    </div>

    <!-- Actions & Filter Controls -->
    <div class="flex flex-wrap items-center gap-3">
      <!-- Period Selector -->
      <div class="flex items-center rounded-xl bg-white/[0.03] border border-white/10 p-1 text-xs font-mono">
        @if (\App\Support\PageAccess::visible('admin.traffic.index'))<a href="{{ route('admin.traffic.index', ['period' => 'today'] + $filterParams) }}"
           class="px-3 py-1.5 rounded-lg transition-colors {{ $period === 'today' ? 'bg-[#D4F54F] text-[#101210] font-bold' : 'text-[#9AA391] hover:text-white' }}">
          Today
        </a>@endif
        @if (\App\Support\PageAccess::visible('admin.traffic.index'))<a href="{{ route('admin.traffic.index', ['period' => '7d'] + $filterParams) }}"
           class="px-3 py-1.5 rounded-lg transition-colors {{ $period === '7d' ? 'bg-[#D4F54F] text-[#101210] font-bold' : 'text-[#9AA391] hover:text-white' }}">
          7 Days
        </a>@endif
        @if (\App\Support\PageAccess::visible('admin.traffic.index'))<a href="{{ route('admin.traffic.index', ['period' => '30d'] + $filterParams) }}"
           class="px-3 py-1.5 rounded-lg transition-colors {{ $period === '30d' ? 'bg-[#D4F54F] text-[#101210] font-bold' : 'text-[#9AA391] hover:text-white' }}">
          30 Days
        </a>@endif
        @if (\App\Support\PageAccess::visible('admin.traffic.index'))<a href="{{ route('admin.traffic.index', ['period' => 'all'] + $filterParams) }}"
           class="px-3 py-1.5 rounded-lg transition-colors {{ $period === 'all' ? 'bg-[#D4F54F] text-[#101210] font-bold' : 'text-[#9AA391] hover:text-white' }}">
          All Time
        </a>@endif
      </div>

      <!-- Reporting Timezone Selector -->
      <form action="{{ route('admin.traffic.index') }}" method="GET" class="flex items-center gap-1.5">
        <input type="hidden" name="period" value="{{ $period }}">
        <input type="hidden" name="filter_bot" value="{{ $filterBot ? '1' : '0' }}">
        <input type="hidden" name="include_uncertain" value="{{ $includeUncertain ? '1' : '0' }}">
        <input type="hidden" name="include_internal" value="{{ $includeInternal ? '1' : '0' }}">
        <label for="traffic-timezone" class="sr-only">Reporting timezone</label>
        <select id="traffic-timezone" name="timezone" onchange="this.form.submit()"
          class="px-3 py-2 rounded-xl bg-white/[0.03] border border-white/10 text-xs font-mono text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
          @foreach(['Asia/Dhaka', 'UTC', 'America/New_York', 'Europe/London', 'Asia/Singapore'] as $tz)
            <option value="{{ $tz }}" @selected($timezone === $tz) class="bg-[#101210]">{{ $tz }}</option>
          @endforeach
          @if(!in_array($timezone, ['Asia/Dhaka', 'UTC', 'America/New_York', 'Europe/London', 'Asia/Singapore'], true))
            <option value="{{ $timezone }}" selected class="bg-[#101210]">{{ $timezone }}</option>
          @endif
        </select>
      </form>

      <!-- Bot Filter Toggle -->
      @if (\App\Support\PageAccess::visible('admin.traffic.index'))<a href="{{ route('admin.traffic.index', ['filter_bot' => $filterBot ? '0' : '1'] + $filterParams) }}"
         class="px-3.5 py-2 rounded-xl border text-xs font-mono flex items-center gap-2 transition-colors {{ $filterBot ? 'bg-amber-500/10 border-amber-500/30 text-amber-300' : 'bg-white/[0.03] border-white/10 text-[#9AA391] hover:text-white' }}">
        <span class="w-1.5 h-1.5 rounded-full {{ $filterBot ? 'bg-amber-400' : 'bg-emerald-400' }}"></span>
        <span>{{ $filterBot ? 'Including known bots' : 'Excluding known bots' }} ({{ number_format($categoryCounts['known_bot'] ?? 0) }})</span>
      </a>@endif

      <!-- Uncertain Classification Toggle -->
      @if (\App\Support\PageAccess::visible('admin.traffic.index'))<a href="{{ route('admin.traffic.index', ['include_uncertain' => $includeUncertain ? '0' : '1'] + $filterParams) }}"
         class="px-3.5 py-2 rounded-xl border text-xs font-mono flex items-center gap-2 transition-colors {{ $includeUncertain ? 'bg-white/[0.03] border-white/10 text-[#9AA391] hover:text-white' : 'bg-purple-500/10 border-purple-500/30 text-purple-300' }}">
        <span>{{ $includeUncertain ? 'Including uncertain' : 'Excluding uncertain' }} ({{ number_format($categoryCounts['uncertain'] ?? 0) }})</span>
      </a>@endif

      <!-- Manual Refresh -->
      <button type="button" data-traffic-refresh
         class="px-3.5 py-2 rounded-xl bg-white/[0.04] hover:bg-white/[0.08] text-[#F2F5EC] border border-white/10 text-xs font-mono transition-colors">
        Refresh now
      </button>

      <!-- Full Visitor Logs Link -->
      @if (\App\Support\PageAccess::visible('admin.traffic.visitors'))<a href="{{ route('admin.traffic.visitors') }}"
         class="px-3.5 py-2 rounded-xl bg-white/[0.04] hover:bg-white/[0.08] text-[#F2F5EC] border border-white/10 text-xs font-mono flex items-center gap-1.5 transition-colors">
        <svg class="w-4 h-4 text-[#D4F54F]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
        <span>All Visitor Logs →</span>
      </a>@endif

      <!-- Export CSV -->
      @if (\App\Support\PageAccess::visible('admin.traffic.export'))<a href="{{ route('admin.traffic.export', $filterParams) }}"
         class="px-3.5 py-2 rounded-xl bg-[#D4F54F] text-[#101210] font-mono text-xs font-bold uppercase tracking-wider hover:bg-[#F0FFB0] transition-colors flex items-center gap-1.5 shadow-lg shadow-[#D4F54F]/10">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
        <span>Export CSV</span>
      </a>@endif
    </div>
  </div>

  <!-- Freshness, Event Delay & Ingestion Health Status Bar (TRF07 / TRF09) -->
  <div class="glass px-5 py-3.5 rounded-2xl border border-white/10 flex flex-wrap items-center justify-between gap-4 text-xs font-mono">
    <div class="flex flex-wrap items-center gap-4 text-[#9AA391]">
      <span class="px-2.5 py-1 rounded-full bg-emerald-500/10 border border-emerald-500/30 text-emerald-300" data-traffic-freshness="live">
        Live · 60s refresh
      </span>
      <span>Timezone: <strong class="text-[#F2F5EC]">{{ $timezone }}</strong></span>
      <span>Interval: <strong class="text-[#F2F5EC]">{{ strtoupper($period) }}</strong></span>
      <span>Last updated: <strong class="text-[#F2F5EC]" data-traffic-updated>{{ $lastUpdatedDisplay }}</strong></span>
      <span>Event delay: <strong class="text-[#F2F5EC]" data-traffic-delay>{{ $eventDelaySeconds === null ? 'Unavailable' : $eventDelaySeconds.'s' }}</strong></span>
    </div>
    <div class="flex flex-wrap items-center gap-4 text-[#9AA391]">
      <span>Internal staff excluded: <strong class="text-[#F2F5EC]">{{ number_format($categoryCounts['internal'] ?? 0) }}</strong></span>
      <span>Quarantined (24h): <strong class="{{ $quarantined24h > 0 ? 'text-amber-300' : 'text-[#F2F5EC]' }}">{{ number_format($quarantined24h) }}</strong></span>
      <span>Ingestion errors (24h): <strong class="{{ $ingestionFailures24h > 0 ? 'text-red-400' : 'text-[#F2F5EC]' }}">{{ number_format($ingestionFailures24h) }}</strong></span>
    </div>
  </div>

  <div data-traffic-stale-banner hidden role="status" class="px-5 py-3 rounded-2xl border border-amber-500/40 bg-amber-500/10 text-amber-200 text-xs font-mono">
    Stale: Live refresh could not reach the traffic source. Showing the last confirmed totals from {{ $lastUpdatedDisplay }}.
  </div>

  <!-- Primary KPI Cards Grid (TRF06 / TRF10) -->
  @if (($totalEvents ?? 0) === 0)
    <section class="glass px-5 py-4 rounded-2xl border border-[#D4F54F]/20 bg-[#D4F54F]/[0.03]" aria-label="Traffic reporting status">
      <h2 class="font-head text-sm font-bold text-[#F2F5EC]">No consented traffic events in this view yet</h2>
      <p class="mt-1 text-xs leading-relaxed text-[#9AA391]">Famewoven records public-site analytics after visitors opt in to optional analytics. Check the date range and filters above, then revisit as consented activity is recorded.</p>
    </section>
  @endif
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
    <!-- Recorded page views -->
    <div class="glass p-5 rounded-2xl border border-white/10 relative overflow-hidden group hover:border-[#D4F54F]/30 transition-colors">
      <div class="text-[10px] font-mono uppercase tracking-wider text-[#9AA391] mb-2 flex items-center justify-between">
        <span>Recorded traffic events</span>
        <span class="w-2 h-2 rounded-full bg-[#D4F54F]"></span>
      </div>
      <div class="font-head text-3xl font-bold text-[#F2F5EC] tracking-tight" data-metric="pageviews">
        {{ number_format($totalPageviews) }}
      </div>
      <div class="mt-2 text-xs font-mono text-[#D4F54F] flex items-center gap-1.5">
        <span class="w-1.5 h-1.5 rounded-full bg-[#D4F54F] animate-pulse"></span>
        <span data-metric="today_pageviews">{{ number_format($todayPageviews) }} recorded today</span>
      </div>
    </div>

    <!-- Distinct visitor tokens -->
    <div class="glass p-5 rounded-2xl border border-white/10 relative overflow-hidden group hover:border-cyan-500/30 transition-colors">
      <div class="text-[10px] font-mono uppercase tracking-wider text-[#9AA391] mb-2 flex items-center justify-between">
        <span>Distinct visitor tokens</span>
        <span class="w-2 h-2 rounded-full bg-cyan-400"></span>
      </div>
      <div class="font-head text-3xl font-bold text-[#F2F5EC] tracking-tight" data-metric="uniques">
        {{ $uniqueVisitorsDisplay }}
      </div>
      <div class="mt-2 text-xs font-mono text-cyan-400 flex items-center gap-1.5">
        <span class="w-1.5 h-1.5 rounded-full bg-cyan-400"></span>
        <span data-metric="today_uniques">{{ $uniqueVisitorsDisplay === 'Unavailable' ? 'Measurement unavailable' : number_format($todayUniques).' visitor tokens today' }}</span>
      </div>
    </div>

    <!-- Total Sessions (30-min inactivity window) -->
    <div class="glass p-5 rounded-2xl border border-white/10 relative overflow-hidden group hover:border-purple-500/30 transition-colors">
      <div class="text-[10px] font-mono uppercase tracking-wider text-[#9AA391] mb-2 flex items-center justify-between">
        <span>Distinct analytics sessions</span>
        <span class="w-2 h-2 rounded-full bg-purple-400"></span>
      </div>
      <div class="font-head text-3xl font-bold text-[#F2F5EC] tracking-tight" data-metric="sessions">
        {{ number_format($totalSessions) }}
      </div>
      <div class="mt-2 text-xs font-mono text-purple-300" data-metric="avg_views">
        @if ($totalSessions > 0)
          {{ $avgViewsPerSession }} events / 30m session
        @else
          No sessions to average yet
        @endif
      </div>
    </div>

    <!-- Recent Activity (5-min window) -->
    <div class="glass p-5 rounded-2xl border border-white/10 relative overflow-hidden group hover:border-emerald-500/30 transition-colors">
      <div class="text-[10px] font-mono uppercase tracking-wider text-[#9AA391] mb-2 flex items-center justify-between">
        <span>Recent activity (5m)</span>
        <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
      </div>
      <div class="font-head text-3xl font-bold text-[#F2F5EC] tracking-tight" data-metric="recent_activity">
        {{ number_format($recentActivity5m) }}
      </div>
      <div class="mt-2 text-xs font-mono text-[#9AA391]">
        Masked IP address active
      </div>
    </div>

    <!-- Defined Conversions -->
    <div class="glass p-5 rounded-2xl border border-white/10 relative overflow-hidden group hover:border-[#D4F54F]/30 transition-colors">
      <div class="text-[10px] font-mono uppercase tracking-wider text-[#9AA391] mb-2 flex items-center justify-between">
        <span>Defined conversions</span>
        <span class="w-2 h-2 rounded-full bg-[#D4F54F]"></span>
      </div>
      <div class="font-head text-3xl font-bold text-[#F2F5EC] tracking-tight" data-metric="conversions">
        {{ number_format($conversionsCount) }}
      </div>
      <div class="mt-2 text-xs font-mono text-[#9AA391]">
        {{ number_format($conversionBreakdown['inquiry_submitted'] ?? 0) }} calls · {{ number_format($conversionBreakdown['creator_application_submitted'] ?? 0) }} creators
      </div>
    </div>
  </div>

  <!-- Interactive Daily Traffic Line Graph (SVG Vector Curve) -->
  <div class="glass p-6 sm:p-8 rounded-3xl border border-white/10 relative overflow-hidden">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6 pb-4 border-b border-white/[0.08]">
      <div>
        <div class="label-caps text-[#D4F54F] mb-1">Volume Velocity</div>
        <h3 class="font-head text-lg font-bold text-[#F2F5EC]">Traffic Timeline &amp; Velocity Curves</h3>
      </div>
      <div class="flex items-center gap-5 text-xs font-mono">
        <div class="flex items-center gap-2">
          <span class="w-3.5 h-1.5 rounded-full bg-[#D4F54F] shadow-sm shadow-[#D4F54F]/50"></span>
          <span class="text-[#F2F5EC] font-medium">Recorded events</span>
        </div>
        <div class="flex items-center gap-2">
          <span class="w-3.5 h-1.5 rounded-full bg-cyan-400 shadow-sm shadow-cyan-400/50"></span>
          <span class="text-[#F2F5EC] font-medium">Distinct visitor tokens</span>
        </div>
      </div>
    </div>

    <!-- SVG Line Graph Container -->
    @if(count($chartData) > 0)
    <div class="w-full overflow-x-auto pb-2">
      <div class="min-w-[640px]">
        <svg viewBox="0 0 {{ $svgWidth }} {{ $svgHeight }}" class="w-full h-auto overflow-visible select-none" xmlns="http://www.w3.org/2000/svg">
          <defs>
            <!-- Pageviews Area Gradient (Lime) -->
            <linearGradient id="viewsGradient" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stop-color="#D4F54F" stop-opacity="0.25" />
              <stop offset="100%" stop-color="#D4F54F" stop-opacity="0.0" />
            </linearGradient>

            <!-- Unique Visitors Area Gradient (Cyan) -->
            <linearGradient id="uniquesGradient" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stop-color="#22D3EE" stop-opacity="0.18" />
              <stop offset="100%" stop-color="#22D3EE" stop-opacity="0.0" />
            </linearGradient>

            <!-- Line Glow Filter -->
            <filter id="glowLime" x="-20%" y="-20%" width="140%" height="140%">
              <feDropShadow dx="0" dy="2" stdDeviation="3" flood-color="#D4F54F" flood-opacity="0.35" />
            </filter>
          </defs>

          <!-- Horizontal Grid Lines & Y-Axis Labels -->
          @foreach($yTicks as $tick)
            <line x1="48" y1="{{ $tick['y'] }}" x2="968" y2="{{ $tick['y'] }}" stroke="rgba(255,255,255,0.06)" stroke-dasharray="3 4" stroke-width="1" />
            <text x="40" y="{{ $tick['y'] + 4 }}" text-anchor="end" fill="#9AA391" font-size="10" font-family="'JetBrains Mono', monospace">
              {{ $tick['val'] }}
            </text>
          @endforeach

          <!-- Base Axis Line -->
          <line x1="48" y1="{{ $zeroY }}" x2="968" y2="{{ $zeroY }}" stroke="rgba(255,255,255,0.12)" stroke-width="1.5" />

          <!-- Gradient Area Fills -->
          @if(!empty($viewsSvg['area']))
            <path d="{{ $viewsSvg['area'] }}" fill="url(#viewsGradient)" />
          @endif
          @if(!empty($uniquesSvg['area']))
            <path d="{{ $uniquesSvg['area'] }}" fill="url(#uniquesGradient)" />
          @endif

          <!-- Unique Visitors Line (Cyan) -->
          @if(!empty($uniquesSvg['line']))
            <path d="{{ $uniquesSvg['line'] }}" fill="none" stroke="#22D3EE" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
          @endif

          <!-- Pageviews Line (Lime with glow) -->
          @if(!empty($viewsSvg['line']))
            <path d="{{ $viewsSvg['line'] }}" fill="none" stroke="#D4F54F" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" filter="url(#glowLime)" />
          @endif

          <!-- Nodes & Tooltips: Pageviews -->
          @foreach($viewsPoints as $pt)
            <g class="group cursor-pointer">
              <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="4" fill="#080A07" stroke="#D4F54F" stroke-width="2.5" class="transition-all group-hover:r-6" />
              <!-- X Axis Label -->
              <text x="{{ $pt['x'] }}" y="235" text-anchor="middle" fill="#9AA391" font-size="9" font-family="'JetBrains Mono', monospace" class="group-hover:fill-white font-medium">
                {{ $pt['label'] }}
              </text>
              <!-- Hover Pill -->
              <g class="opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none">
                <rect x="{{ $pt['x'] - 55 }}" y="{{ max(4, $pt['y'] - 38) }}" width="110" height="28" rx="6" fill="#101210" stroke="rgba(212,245,79,0.4)" stroke-width="1" />
                <text x="{{ $pt['x'] }}" y="{{ max(4, $pt['y'] - 38) + 18 }}" text-anchor="middle" fill="#D4F54F" font-size="10" font-family="'JetBrains Mono', monospace" font-weight="bold">
                  {{ number_format($pt['val']) }} events
                </text>
              </g>
            </g>
          @endforeach

          <!-- Nodes & Tooltips: Unique Visitors -->
          @foreach($uniquesPoints as $pt)
            <g class="group cursor-pointer">
              <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="3" fill="#080A07" stroke="#22D3EE" stroke-width="2" class="transition-all group-hover:r-5" />
            </g>
          @endforeach

        </svg>
      </div>
    </div>
    @else
    <div class="h-44 grid place-items-center text-xs font-mono text-[#9AA391]">
      No consented Famewoven public-site activity matches this timeframe yet.
    </div>
    @endif
  </div>

  <!-- Dual Split: Top Visited Pages & Top Referrers -->
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
    
    <!-- Top Visited Pages -->
    <div class="glass p-6 sm:p-8 rounded-3xl border border-white/10">
      <div class="flex items-center justify-between mb-6 pb-4 border-b border-white/[0.08]">
        <div>
          <div class="label-caps text-[#D4F54F] mb-1">Engagement Heatmap</div>
          <h3 class="font-head text-lg font-bold text-[#F2F5EC]">Top Visited URLs</h3>
        </div>
        <span class="text-xs font-mono text-[#9AA391]">{{ count($topPages) }} routes</span>
      </div>

      <div class="space-y-4">
        @forelse($topPages as $page)
          @php
            $percentage = $totalPageviews > 0 ? round(($page->views / $totalPageviews) * 100, 1) : 0;
            $path = $page->path;
            $pathLabel = $path === '/' ? '/ (Home)' : ($path ?: 'Unavailable');
            $isLocalPath = is_string($path)
                && str_starts_with($path, '/')
                && ! str_starts_with($path, '//')
                && ! str_contains($path, '\\')
                && preg_match('/[\x00-\x1f\x7f]/', $path) === 0;
          @endphp
          <div class="space-y-1.5">
            <div class="flex items-center justify-between text-xs font-mono">
              @if ($isLocalPath)
              <a href="{{ $path }}" target="_blank" rel="noopener" class="text-[#F2F5EC] hover:text-[#D4F54F] font-medium truncate max-w-[280px]">
                {{ $pathLabel }}
              </a>
              @else
              <span class="text-[#F2F5EC] font-medium truncate max-w-[280px]">{{ $pathLabel }}</span>
              @endif
              <div class="flex items-center gap-3 text-right">
                <span class="text-[#9AA391]" title="Counts below 3 are masked for visitor privacy">{{ \App\Services\TrafficAnalyticsService::formatMaskedCount((int) $page->uniques) }} tokens</span>
                <span class="text-white font-bold">{{ \App\Services\TrafficAnalyticsService::formatMaskedCount((int) $page->views) }}</span>
                <span class="text-[10px] text-[#D4F54F] w-10 text-right">{{ $percentage }}%</span>
              </div>
            </div>
            <!-- Progress bar -->
            <div class="w-full h-1.5 bg-white/[0.04] rounded-full overflow-hidden">
              <div class="h-full bg-gradient-to-r from-[#D4F54F] to-[#7CB83A] rounded-full" style="width: {{ $percentage }}%;"></div>
            </div>
          </div>
        @empty
          <div class="text-xs font-mono text-[#9AA391] py-8 text-center">
            No route traffic logged yet.
          </div>
        @endforelse
      </div>
    </div>

    <!-- Referral Categories & Referrers -->
    <div class="glass p-6 sm:p-8 rounded-3xl border border-white/10">
      <div class="flex items-center justify-between mb-6 pb-4 border-b border-white/[0.08]">
        <div>
          <div class="label-caps text-cyan-400 mb-1">Inbound Attribution</div>
          <h3 class="font-head text-lg font-bold text-[#F2F5EC]">Approved Referral Categories & Sources</h3>
        </div>
        <span class="text-xs font-mono text-[#9AA391]">{{ count($topReferrers) }} sources</span>
      </div>

      @if(count($referralCategories) > 0)
        <div class="grid grid-cols-2 gap-2.5 mb-6">
          @foreach($referralCategories as $cat)
            <div class="px-3.5 py-2.5 rounded-xl bg-white/[0.03] border border-white/10 text-xs font-mono flex items-center justify-between">
              <span class="text-[#9AA391]">{{ $cat->label }}</span>
              <span class="text-[#F2F5EC] font-bold">{{ \App\Services\TrafficAnalyticsService::formatMaskedCount((int) $cat->count) }}</span>
            </div>
          @endforeach
        </div>
      @endif

      <div class="space-y-4">
        @forelse($topReferrers as $ref)
          @php
            $share = $totalEvents > 0 ? round(($ref->count / $totalEvents) * 100, 1) : 0;
          @endphp
          <div class="space-y-1.5">
            <div class="flex items-center justify-between text-xs font-mono">
              <span class="text-[#F2F5EC] font-medium flex items-center gap-2">
                @if(str_contains((string) $ref->referer_domain, 'Direct'))
                  <span class="w-2 h-2 rounded-full bg-[#D4F54F]"></span>
                @elseif(str_contains((string) $ref->referer_domain, 'Search') || str_contains((string) $ref->referer_domain, 'Google'))
                  <span class="w-2 h-2 rounded-full bg-cyan-400"></span>
                @elseif(str_contains((string) $ref->referer_domain, 'Twitter') || str_contains((string) $ref->referer_domain, 'X'))
                  <span class="w-2 h-2 rounded-full bg-white"></span>
                @else
                  <span class="w-2 h-2 rounded-full bg-purple-400"></span>
                @endif
                {{ $ref->referer_domain ?? 'Direct / None' }}
              </span>
              <div class="flex items-center gap-3">
                <span class="text-white font-bold">{{ \App\Services\TrafficAnalyticsService::formatMaskedCount((int) $ref->count) }}</span>
                <span class="text-[10px] text-cyan-400 w-10 text-right">{{ $share }}%</span>
              </div>
            </div>
            <!-- Progress bar -->
            <div class="w-full h-1.5 bg-white/[0.04] rounded-full overflow-hidden">
              <div class="h-full bg-gradient-to-r from-cyan-400 to-blue-500 rounded-full" style="width: {{ $share }}%;"></div>
            </div>
          </div>
        @empty
          <div class="text-xs font-mono text-[#9AA391] py-8 text-center">
            No referrer sources captured yet.
          </div>
        @endforelse
      </div>
    </div>

  </div>

  <!-- Triple Audience Technology Breakdown -->
  <div class="grid grid-cols-1 md:grid-cols-3 gap-6">

    <!-- Device Categories -->
    <div class="glass p-6 rounded-3xl border border-white/10">
      <h4 class="font-head text-base font-bold text-[#F2F5EC] mb-4">Device Categories</h4>
      <div class="space-y-3">
        @forelse($devices as $dev)
          @php
            $devShare = $totalPageviews > 0 ? round(($dev->count / $totalPageviews) * 100, 1) : 0;
          @endphp
          <div>
            <div class="flex items-center justify-between text-xs font-mono mb-1">
              <span class="text-[#F2F5EC]">{{ ucfirst($dev->device_type ?? 'unknown') }}</span>
              <span class="text-[#9AA391]">{{ number_format($dev->count) }} ({{ $devShare }}%)</span>
            </div>
            <div class="w-full h-1.5 bg-white/[0.04] rounded-full overflow-hidden">
              <div class="h-full bg-[#D4F54F] rounded-full" style="width: {{ $devShare }}%;"></div>
            </div>
          </div>
        @empty
          <div class="text-xs font-mono text-[#9AA391]">No device data</div>
        @endforelse
      </div>
    </div>

    <!-- Browsers -->
    <div class="glass p-6 rounded-3xl border border-white/10">
      <div class="label-caps text-cyan-400 mb-1">Client software</div>
      <h4 class="font-head text-base font-bold text-[#F2F5EC] mb-4">Browsers</h4>
      <div class="space-y-3">
        @forelse($browsers as $browser)
          @php
            $bShare = $totalPageviews > 0 ? round(($browser->count / $totalPageviews) * 100, 1) : 0;
          @endphp
          <div>
            <div class="flex items-center justify-between text-xs font-mono mb-1">
              <span class="text-[#F2F5EC]">{{ $browser->browser ?? 'Unknown' }}</span>
              <span class="text-[#9AA391]">{{ number_format($browser->count) }} ({{ $bShare }}%)</span>
            </div>
            <div class="w-full h-1.5 bg-white/[0.04] rounded-full overflow-hidden">
              <div class="h-full bg-cyan-400 rounded-full" style="width: {{ $bShare }}%;"></div>
            </div>
          </div>
        @empty
          <div class="text-xs font-mono text-[#9AA391]">No browser data</div>
        @endforelse
      </div>
    </div>

    <!-- Operating Systems -->
    <div class="glass p-6 rounded-3xl border border-white/10">
      <div class="label-caps text-purple-400 mb-1">Platform OS</div>
      <h4 class="font-head text-base font-bold text-[#F2F5EC] mb-4">Operating Systems</h4>
      <div class="space-y-3">
        @forelse($operatingSystems as $os)
          @php
            $osShare = $totalPageviews > 0 ? round(($os->count / $totalPageviews) * 100, 1) : 0;
          @endphp
          <div>
            <div class="flex items-center justify-between text-xs font-mono mb-1">
              <span class="text-[#F2F5EC]">{{ $os->os ?? 'Unknown' }}</span>
              <span class="text-[#9AA391]">{{ number_format($os->count) }} ({{ $osShare }}%)</span>
            </div>
            <div class="w-full h-1.5 bg-white/[0.04] rounded-full overflow-hidden">
              <div class="h-full bg-purple-400 rounded-full" style="width: {{ $osShare }}%;"></div>
            </div>
          </div>
        @empty
          <div class="text-xs font-mono text-[#9AA391]">No OS data</div>
        @endforelse
      </div>
    </div>

  </div>

  <!-- Real-Time Recent Hits Preview -->
  <div class="glass p-6 sm:p-8 rounded-3xl border border-white/10">
    <div class="flex items-center justify-between mb-6 pb-4 border-b border-white/[0.08]">
      <div class="flex items-center gap-3">
        <span class="w-2.5 h-2.5 rounded-full bg-[#D4F54F] animate-ping"></span>
        <div>
          <div class="label-caps text-[#D4F54F] mb-0.5">Live Stream</div>
          <h3 class="font-head text-lg font-bold text-[#F2F5EC]">Recent Inbound Hits</h3>
        </div>
      </div>
      @if (\App\Support\PageAccess::visible('admin.traffic.visitors'))<a href="{{ route('admin.traffic.visitors') }}" class="text-xs font-mono text-[#D4F54F] hover:underline flex items-center gap-1">
        <span>View traffic records</span>
        <span>→</span>
      </a>@endif
    </div>

    <div class="overflow-x-auto" role="region" aria-label="Recent traffic records" tabindex="0">
      <table class="workspace-table w-full text-left text-xs font-mono">
        <thead class="text-[#9AA391] uppercase tracking-wider border-b border-white/[0.08]">
          <tr>
            <th class="py-3 px-3">Path</th>
            <th class="py-3 px-3">Visitor ID</th>
            <th class="py-3 px-3">Device category / browser</th>
            <th class="py-3 px-3">Referrer</th>
            <th class="py-3 px-3">Masked IP address</th>
            <th class="py-3 px-3 text-right">Time</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-white/[0.04] text-[#F2F5EC]">
          @forelse($recentHits as $hit)
            <tr class="hover:bg-white/[0.02] transition-colors">
              <td class="py-3 px-3 font-medium text-white max-w-[200px] truncate">
                <span class="px-1.5 py-0.5 rounded text-[10px] {{ $hit->status_code === 200 ? 'bg-emerald-500/10 text-emerald-400' : 'bg-amber-500/10 text-amber-400' }} mr-1">
                  {{ $hit->status_code }}
                </span>
                {{ $hit->path }}
              </td>
              <td class="py-3 px-3 text-[#9AA391]">
                <span class="px-2 py-0.5 rounded bg-white/[0.04] border border-white/10 text-[10px]">
                  {{ substr($hit->visitor_id, 0, 10) }}...
                </span>
              </td>
              <td class="py-3 px-3 text-[#9AA391]">
                {{ ucfirst($hit->device_type ?? 'unknown') }} · {{ $hit->browser ?? 'Unknown' }}
              </td>
              <td class="py-3 px-3 text-[#9AA391] max-w-[150px] truncate">
                {{ $hit->referer_domain }}
              </td>
              <td class="py-3 px-3 text-[#9AA391]">
                {{ $hit->ip_address ?? 'Unavailable' }}
              </td>
              <td class="py-3 px-3 text-right text-[#9AA391]">
                {{ $hit->created_at->diffForHumans() }}
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="6" class="py-8 text-center text-[#9AA391]">
                No live hits logged yet.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>

  <!-- Published Metric Definitions & Privacy Aggregation Notice (TRF06 / TRF10) -->
  <section class="glass p-6 rounded-3xl border border-white/10" aria-labelledby="metric-definitions-heading">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-4 pb-3 border-b border-white/[0.08]">
      <div>
        <div class="label-caps text-[#D4F54F] mb-0.5">Measurement Transparency</div>
        <h3 id="metric-definitions-heading" class="font-head text-base font-bold text-[#F2F5EC]">Published Metric Definitions</h3>
      </div>
      <span class="text-xs font-mono text-[#9AA391]">Small-group privacy threshold: cohorts &lt; {{ $cohortThreshold }} masked</span>
    </div>
    <dl class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 text-xs">
      <div class="p-3.5 rounded-2xl bg-white/[0.02] border border-white/[0.06]">
        <dt class="font-mono font-bold text-[#F2F5EC]">Page View</dt>
        <dd class="mt-1 text-[#9AA391]">Accepted <code>page_view</code> events after deduplication by event ID and transparent bot/uncertain/internal filtering.</dd>
      </div>
      <div class="p-3.5 rounded-2xl bg-white/[0.02] border border-white/[0.06]">
        <dt class="font-mono font-bold text-[#F2F5EC]">Session (30m Inactivity)</dt>
        <dd class="mt-1 text-[#9AA391]">Consecutive eligible events grouped per visitor token using a 30-minute inactivity window.</dd>
      </div>
      <div class="p-3.5 rounded-2xl bg-white/[0.02] border border-white/[0.06]">
        <dt class="font-mono font-bold text-[#F2F5EC]">Distinct Visitor Token</dt>
        <dd class="mt-1 text-[#9AA391]">Distinguishable consented identifier within the selected interval, not a verified person. Shown as Unavailable when absent.</dd>
      </div>
      <div class="p-3.5 rounded-2xl bg-white/[0.02] border border-white/[0.06]">
        <dt class="font-mono font-bold text-[#F2F5EC]">Recent Activity (5m)</dt>
        <dd class="mt-1 text-[#9AA391]">Eligible public traffic accepted within the trailing 5-minute window prior to refresh.</dd>
      </div>
    </dl>
  </section>

</div>
@endsection

@push('scripts')
  <script src="{{ asset('js/traffic-dashboard.js') }}" defer></script>
@endpush

