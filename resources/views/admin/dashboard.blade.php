@extends('admin.layouts.app')

@php
  $dashboardHeading = match ($dashboardMode) {
    'administrator' => 'Administrator dashboard',
    'editor' => 'Editor dashboard',
    'viewer' => 'Viewer dashboard',
  };

  $selectedDates = $dashboardDateRange?->selectionParameters() ?? [];
  $selectedPreset = old('dashboard_date_range', $selectedDates['dashboard_date_range'] ?? '');
  $selectedFrom = old('dashboard_from', $selectedDates['dashboard_from'] ?? '');
  $selectedTo = old('dashboard_to', $selectedDates['dashboard_to'] ?? '');
  $dashboardTimezone = $dashboardDateRange?->start->timezoneName ?? config('app.timezone');
  $lastDay = $dashboardDateRange?->lastDay();
  $pendingOnly = $dashboardMode === 'editor';
  $resolvedDates = $dashboardDateRange?->destinationParameters() ?? [];
  $listFilters = ($pendingOnly ? ['status' => 'pending'] : []) + $resolvedDates;
  $recordFilters = ($pendingOnly ? ['list_status' => 'pending'] : []) + $resolvedDates;
  $cardsByKey = collect($cards)->keyBy('key');
  $hasUnavailableCards = $cardsByKey->contains(fn ($card) => $card['value'] === null);
  $dashboardUnfiltered = $savedDashboardFilter === [] ? [] : ['dashboard_date_range' => ''];
  $dashboardReset = route('admin.dashboard', $dashboardUnfiltered);
  $dashboardReload = route('admin.dashboard', $resolvedDates ?: $dashboardUnfiltered);
  $trafficEmpty = $dashboardDateRange ? 'No traffic recorded in this period.' : 'No traffic recorded today.';
  $trafficTimePrefix = $dashboardDateRange ? 'Last recorded ' : 'Today · Last recorded ';

  $currentUser = auth()->user();
  $firstName = \Illuminate\Support\Str::before($currentUser?->name ?? 'Team', ' ');
  $nowLocal = now($dashboardTimezone);
  $greeting = match (true) {
    $nowLocal->hour < 12 => 'Good morning',
    $nowLocal->hour < 17 => 'Good afternoon',
    default => 'Good evening',
  };

  $monthStart = $nowLocal->copy()->startOfMonth();
  $daysInMonth = $monthStart->daysInMonth;
  $leadingEmptyDays = $monthStart->dayOfWeekIso - 1;
  $todayDay = $nowLocal->day;

  $sparklines = $sparklines ?? [];
  $activityChart = $activityChart ?? [
    'days' => 14,
    'labels' => [],
    'pipelineTotal' => 0,
    'trafficTotal' => 0,
    'yTicks' => [['y' => 18, 'label' => '1'], ['y' => 94.5, 'label' => '0'], ['y' => 171, 'label' => '0']],
    'pipelineLine' => '',
    'pipelineArea' => '',
    'trafficLine' => '',
    'trafficArea' => '',
    'pipelinePoints' => [],
    'trafficPoints' => [],
    'zeroY' => 171,
  ];

  $strategyListConfig = [
    'id' => 'dashboard-strategy-heading',
    'heading' => $pendingOnly ? 'Pending strategy inquiries' : 'Recent strategy inquiries',
    'indexRoute' => 'admin.strategy-calls.index',
    'indexLabel' => 'View all',
    'recordRoute' => 'admin.strategy-calls.show',
    'records' => $recentStrategyCalls,
    'cardKey' => $dashboardMode === 'viewer' ? 'strategy-total' : 'strategy-review',
    'unavailable' => 'Strategy inquiries are temporarily unavailable.',
    'noMatch' => $pendingOnly ? 'No pending strategy inquiries match these dates.' : 'No strategy inquiries match these dates.',
    'empty' => $pendingOnly ? 'No strategy inquiries are awaiting review.' : 'No strategy inquiries have been submitted yet.',
  ];

  $creatorListConfig = [
    'id' => 'dashboard-creators-heading',
    'heading' => $pendingOnly ? 'Pending creator applications' : 'Recent creator applications',
    'indexRoute' => 'admin.creators.index',
    'indexLabel' => 'View all',
    'recordRoute' => 'admin.creators.show',
    'records' => $recentCreators,
    'cardKey' => $dashboardMode === 'viewer' ? 'creator-total' : 'creator-review',
    'unavailable' => 'Creator applications are temporarily unavailable.',
    'noMatch' => $pendingOnly ? 'No pending creator applications match these dates.' : 'No creator applications match these dates.',
    'empty' => $pendingOnly ? 'No creator applications are awaiting review.' : 'No creator applications have been submitted yet.',
  ];
