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
  $recordLists = [
    [
      'id' => 'dashboard-strategy-heading',
      'heading' => $pendingOnly ? 'Recent pending strategy inquiries' : 'Recent strategy inquiries',
      'indexRoute' => 'admin.strategy-calls.index',
      'indexLabel' => 'View strategy inquiries',
      'recordRoute' => 'admin.strategy-calls.show',
      'records' => $recentStrategyCalls,
      'cardKey' => $dashboardMode === 'viewer' ? 'strategy-total' : 'strategy-review',
      'titleField' => 'company_name',
      'detailField' => 'name',
      'unavailable' => 'Strategy inquiries are temporarily unavailable.',
      'noMatch' => $pendingOnly ? 'No pending strategy inquiries match these dates.' : 'No strategy inquiries match these dates.',
      'empty' => $pendingOnly ? 'No strategy inquiries are awaiting review.' : 'No strategy inquiries have been submitted yet.',
    ],
    [
      'id' => 'dashboard-creators-heading',
      'heading' => $pendingOnly ? 'Recent pending creator applications' : 'Recent creator applications',
      'indexRoute' => 'admin.creators.index',
      'indexLabel' => 'View creator applications',
      'recordRoute' => 'admin.creators.show',
      'records' => $recentCreators,
      'cardKey' => $dashboardMode === 'viewer' ? 'creator-total' : 'creator-review',
      'titleField' => 'name',
      'detailField' => 'handle',
      'unavailable' => 'Creator applications are temporarily unavailable.',
      'noMatch' => $pendingOnly ? 'No pending creator applications match these dates.' : 'No creator applications match these dates.',
      'empty' => $pendingOnly ? 'No creator applications are awaiting review.' : 'No creator applications have been submitted yet.',
    ],
  ];
@endphp

@section('title', $dashboardHeading)
@section('header_title', $dashboardHeading)

@push('styles')
  <style>
    .dashboard-overview { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.5rem; }
    .dashboard-date-filter { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1rem; }
    .dashboard-date-filter h2 { font-size: 1.125rem; font-weight: 700; }
    .dashboard-date-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 10rem), 1fr)); align-items: start; gap: .75rem; }
    .dashboard-date-fields > div { min-inline-size: 0; }
    .dashboard-date-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
    .dashboard-date-actions > *, .dashboard-date-actions .workspace-action { min-inline-size: 0; max-inline-size: 100%; }
    .dashboard-date-actions .workspace-action { overflow-wrap: anywhere; white-space: normal; }
    .dashboard-refresh-actions { margin: 0; padding: 0; list-style: none; }
    .dashboard-refresh-actions > li:has(> [hidden]) { display: none; }
    .dashboard-date-copy { color: var(--workspace-muted); font-size: .875rem; }
    .dashboard-date-error { margin-top: .375rem; color: var(--workspace-error); font-size: .875rem; }
    .dashboard-cards, .dashboard-records { display: grid; gap: 1rem; }
    .dashboard-cards { grid-template-columns: repeat(auto-fit, minmax(min(100%, 12.25rem), 1fr)); }
    .dashboard-records { grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); }
    .dashboard-card { display: grid; align-content: start; gap: .5rem; color: var(--workspace-text); }
    .dashboard-card:hover { border-color: var(--workspace-accent); }
    .dashboard-card-label { display: flex; justify-content: space-between; gap: .75rem; font-weight: 600; }
    .dashboard-card-label [aria-hidden] { color: var(--workspace-accent); }
    .dashboard-card-value { font-size: clamp(1.75rem, 5vw, 2.5rem); line-height: 1.15; font-variant-numeric: tabular-nums; }
    .dashboard-card-value[data-unavailable] { font-size: 1.25rem; }
    .dashboard-card-note, .dashboard-record-note, .dashboard-read-only { color: var(--workspace-muted); font-size: .875rem; }
    .dashboard-stale { color: var(--workspace-error); font-weight: 600; }
    .dashboard-metrics-status:not(:empty) { margin-top: .5rem; }
    :is([data-dashboard-refresh-metrics], [data-dashboard-refresh], [data-dashboard-sign-in])[hidden] { display: none; }
    [data-dashboard-refresh-metrics][aria-busy="true"] { cursor: progress; }
    .dashboard-preview-action { display: inline-block; margin-top: .5rem; color: var(--workspace-accent); text-decoration: underline; text-underline-offset: .2em; }
    :is(.dashboard-definitions, .dashboard-preferences) { padding-block: .625rem; }
    :is(.dashboard-definitions, .dashboard-preferences) summary { padding-block: .5rem; font-weight: 600; cursor: pointer; }
    .dashboard-preferences [autofocus]:focus { outline: 2px solid var(--workspace-accent); outline-offset: 3px; }
    .dashboard-definitions dl { margin: .25rem 0 0; }
    .dashboard-definitions dl > div { padding-block: .75rem; border-top: 1px solid var(--workspace-line); }
    .dashboard-definitions dt { font-weight: 600; }
    .dashboard-definitions dd { margin: .125rem 0 0; color: var(--workspace-muted); font-size: .875rem; }
    .dashboard-preference-body { display: grid; gap: 1.5rem; padding-block: .75rem; }
    .dashboard-preference-body h2 { margin-bottom: .5rem; font-weight: 700; }
    .dashboard-widget-order { list-style: decimal; margin: 0; padding-inline-start: 1.5rem; }
    .dashboard-widget-order li { padding-block: .75rem; border-top: 1px solid var(--workspace-line); }
    .dashboard-widget-row { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: .5rem 1rem; }
    .dashboard-widget-row > span { overflow-wrap: anywhere; }
    .dashboard-filter-preferences { display: grid; gap: .5rem; }
    .dashboard-records h2 { color: var(--workspace-text); font-size: 1.125rem; font-weight: 700; }
    .dashboard-record-header { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: .5rem 1rem; }
    .dashboard-record-list, .dashboard-records .workspace-empty { margin-top: .875rem; }
    .dashboard-record-list { padding: 0; list-style: none; }
    .dashboard-record { border-top: 1px solid var(--workspace-line); }
    .dashboard-record-link { display: flex; justify-content: space-between; flex-wrap: wrap; align-items: baseline; gap: .25rem 1rem; padding-block: .75rem; color: var(--workspace-text); overflow-wrap: anywhere; }
    .dashboard-record-link:hover .dashboard-record-name { text-decoration: underline; text-underline-offset: .2em; }
    .dashboard-record-name { font-weight: 600; }
    .dashboard-record-note { display: block; }
    @media (max-width: 30rem) {
      .dashboard-overview .workspace-panel, .dashboard-overview .workspace-field { padding-inline: clamp(.375rem, 3vw, 1rem); }
    }
  </style>
