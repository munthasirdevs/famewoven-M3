@extends('layouts.workspace', ['workspacePortal' => \App\Enums\Portal::from($portal['slug'])])

@section('title', $portal['label'].' Workspace')
@section('header_title', $portal['slug'] === 'influencer' ? 'Creator dashboard' : $portal['label'].' workspace')

@php
  $statusLabels = [
    \App\Enums\OnboardingStatus::PendingVerification->value => 'Awaiting email verification',
    \App\Enums\OnboardingStatus::PendingApproval->value => 'Awaiting approval',
    \App\Enums\OnboardingStatus::Accepted->value => 'Approved',
    \App\Enums\OnboardingStatus::Denied->value => 'Request declined',
    \App\Enums\OnboardingStatus::Revoked->value => 'Access revoked',
  ];
@endphp

@push('styles')
  <style>
    .portal-access-requests h2 { margin: 0 0 1rem; color: var(--workspace-text); font-size: 1.125rem; font-weight: 700; }
    .portal-access-filter { display: flex; flex-wrap: wrap; align-items: end; gap: .75rem; margin-bottom: 1rem; }
    .portal-access-list { margin: 0; padding: 0; list-style: none; }
    .portal-access-row { display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap; gap: .5rem 1rem; padding-block: .875rem; border-top: 1px solid var(--workspace-line); }
    .portal-access-status { margin: 0; color: var(--workspace-text); font-weight: 600; }
    .portal-access-dates { display: flex; flex-wrap: wrap; gap: .5rem 1.5rem; margin: 0; font-size: .875rem; }
    .portal-access-dates dt { color: var(--workspace-muted); }
    .portal-access-dates dd { margin: .125rem 0 0; }
  </style>
@endpush

@section('content')
  @if ($portal['slug'] === 'influencer')
    @include('portals.creator-dashboard')
  @endif
  @if ($portal['slug'] === \App\Enums\Portal::Client->value)
    <p>@if (\App\Support\PageAccess::visible('portal.client.work.index'))<a class="workspace-action" href="{{ route('portal.client.work.index') }}" data-client-work-link>Shared work</a>@endif</p>
  @endif
  <section class="workspace-panel portal-access-requests" aria-labelledby="portal-access-requests-heading" data-access-requests>
    <h2 id="portal-access-requests-heading">Access requests</h2>

    @if ($accessRequests !== null)
      <form class="portal-access-filter" method="GET" action="{{ route($portal['home']) }}">
        <div>
          <label class="workspace-label" for="portal-access-status">Status</label>
          <select class="workspace-field" id="portal-access-status" name="status">
            <option value="" @selected($accessStatus === null)>All statuses</option>
            @foreach ($statusLabels as $value => $label)
              <option value="{{ $value }}" @selected($accessStatus?->value === $value)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
        <button type="submit" class="workspace-action">Filter</button>
        @if ($accessStatus)
          <a class="workspace-action" href="{{ route($portal['home']) }}">Clear filter</a>
        @endif
      </form>
    @endif

    @if ($accessRequests === null)
      <div class="workspace-empty">
        <p>Access request history is temporarily unavailable.</p>
        <a class="workspace-action" href="{{ route($portal['home'], $accessStatus ? ['status' => $accessStatus->value] : []) }}">Retry access history</a>
      </div>
    @elseif ($accessRequests->isEmpty())
      <p class="workspace-empty">{{ $accessStatus ? 'No verified access requests match this status.' : 'No verified access requests for this workspace yet.' }}</p>
    @else
      <ul class="portal-access-list" role="list">
        @foreach ($accessRequests as $accessRequest)
          @php($dates = ['Email verified' => $accessRequest->verified_at, 'Reviewed' => $accessRequest->reviewed_at])
          <li class="portal-access-row" data-access-request>
            <p class="portal-access-status">{{ $statusLabels[$accessRequest->status->value] }}</p>
            <dl class="portal-access-dates">
              @foreach ($dates as $label => $date)
                @if ($date)
                  <div>
                    <dt>{{ $label }}</dt>
                    <dd><time datetime="{{ $date->toIso8601String() }}">{{ $date->format('M j, Y') }}</time></dd>
                  </div>
                @endif
              @endforeach
            </dl>
          </li>
        @endforeach
      </ul>
    @endif
  </section>
@endsection