@endphp

@section('title', $dashboardHeading)
@section('header_title', $dashboardHeading)

@push('styles')
  <style>
    .dashboard-date-filter { display: grid; grid-template-columns: minmax(0, 1fr); gap: .75rem; padding-top: .75rem; border-top: 1px solid rgba(242, 245, 236, .06); }
    .dashboard-date-filter h2 { font-size: .875rem; font-weight: 600; font-family: 'Space Grotesk', sans-serif; margin: 0; }
    .dashboard-date-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr)); align-items: start; gap: .65rem; }
    .dashboard-date-fields > div { min-inline-size: 0; }
    .dashboard-date-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
    .dashboard-date-actions > *, .dashboard-date-actions .workspace-action { min-inline-size: 0; max-inline-size: 100%; }
    .dashboard-date-actions .workspace-action { overflow-wrap: anywhere; white-space: normal; }
    .dashboard-date-copy { color: var(--workspace-muted); font-size: .75rem; margin: 0; }
    .dashboard-date-error { margin-top: .25rem; color: var(--workspace-error); font-size: .75rem; }
    .dashboard-stale { color: var(--workspace-error); font-weight: 600; }
    :is([data-dashboard-refresh-metrics], [data-dashboard-refresh], [data-dashboard-sign-in])[hidden] { display: none; }
    .dashboard-preview-action { display: inline-block; margin-top: .4rem; color: var(--workspace-accent); text-decoration: underline; text-underline-offset: .2em; }
    .dashboard-read-only { color: var(--workspace-muted); font-size: .8rem; margin: 0; }
    :is(.dashboard-definitions, .dashboard-preferences) { padding-block: .5rem; }
    :is(.dashboard-definitions, .dashboard-preferences) summary { padding-block: .4rem; font-size: .8125rem; font-weight: 600; cursor: pointer; }
    .dashboard-preferences [autofocus]:focus { outline: 2px solid var(--workspace-accent); outline-offset: 3px; }
    .dashboard-definitions dl { margin: .25rem 0 0; }
    .dashboard-definitions dl > div { padding-block: .6rem; border-top: 1px solid var(--workspace-line); }
    .dashboard-definitions dt { font-weight: 600; font-size: .8125rem; }
    .dashboard-definitions dd { margin: .1rem 0 0; color: var(--workspace-muted); font-size: .78rem; }
    .dashboard-preference-body { display: grid; gap: 1.25rem; padding-block: .6rem; }
    .dashboard-preference-body h2 { margin-bottom: .4rem; font-weight: 700; font-size: .875rem; }
    .dashboard-widget-order { list-style: decimal; margin: 0; padding-inline-start: 1.4rem; }
    .dashboard-widget-order li { padding-block: .6rem; border-top: 1px solid var(--workspace-line); }
    .dashboard-widget-row { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: .5rem 1rem; }
    .dashboard-widget-row > span { overflow-wrap: anywhere; }
    .dashboard-filter-preferences { display: grid; gap: .45rem; }
  </style>
@endpush