@endpush

@section('content')
  <div class="dashboard-overview" data-dashboard-mode="{{ $dashboardMode }}"
    data-dashboard-timezone="{{ $dashboardTimezone }}"
    data-dashboard-metrics-url="{{ request()->getBaseUrl().route('admin.dashboard.metrics', $resolvedDates, absolute: false) }}">
    <div>
      <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="dashboard-date-copy" data-dashboard-refresh-note>Cards update when this page loads. Refresh after changing a record.</p>
        <ul class="dashboard-date-actions dashboard-refresh-actions" role="list" aria-label="Dashboard refresh actions">
          <li><button class="workspace-action" type="button" data-dashboard-refresh-metrics hidden>Refresh metrics</button></li>
          <li><a class="workspace-action" href="{{ $dashboardReload }}" data-dashboard-refresh>Refresh dashboard</a></li>
          <li><a class="workspace-action" href="{{ route('admin.login') }}" data-dashboard-sign-in hidden>Sign in again</a></li>
        </ul>
      </div>
      <p class="dashboard-date-copy dashboard-metrics-status" role="status" tabindex="-1" data-dashboard-metrics-status>{{ $hasUnavailableCards ? 'Some dashboard metrics are temporarily unavailable. Try refreshing the dashboard.' : '' }}</p>
    </div>

    <form class="workspace-panel dashboard-date-filter" method="GET" action="{{ route('admin.dashboard') }}"
      aria-labelledby="dashboard-date-heading" data-dashboard-date-filter>
      <div>
        <h2 id="dashboard-date-heading">Report dates</h2>
        <p class="dashboard-date-copy" id="dashboard-date-help">
          Dates use {{ $dashboardTimezone }}. The end date is inclusive. For a custom range, enter both dates.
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

    @if ($dashboardMode === 'viewer')
      <p class="dashboard-read-only">You have read-only access to these workspace records.</p>
    @endif

    @include('admin.partials.dashboard-search-form', [
      'heading' => 'Search workspace records',
      'inviteStaff' => $dashboardMode === 'administrator',
      'protectedOnDashboard' => true,
    ])

    <section class="dashboard-cards" aria-label="Workspace summaries" data-dashboard-protected>
      @foreach ($cards as $card)
        @php($checkedAt = $card['checkedAt']?->copy()->setTimezone($dashboardTimezone))
        <a class="workspace-panel dashboard-card" href="{{ route($card['route'], $card['parameters']) }}" data-dashboard-card="{{ $card['key'] }}">
          <span class="dashboard-card-label">
            {{ $card['label'] }}
            <span aria-hidden="true">↗</span>
          </span>
          <strong class="dashboard-card-value" data-dashboard-value @if ($card['value'] === null) data-unavailable @endif>{{ $card['value'] === null ? 'Unavailable' : number_format($card['value']) }}</strong>
          <span class="dashboard-card-note">
            <span class="dashboard-stale" data-dashboard-stale hidden>Out of date</span>
            <span data-dashboard-last-check @if (! $checkedAt) hidden @endif>
              Last checked
              <time data-dashboard-checked-at @if ($checkedAt) datetime="{{ $checkedAt->toIso8601String() }}" @endif>{{ $checkedAt?->format('M j, Y \a\t H:i T') }}</time>
            </span>
          </span>
          @if ($card['key'] === 'traffic-today')
            <span class="dashboard-card-note" data-dashboard-traffic-recorded data-empty-copy="{{ $trafficEmpty }}"
              data-time-prefix="{{ $trafficTimePrefix }}" @if ($card['value'] === null) hidden @endif>
              <span data-dashboard-traffic-label>{{ $trafficRecordedAt ? $trafficTimePrefix : ($card['value'] > 0 ? 'Last recorded time unavailable.' : $trafficEmpty) }}</span>
              <time data-dashboard-traffic-time @if ($trafficRecordedAt) datetime="{{ $trafficRecordedAt->toIso8601String() }}" @else hidden @endif>{{ $trafficRecordedAt?->format('M j, Y \a\t H:i T') }}</time>
            </span>
          @endif
        </a>
      @endforeach
    </section>

    @if (! empty($moduleCards))
      <section class="dashboard-cards" aria-label="Operations and finance summaries" data-dashboard-module-cards data-dashboard-protected>
        @foreach ($moduleCards as $card)
          @php($checkedAt = $card['checkedAt']?->copy()->setTimezone($dashboardTimezone))
          <a class="workspace-panel dashboard-card" href="{{ route($card['route'], $card['parameters']) }}" data-dashboard-module-card="{{ $card['key'] }}">
            <span class="dashboard-card-label">
              {{ $card['label'] }}
              <span aria-hidden="true">↗</span>
            </span>
            <strong class="dashboard-card-value" data-dashboard-module-value @if ($card['value'] === null) data-unavailable @endif>{{ $card['value'] === null ? 'Unavailable' : number_format($card['value']) }}</strong>
            @if ($card['key'] === 'outstanding-invoices' && ! empty($card['currencyTotals']))
              <span class="dashboard-card-note" data-dashboard-finance-totals>
                @foreach ($card['currencyTotals'] as $curr => $totals)
                  <span>{{ $curr }} {{ $totals['outstanding'] ?? 'Verification required' }} outstanding</span>@if (! $loop->last) · @endif
                @endforeach
              </span>
            @endif
            <span class="dashboard-card-note">
              Last checked
              <time @if ($checkedAt) datetime="{{ $checkedAt->toIso8601String() }}" @endif>{{ $checkedAt?->format('M j, Y \a\t H:i T') ?? 'Unavailable' }}</time>
            </span>
          </a>
        @endforeach
      </section>
    @endif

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

    <div class="dashboard-records" data-dashboard-protected>
      @foreach ($recordLists as $list)
        <section class="workspace-panel" aria-labelledby="{{ $list['id'] }}">
          <div class="dashboard-record-header">
            <h2 id="{{ $list['id'] }}">{{ $list['heading'] }}</h2>
            <a class="workspace-action" href="{{ route($list['indexRoute'], $listFilters) }}">{{ $list['indexLabel'] }}</a>
          </div>

          @if ($cardsByKey[$list['cardKey']]['value'] === null)
            <p class="workspace-empty" data-dashboard-preview-state="unavailable">
              {{ $list['unavailable'] }}<br>
              <a class="dashboard-preview-action" href="{{ $dashboardReload }}">Reload preview</a>
            </p>
          @elseif ($list['records']->isEmpty())
            @if ($dashboardDateRange)
              <p class="workspace-empty" data-dashboard-preview-state="no-match">
                {{ $list['noMatch'] }}<br>
                <a class="dashboard-preview-action" href="{{ $dashboardReset }}">Clear date filter</a>
              </p>
            @else
              <p class="workspace-empty" data-dashboard-preview-state="empty">{{ $list['empty'] }}</p>
            @endif
          @else
            <ul class="dashboard-record-list" role="list">
              @foreach ($list['records'] as $record)
                <li class="dashboard-record">
                  <a class="dashboard-record-link" href="{{ route($list['recordRoute'], [$record] + $recordFilters) }}">
                    <span>
                      <span class="dashboard-record-name">{{ $record->getAttribute($list['titleField']) }}</span>
                      <span class="dashboard-record-note">{{ $record->getAttribute($list['detailField']) }}</span>
                    </span>
                    <span>
                      {{ ucfirst(str_replace('_', ' ', $record->status)) }}
                      <time class="dashboard-record-note" datetime="{{ $record->created_at->toIso8601String() }}">{{ $record->created_at->format('M j, Y') }}</time>
                    </span>
                  </a>
                </li>
              @endforeach
            </ul>
          @endif
        </section>
      @endforeach
    </div>
  </div>
@endsection

@push('scripts')
  <script src="{{ asset('js/dashboard-metrics.js') }}" defer></script>
@endpush
