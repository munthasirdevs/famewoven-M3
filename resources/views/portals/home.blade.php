@extends('layouts.workspace', ['workspacePortal' => \App\Enums\Portal::from($portal['slug'])])

@section('title', $portal['label'].' Workspace')
@section('header_title', $portal['label'].' workspace')

@push('styles')
  <style>
    .portal-access-requests h2 { margin: 0 0 1rem; color: var(--workspace-text); font-size: 1.125rem; font-weight: 700; }
    .portal-access-list { margin: 0; padding: 0; list-style: none; }
    .portal-access-row { display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap; gap: .5rem 1rem; padding-block: .875rem; border-top: 1px solid var(--workspace-line); }
    .portal-access-status { margin: 0; color: var(--workspace-text); font-weight: 600; }
    .portal-access-dates { display: flex; flex-wrap: wrap; gap: .5rem 1.5rem; margin: 0; font-size: .875rem; }
    .portal-access-dates dt { color: var(--workspace-muted); }
    .portal-access-dates dd { margin: .125rem 0 0; }
  </style>
@endpush

@section('content')
  <section class="workspace-panel portal-access-requests" aria-labelledby="portal-access-requests-heading" data-access-requests>
    <h2 id="portal-access-requests-heading">Access requests</h2>

    @if ($accessRequests === null)
      <div class="workspace-empty">
        <p>Access request history is temporarily unavailable.</p>
        <a class="workspace-action" href="{{ route($portal['home']) }}">Retry access history</a>
      </div>
    @elseif ($accessRequests->isEmpty())
      <p class="workspace-empty">No verified access requests for this workspace yet.</p>
    @else
      <ul class="portal-access-list" role="list">
        @foreach ($accessRequests as $accessRequest)
          @php
            $status = match ($accessRequest->status) {
              \App\Enums\OnboardingStatus::PendingVerification => 'Awaiting email verification',
              \App\Enums\OnboardingStatus::PendingApproval => 'Awaiting approval',
              \App\Enums\OnboardingStatus::Accepted => 'Approved',
              \App\Enums\OnboardingStatus::Denied => 'Request declined',
              \App\Enums\OnboardingStatus::Revoked => 'Access revoked',
            };
            $dates = ['Email verified' => $accessRequest->verified_at, 'Reviewed' => $accessRequest->reviewed_at];
          @endphp
          <li class="portal-access-row" data-access-request>
            <p class="portal-access-status">{{ $status }}</p>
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
