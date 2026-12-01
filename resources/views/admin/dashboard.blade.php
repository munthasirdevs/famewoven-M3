@extends('admin.layouts.app')

@php
  $dashboardHeading = match ($dashboardMode) {
    'administrator' => 'Administrator dashboard',
    'editor' => 'Editor dashboard',
    'viewer' => 'Viewer dashboard',
  };

  $pendingOnly = $dashboardMode === 'editor';
  $listFilters = $pendingOnly ? ['status' => 'pending'] : [];
  $recordLists = [
    [
      'id' => 'dashboard-strategy-heading',
      'heading' => $pendingOnly ? 'Recent pending strategy inquiries' : 'Recent strategy inquiries',
      'indexRoute' => 'admin.strategy-calls.index',
      'indexLabel' => 'View strategy inquiries',
      'recordRoute' => 'admin.strategy-calls.show',
      'records' => $recentStrategyCalls,
      'titleField' => 'company_name',
      'detailField' => 'name',
      'empty' => $pendingOnly ? 'No strategy inquiries are awaiting review.' : 'No strategy inquiries have been submitted yet.',
    ],
    [
      'id' => 'dashboard-creators-heading',
      'heading' => $pendingOnly ? 'Recent pending creator applications' : 'Recent creator applications',
      'indexRoute' => 'admin.creators.index',
      'indexLabel' => 'View creator applications',
      'recordRoute' => 'admin.creators.show',
      'records' => $recentCreators,
      'titleField' => 'name',
      'detailField' => 'handle',
      'empty' => $pendingOnly ? 'No creator applications are awaiting review.' : 'No creator applications have been submitted yet.',
    ],
  ];
@endphp

@section('title', $dashboardHeading)
@section('header_title', $dashboardHeading)

@push('styles')
  <style>
    .dashboard-overview { display: grid; gap: 1.5rem; }
    .dashboard-cards, .dashboard-records { display: grid; gap: 1rem; }
    .dashboard-cards { grid-template-columns: repeat(auto-fit, minmax(min(100%, 12.25rem), 1fr)); }
    .dashboard-records { grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); }
    .dashboard-card { display: grid; align-content: start; gap: .5rem; color: var(--workspace-text); }
    .dashboard-card:hover { border-color: var(--workspace-accent); }
    .dashboard-card-label { display: flex; justify-content: space-between; gap: .75rem; font-weight: 600; }
    .dashboard-card-label [aria-hidden] { color: var(--workspace-accent); }
    .dashboard-card-value { font-size: clamp(1.75rem, 5vw, 2.5rem); line-height: 1.15; font-variant-numeric: tabular-nums; }
    .dashboard-card-note, .dashboard-record-note, .dashboard-read-only { color: var(--workspace-muted); font-size: .875rem; }
    .dashboard-definitions { padding-block: .625rem; }
    .dashboard-definitions summary { padding-block: .5rem; font-weight: 600; cursor: pointer; }
    .dashboard-definitions dl { margin: .25rem 0 0; }
    .dashboard-definitions dl > div { padding-block: .75rem; border-top: 1px solid var(--workspace-line); }
    .dashboard-definitions dt { font-weight: 600; }
    .dashboard-definitions dd { margin: .125rem 0 0; color: var(--workspace-muted); font-size: .875rem; }
    .dashboard-records h2 { color: var(--workspace-text); font-size: 1.125rem; font-weight: 700; }
    .dashboard-record-header { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: .5rem 1rem; }
    .dashboard-record-list, .dashboard-records .workspace-empty { margin-top: .875rem; }
    .dashboard-record-list { padding: 0; list-style: none; }
    .dashboard-record { border-top: 1px solid var(--workspace-line); }
    .dashboard-record-link { display: flex; justify-content: space-between; flex-wrap: wrap; align-items: baseline; gap: .25rem 1rem; padding-block: .75rem; color: var(--workspace-text); overflow-wrap: anywhere; }
    .dashboard-record-link:hover .dashboard-record-name { text-decoration: underline; text-underline-offset: .2em; }
    .dashboard-record-name { font-weight: 600; }
    .dashboard-record-note { display: block; }
  </style>
@endpush

@section('content')
  <div class="dashboard-overview" data-dashboard-mode="{{ $dashboardMode }}">
    <div class="flex justify-end">
      <a class="workspace-action" href="{{ route('admin.dashboard') }}" data-dashboard-refresh>Refresh dashboard</a>
    </div>

    @if ($dashboardMode === 'viewer')
      <p class="dashboard-read-only">You have read-only access to these workspace records.</p>
    @endif

    <section class="dashboard-cards" aria-label="Workspace summaries">
      @foreach ($cards as $card)
        <a class="workspace-panel dashboard-card" href="{{ route($card['route'], $card['parameters']) }}" data-dashboard-card="{{ $card['key'] }}">
          <span class="dashboard-card-label">
            {{ $card['label'] }}
            <span aria-hidden="true">↗</span>
          </span>
          <strong class="dashboard-card-value" data-dashboard-value>{{ number_format($card['value']) }}</strong>
          @if ($card['key'] === 'traffic-today')
            <span class="dashboard-card-note" data-dashboard-traffic-recorded>
              @if ($trafficRecordedAt)
                Today · Last recorded <time datetime="{{ $trafficRecordedAt->toIso8601String() }}">{{ $trafficRecordedAt->format('M j, Y \a\t H:i T') }}</time>
              @else
                No traffic recorded today.
              @endif
            </span>
          @endif
        </a>
      @endforeach
    </section>

    <details class="workspace-panel dashboard-definitions" data-dashboard-definitions>
      <summary>How these metrics are counted</summary>
      <dl>
        @foreach ($cards as $card)
          <div>
            <dt>{{ $card['label'] }}</dt>
            <dd data-dashboard-definition="{{ $card['key'] }}">{{ $card['definition'] }}</dd>
          </div>
        @endforeach
      </dl>
    </details>

    <div class="dashboard-records">
      @foreach ($recordLists as $list)
        <section class="workspace-panel" aria-labelledby="{{ $list['id'] }}">
          <div class="dashboard-record-header">
            <h2 id="{{ $list['id'] }}">{{ $list['heading'] }}</h2>
            <a class="workspace-action" href="{{ route($list['indexRoute'], $listFilters) }}">{{ $list['indexLabel'] }}</a>
          </div>

          @if ($list['records']->isEmpty())
            <p class="workspace-empty">{{ $list['empty'] }}</p>
          @else
            <ul class="dashboard-record-list" role="list">
              @foreach ($list['records'] as $record)
                <li class="dashboard-record">
                  <a class="dashboard-record-link" href="{{ route($list['recordRoute'], $record) }}">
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