@section('content')
  <div class="fw-dashboard-bento dashboard-overview" data-dashboard-mode="{{ $dashboardMode }}"
    data-dashboard-timezone="{{ $dashboardTimezone }}"
    data-dashboard-metrics-url="{{ request()->getBaseUrl().route('admin.dashboard.metrics', $resolvedDates, absolute: false) }}">

    {{-- Live polling controls kept accessible for JS/session recovery without visual noise --}}
    <div class="fw-live-controls {{ $hasUnavailableCards ? 'fw-live-controls--alert' : '' }}">
      <p class="portal-sr-only" data-dashboard-refresh-note>Metrics refresh automatically while visible.</p>
      <p class="dashboard-metrics-status" role="status" tabindex="-1" data-dashboard-metrics-status>{{ $hasUnavailableCards ? 'Some dashboard metrics are temporarily unavailable.' : '' }}</p>
      <ul class="fw-live-actions" role="list" aria-label="Dashboard refresh actions">
        <li><button class="workspace-action" type="button" data-dashboard-refresh-metrics hidden>Refresh metrics</button></li>
        <li><a class="workspace-action" href="{{ $dashboardReload }}" data-dashboard-refresh>Refresh dashboard</a></li>
        <li><a class="workspace-action" href="{{ route('admin.login') }}" data-dashboard-sign-in hidden>Sign in again</a></li>
      </ul>
    </div>

    {{-- Hero Welcome Banner --}}
    <section class="fw-hero-banner" aria-label="Workspace welcome">
      <div class="fw-hero-banner__copy">
        <p class="fw-hero-banner__greeting">{{ $greeting }}, {{ $firstName }}</p>
        <h2 class="fw-hero-banner__title">Let's scale {{ config('site.brand_name', 'Famewoven') }} today.</h2>
        <p class="fw-hero-banner__subtitle">Real-time view of inquiries, creator applications, and platform traffic.</p>
      </div>
      <div class="fw-hero-banner__aside">
        <div class="fw-hero-logo-wrap">
          <img src="{{ asset('images/logo.webp') }}" alt="{{ config('site.brand_name', 'Famewoven') }} logo" class="fw-hero-logo">
        </div>
        <blockquote class="fw-hero-quote">
          "Execution turns creator reach into measurable growth."
          <span>{{ config('site.brand_name', 'Famewoven') }} Command</span>
        </blockquote>
      </div>
    </section>

    @if ($dashboardMode === 'viewer')
      <p class="dashboard-read-only">Read-only workspace access.</p>
    @endif

    {{-- KPI Stat Cards Row (Real Values + Real 7-Day Sparklines) --}}
    <section class="fw-kpi-grid" aria-label="Workspace summaries" data-dashboard-protected>
      @foreach ($cards as $card)
        @php
          $checkedAt = $card['checkedAt']?->copy()->setTimezone($dashboardTimezone);
          $spark = $sparklines[$card['key']] ?? ['path' => 'M2 24 L70 24', 'total7d' => 0];
        @endphp
        <a class="fw-kpi-card" href="{{ route($card['route'], $card['parameters']) }}" data-dashboard-card="{{ $card['key'] }}">
          <div class="fw-kpi-card__top">
            <span class="fw-kpi-card__icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 17l5-5 4 4 7-8M16 8h4v4"/>
              </svg>
            </span>
            <span class="fw-kpi-card__label">{{ $card['label'] }}</span>
          </div>

          <div class="fw-kpi-card__body">
            <div>
              <strong class="fw-kpi-card__value" data-dashboard-value @if ($card['value'] === null) data-unavailable @endif>
                {{ $card['value'] === null ? 'Unavailable' : number_format($card['value']) }}
              </strong>
              <span class="fw-kpi-card__delta" data-dashboard-spark-7d>7d: {{ number_format($spark['total7d']) }}</span>
            </div>
            <svg class="fw-kpi-spark" viewBox="0 0 72 28" fill="none" aria-hidden="true">
              <path data-dashboard-spark-path d="{{ $spark['path'] }}" stroke="#D4F54F" stroke-width="2" stroke-linecap="round"/>
            </svg>
          </div>

          <div class="fw-kpi-card__foot">
            <span class="dashboard-stale" data-dashboard-stale hidden>Out of date</span>
            <span data-dashboard-last-check @if (! $checkedAt) hidden @endif>
              <time data-dashboard-checked-at @if ($checkedAt) datetime="{{ $checkedAt->toIso8601String() }}" @endif>{{ $checkedAt?->format('M j, H:i T') }}</time>
            </span>
            @if ($card['key'] === 'traffic-today')
              <span data-dashboard-traffic-recorded data-empty-copy="{{ $trafficEmpty }}"
                data-time-prefix="{{ $trafficTimePrefix }}" @if ($card['value'] === null) hidden @endif>
                <span data-dashboard-traffic-label>{{ $trafficRecordedAt ? $trafficTimePrefix : ($card['value'] > 0 ? 'Recorded today' : $trafficEmpty) }}</span>
                <time data-dashboard-traffic-time @if ($trafficRecordedAt) datetime="{{ $trafficRecordedAt->toIso8601String() }}" @else hidden @endif>{{ $trafficRecordedAt?->format('H:i T') }}</time>
              </span>
            @endif
          </div>
        </a>
      @endforeach
    </section>

    @if (! empty($moduleCards))
      <section class="fw-kpi-grid" aria-label="Operations and finance summaries" data-dashboard-module-cards data-dashboard-protected>
        @foreach ($moduleCards as $card)
          @php
            $checkedAt = $card['checkedAt']?->copy()->setTimezone($dashboardTimezone);
            $spark = $sparklines[$card['key']] ?? ['path' => 'M2 24 L70 24', 'total7d' => 0];
          @endphp
          <a class="fw-kpi-card" href="{{ route($card['route'], $card['parameters']) }}" data-dashboard-module-card="{{ $card['key'] }}">
            <div class="fw-kpi-card__top">
              <span class="fw-kpi-card__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                  <rect x="4" y="5" width="16" height="14" rx="2"/>
                  <path stroke-linecap="round" d="M8 10h8M8 14h5"/>
                </svg>
              </span>
              <span class="fw-kpi-card__label">{{ $card['label'] }}</span>
            </div>

            <div class="fw-kpi-card__body">
              <div>
                <strong class="fw-kpi-card__value" data-dashboard-module-value @if ($card['value'] === null) data-unavailable @endif>
                  {{ $card['value'] === null ? 'Unavailable' : number_format($card['value']) }}
                </strong>
                <span class="fw-kpi-card__delta">7d: {{ number_format($spark['total7d']) }}</span>
              </div>
              <svg class="fw-kpi-spark" viewBox="0 0 72 28" fill="none" aria-hidden="true">
                <path d="{{ $spark['path'] }}" stroke="#7CB83A" stroke-width="2" stroke-linecap="round"/>
              </svg>
            </div>

            <div class="fw-kpi-card__foot">
              @if ($card['key'] === 'outstanding-invoices' && ! empty($card['currencyTotals']))
                <span data-dashboard-finance-totals>
                  @foreach ($card['currencyTotals'] as $curr => $totals)
                    <span>{{ $curr }} {{ $totals['outstanding'] ?? 'Verification required' }} outstanding</span>@if (! $loop->last) · @endif
                  @endforeach
                </span>
              @else
                <span>
                  <time @if ($checkedAt) datetime="{{ $checkedAt->toIso8601String() }}" @endif>{{ $checkedAt?->format('M j, H:i T') ?? 'Unavailable' }}</time>
                </span>
              @endif
            </div>
          </a>
        @endforeach
      </section>
    @endif

    {{-- Middle Bento Row: Real Activity Chart + Recent Strategy Inquiries --}}
    <div class="fw-bento-row">
      <section class="fw-bento-panel" aria-labelledby="fw-activity-heading">
        <div class="fw-panel-header">
          <div>
            <h2 class="fw-panel-title" id="fw-activity-heading">Activity Overview ({{ $activityChart['days'] }}d)</h2>
            <p class="fw-panel-subtitle">
              {{ number_format($activityChart['pipelineTotal']) }} inquiries/creators &middot; {{ number_format($activityChart['trafficTotal']) }} verified visits
            </p>
          </div>
          <div class="flex flex-col items-end gap-1">
            <div class="fw-chart-legend" aria-hidden="true">
              <span class="fw-legend-item"><span class="fw-legend-dot fw-legend-dot--lime"></span>Pipeline</span>
              <span class="fw-legend-item"><span class="fw-legend-dot fw-legend-dot--green"></span>Traffic</span>
            </div>
            <span class="fw-chart-tooltip" data-activity-tooltip hidden></span>
          </div>
        </div>

        <div class="fw-chart-wrap">
          <svg class="fw-activity-svg" viewBox="0 0 640 205" fill="none" role="img" aria-label="Real-time 14-day activity chart">
            <defs>
              <linearGradient id="fwAreaLime" x1="0" y1="18" x2="0" y2="175" gradientUnits="userSpaceOnUse">
                <stop stop-color="#D4F54F" stop-opacity="0.28"/>
                <stop offset="1" stop-color="#D4F54F" stop-opacity="0"/>
              </linearGradient>
              <linearGradient id="fwAreaGreen" x1="0" y1="18" x2="0" y2="175" gradientUnits="userSpaceOnUse">
                <stop stop-color="#7CB83A" stop-opacity="0.18"/>
                <stop offset="1" stop-color="#7CB83A" stop-opacity="0"/>
              </linearGradient>
            </defs>

            @foreach ($activityChart['yTicks'] as $tick)
              <line x1="36" y1="{{ $tick['y'] }}" x2="622" y2="{{ $tick['y'] }}" stroke="rgba(242,245,236,0.07)" stroke-dasharray="3 4"/>
              <text x="28" y="{{ $tick['y'] + 3 }}" text-anchor="end" fill="#6D7865" font-family="JetBrains Mono, monospace" font-size="9">{{ $tick['label'] }}</text>
            @endforeach

            @if ($activityChart['pipelineArea'])
              <path data-activity-pipeline-area d="{{ $activityChart['pipelineArea'] }}" fill="url(#fwAreaLime)"/>
            @endif
            @if ($activityChart['trafficArea'])
              <path data-activity-traffic-area d="{{ $activityChart['trafficArea'] }}" fill="url(#fwAreaGreen)"/>
            @endif
            @if ($activityChart['pipelineLine'])
              <path data-activity-pipeline-line d="{{ $activityChart['pipelineLine'] }}" stroke="#D4F54F" stroke-width="2.2" stroke-linecap="round"/>
            @endif
            @if ($activityChart['trafficLine'])
              <path data-activity-traffic-line d="{{ $activityChart['trafficLine'] }}" stroke="#7CB83A" stroke-width="1.8" stroke-linecap="round"/>
            @endif

            @foreach ($activityChart['pipelinePoints'] as $idx => $pt)
              @php($tPt = $activityChart['trafficPoints'][$idx] ?? ['val' => 0, 'y' => $activityChart['zeroY']])
              <g data-activity-point tabindex="0"
                 data-label="{{ $pt['label'] }}"
                 data-pipeline="{{ $pt['val'] }}"
                 data-traffic="{{ $tPt['val'] }}">
                <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="3.5" fill="#D4F54F" stroke="#080A07" stroke-width="1.5"/>
                <circle cx="{{ $pt['x'] }}" cy="{{ $tPt['y'] }}" r="2.8" fill="#7CB83A" stroke="#080A07" stroke-width="1.2"/>
              </g>
              @if ($idx % 2 === 0 || $idx === count($activityChart['pipelinePoints']) - 1)
                <text x="{{ $pt['x'] }}" y="192" text-anchor="middle" fill="#6D7865" font-family="Inter, sans-serif" font-size="9">{{ $pt['label'] }}</text>
              @endif
            @endforeach
          </svg>
        </div>

        <form class="dashboard-date-filter" method="GET" action="{{ route('admin.dashboard') }}"
          aria-labelledby="dashboard-date-heading" data-dashboard-date-filter>
          <div>
            <h2 id="dashboard-date-heading">Report dates</h2>
            <p class="dashboard-date-copy" id="dashboard-date-help">
              Timezone: {{ $dashboardTimezone }} (end date inclusive).
            </p>
          </div>

          <div class="dashboard-date-fields">
            <div>
              <label class="workspace-label" for="dashboard-date-preset">Date range</label>
              <select class="workspace-field" id="dashboard-date-preset" name="dashboard_date_range"
                aria-describedby="dashboard-date-help{{ $errors->has('dashboard_date_range') ? ' dashboard-date-preset-error' : '' }}"
                @error('dashboard_date_range') aria-invalid="true" @enderror>
                <option value="" @selected($selectedPreset === '')>Overview</option>
                <optgroup label="Calendar presets">
                  @foreach (\Illuminate\Support\Arr::except(\App\Support\DashboardDateRange::PRESETS, 'custom') as $preset => $label)
                    <option value="{{ $preset }}" @selected($selectedPreset === $preset)>{{ $label }}</option>
                  @endforeach
                </optgroup>
                <option value="custom" @selected($selectedPreset === 'custom')>{{ \App\Support\DashboardDateRange::PRESETS['custom'] }}</option>
              </select>
              @error('dashboard_date_range')
                <p class="dashboard-date-error" id="dashboard-date-preset-error">{{ $message }}</p>
              @enderror
            </div>
            <div>
              <label class="workspace-label" for="dashboard-date-from">Start date</label>
              <input class="workspace-field" id="dashboard-date-from" name="dashboard_from" type="date"
                value="{{ is_string($selectedFrom) ? $selectedFrom : '' }}"
                aria-describedby="dashboard-date-help{{ $errors->has('dashboard_from') ? ' dashboard-date-from-error' : '' }}"
                @error('dashboard_from') aria-invalid="true" @enderror>
              @error('dashboard_from')
                <p class="dashboard-date-error" id="dashboard-date-from-error">{{ $message }}</p>
              @enderror
            </div>
            <div>
              <label class="workspace-label" for="dashboard-date-to">End date</label>
              <input class="workspace-field" id="dashboard-date-to" name="dashboard_to" type="date"
                value="{{ is_string($selectedTo) ? $selectedTo : '' }}"
                aria-describedby="dashboard-date-help{{ $errors->has('dashboard_to') ? ' dashboard-date-to-error' : '' }}"
                @error('dashboard_to') aria-invalid="true" @enderror>
              @error('dashboard_to')
                <p class="dashboard-date-error" id="dashboard-date-to-error">{{ $message }}</p>
              @enderror
            </div>
          </div>

          <div class="dashboard-date-actions">
            <button class="workspace-action workspace-action--primary" type="submit">Apply date range</button>
            <a class="workspace-action" href="{{ $dashboardReset }}" data-dashboard-date-reset>Reset to default</a>
          </div>

          @if ($dashboardDateRange)
            <p class="dashboard-date-copy" data-dashboard-date-range="{{ $dashboardDateRange->preset }}">
              <time datetime="{{ $dashboardDateRange->start->toDateString() }}">{{ $dashboardDateRange->start->format('M j, Y') }}</time>
              @unless ($dashboardDateRange->start->isSameDay($lastDay))
                through <time datetime="{{ $lastDay->toDateString() }}">{{ $lastDay->format('M j, Y') }}</time>
              @endunless
            </p>
            <p class="dashboard-date-copy" data-dashboard-comparison>No comparable period</p>
          @endif
        </form>
      </section>

      <section class="fw-bento-panel" aria-labelledby="{{ $strategyListConfig['id'] }}" data-dashboard-protected>
        <div class="fw-panel-header">
          <h2 class="fw-panel-title" id="{{ $strategyListConfig['id'] }}">{{ $strategyListConfig['heading'] }}</h2>
          <a class="fw-view-all" href="{{ route($strategyListConfig['indexRoute'], $listFilters) }}">{{ $strategyListConfig['indexLabel'] }} &rarr;</a>
        </div>

        @if ($cardsByKey[$strategyListConfig['cardKey']]['value'] === null)
          <p class="workspace-empty" data-dashboard-preview-state="unavailable">
            {{ $strategyListConfig['unavailable'] }}<br>
            <a class="dashboard-preview-action" href="{{ $dashboardReload }}">Reload preview</a>
          </p>
        @elseif ($strategyListConfig['records']->isEmpty())
          @if ($dashboardDateRange)
            <p class="workspace-empty" data-dashboard-preview-state="no-match">
              {{ $strategyListConfig['noMatch'] }}<br>
              <a class="dashboard-preview-action" href="{{ $dashboardReset }}">Clear date filter</a>
            </p>
          @else
            <p class="workspace-empty" data-dashboard-preview-state="empty">{{ $strategyListConfig['empty'] }}</p>
          @endif
        @else
          <ul class="fw-task-list" role="list">
            @foreach ($strategyListConfig['records'] as $record)
              <li class="fw-task-item">
                <a class="fw-task-link" href="{{ route($strategyListConfig['recordRoute'], [$record] + $recordFilters) }}">
                  <span class="fw-task-main">
                    <span class="fw-task-bullet" aria-hidden="true"></span>
                    <span class="min-w-0">
                      <span class="fw-task-title">{{ $record->company_name }}</span>
                      <span class="fw-task-meta">{{ $record->name }} &middot; {{ $record->created_at->format('M j') }}</span>
                    </span>
                  </span>
                  <span class="fw-status-pill {{ $record->status === 'pending' ? 'fw-status-pill--pending' : 'fw-status-pill--approved' }}">
                    {{ ucfirst(str_replace('_', ' ', $record->status)) }}
                  </span>
                </a>
              </li>
            @endforeach
          </ul>
        @endif
      </section>
    </div>

    {{-- Bottom Bento Row: Recent Creator Applications + Calendar --}}
    <div class="fw-bento-row">
      <section class="fw-bento-panel" aria-labelledby="{{ $creatorListConfig['id'] }}" data-dashboard-protected>
        <div class="fw-panel-header">
          <h2 class="fw-panel-title" id="{{ $creatorListConfig['id'] }}">{{ $creatorListConfig['heading'] }}</h2>
          <a class="fw-view-all" href="{{ route($creatorListConfig['indexRoute'], $listFilters) }}">{{ $creatorListConfig['indexLabel'] }} &rarr;</a>
        </div>

        @if ($cardsByKey[$creatorListConfig['cardKey']]['value'] === null)
          <p class="workspace-empty" data-dashboard-preview-state="unavailable">
            {{ $creatorListConfig['unavailable'] }}<br>
            <a class="dashboard-preview-action" href="{{ $dashboardReload }}">Reload preview</a>
          </p>
        @elseif ($creatorListConfig['records']->isEmpty())
          @if ($dashboardDateRange)
            <p class="workspace-empty" data-dashboard-preview-state="no-match">
              {{ $creatorListConfig['noMatch'] }}<br>
              <a class="dashboard-preview-action" href="{{ $dashboardReset }}">Clear date filter</a>
            </p>
          @else
            <p class="workspace-empty" data-dashboard-preview-state="empty">{{ $creatorListConfig['empty'] }}</p>
          @endif
        @else
          <div class="fw-table-wrap">
            <table class="fw-bento-table">
              <thead>
                <tr>
                  <th scope="col">Creator</th>
                  <th scope="col">Handle</th>
                  <th scope="col">Status</th>
                  <th scope="col">Submitted</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($creatorListConfig['records'] as $record)
                  <tr>
                    <td>
                      <a href="{{ route($creatorListConfig['recordRoute'], [$record] + $recordFilters) }}">{{ $record->name }}</a>
                    </td>
                    <td class="text-[#9aa391]">{{ $record->handle }}</td>
                    <td>
                      <span class="fw-status-pill {{ $record->status === 'pending' ? 'fw-status-pill--pending' : 'fw-status-pill--approved' }}">
                        {{ ucfirst(str_replace('_', ' ', $record->status)) }}
                      </span>
                    </td>
                    <td class="text-[#9aa391]">
                      <time datetime="{{ $record->created_at->toIso8601String() }}">{{ $record->created_at->format('M j, Y') }}</time>
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      </section>

      <section class="fw-bento-panel" aria-labelledby="fw-calendar-heading">
        <div class="fw-panel-header">
          <div>
            <h2 class="fw-panel-title" id="fw-calendar-heading">Calendar</h2>
            <p class="fw-calendar-month">{{ $nowLocal->format('F Y') }}</p>
          </div>
          @if ($currentUser?->can('view-work'))
            <a class="fw-view-all" href="{{ route('admin.work.index') }}">Tasks &rarr;</a>
          @endif
        </div>

        <div class="fw-calendar-grid" aria-label="{{ $nowLocal->format('F Y') }} calendar">
          @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dow)
            <span class="fw-calendar-dow">{{ $dow }}</span>
          @endforeach
          @for ($empty = 0; $empty < $leadingEmptyDays; $empty++)
            <span class="fw-calendar-day fw-calendar-day--empty" aria-hidden="true"></span>
          @endfor
          @for ($day = 1; $day <= $daysInMonth; $day++)
            <span class="fw-calendar-day {{ $day === $todayDay ? 'fw-calendar-day--today' : '' }}" @if ($day === $todayDay) aria-current="date" @endif>{{ $day }}</span>
          @endfor
        </div>
      </section>
    </div>

    {{-- Search, Preferences & Definitions --}}
    @include('admin.partials.dashboard-search-form', [
      'heading' => 'Search workspace records',
      'inviteStaff' => $dashboardMode === 'administrator',
      'protectedOnDashboard' => true,
    ])

    @include('admin.partials.dashboard-preferences')

    <details class="workspace-panel dashboard-definitions" data-dashboard-definitions data-dashboard-protected>
      <summary>How these metrics are counted</summary>
      <dl>
        @foreach ($cards as $card)
          <div>
            <dt>{{ $card['label'] }}</dt>
            <dd data-dashboard-definition="{{ $card['key'] }}">{{ $card['definition'] }}</dd>
          </div>
        @endforeach
        @foreach ($moduleCards ?? [] as $mCard)
          <div>
            <dt>{{ $mCard['label'] }}</dt>
            <dd data-dashboard-module-definition="{{ $mCard['key'] }}">{{ $mCard['definition'] }}</dd>
          </div>
        @endforeach
      </dl>
    </details>
  </div>
@endsection

@push('scripts')
  <script src="{{ asset('js/dashboard-metrics.js') }}" defer></script>
@endpush
