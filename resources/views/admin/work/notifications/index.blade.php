@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Work notifications')
@section('header_title', 'Work notifications')

@include('admin.work.styles')

@php
  $noticeTypes = ['assignment' => 'Task assignment', 'due_reminder' => 'Due date reminder'];
  $deliveryStatuses = ['pending' => 'Pending', 'delivered' => 'Delivered', 'failed' => 'Failed', 'suppressed' => 'Suppressed'];
  $preferenceFields = ['assignment_enabled' => 'Task assignments', 'reminder_enabled' => 'Due date reminders'];
@endphp

@section('content')
  <div class="work-page" data-work-notices data-portal-session-private>
    <div class="work-actions">
      <a class="work-link" href="{{ route('admin.work.index') }}">Back to projects</a>
      <a class="work-link" href="{{ route('admin.work.tasks.index') }}">Browse tasks</a>
    </div>
    @if (session()->has('workStatus'))
      <p class="workspace-panel" role="status" data-work-feedback>{{ session('workStatus') }}</p>
    @endif

    <section class="workspace-panel work-stack" aria-labelledby="work-notices-heading">
      <h2 id="work-notices-heading">Delivery log</h2>
      @if ($notices->isEmpty())
        <div class="workspace-empty">
          @if ($notices->total() > 0)
            <p>This page has no notifications.</p>
            <a class="work-link" href="{{ $notices->url(1) }}">Return to the first page</a>
          @else
            <p>No work notifications to show.</p>
          @endif
        </div>
      @else
        <ul class="work-list" role="list">
          @foreach ($notices as $notice)
            @php
              $recordedAt = \Carbon\CarbonImmutable::parse($notice->created_at, 'UTC')->utc();
              $deliveredAt = $notice->delivered_at ? \Carbon\CarbonImmutable::parse($notice->delivered_at, 'UTC')->utc() : null;
            @endphp
            <li class="work-row" data-work-notice-row>
              <div>
                <h3><a class="work-link work-text" href="{{ route('admin.work.tasks.show', ['task' => $notice->task_id]) }}">{{ $notice->task_title }}</a></h3>
                <p class="work-muted">{{ $noticeTypes[$notice->kind] ?? 'Work notification' }}</p>
              </div>
              <div class="work-stack">
                <dl class="work-facts">
                  <div>
                    <dt>Status</dt>
                    <dd data-work-notice-status>{{ $deliveryStatuses[$notice->status] ?? 'Unavailable' }}</dd>
                  </div>
                  <div>
                    <dt>Recorded</dt>
                    <dd><time datetime="{{ $recordedAt->toIso8601String() }}">{{ $recordedAt->format('M j, Y H:i') }} UTC</time></dd>
                  </div>
                  @if ($notice->status === 'delivered' && $deliveredAt)
                    <div>
                      <dt>Delivered</dt>
                      <dd><time datetime="{{ $deliveredAt->toIso8601String() }}">{{ $deliveredAt->format('M j, Y H:i') }} UTC</time></dd>
                    </div>
                  @endif
                  <div>
                    <dt>Delivery attempts</dt>
                    <dd>{{ $notice->attempts }} of 3</dd>
                  </div>
                </dl>
                @if ($notice->failure_reason === 'In-app delivery failed.' && in_array($notice->status, ['failed', 'suppressed'], true))
                  <p class="work-warning">{{ $notice->status === 'suppressed' ? 'A previous attempt failed.' : 'In-app delivery failed.' }}</p>
                @endif
                @if ($notice->status === 'failed')
                  <p class="work-warning">{{ $notice->attempts >= 3 ? 'Retry limit reached.' : 'Eligible for retry.' }}</p>
                @elseif ($notice->status === 'pending')
                  <p class="work-muted">{{ $notice->attempts > 0 ? 'Waiting for a retry.' : 'Waiting for delivery.' }}</p>
                @endif
              </div>
            </li>
          @endforeach
        </ul>
        @include('admin.work.pagination', ['pages' => $notices, 'label' => 'Work notification pages'])
      @endif
    </section>

    <section class="workspace-panel work-stack" aria-labelledby="work-notice-preferences-heading">
      <h2 id="work-notice-preferences-heading">Personal preferences</h2>
      <p>Work notifications appear here in the workspace. Date-only reminders are scheduled for the due date in UTC. Timed reminders are scheduled when the deadline is within the next 24 hours.</p>
      <form class="work-stack" method="POST" action="{{ route('admin.work.notifications.preferences') }}" data-work-notice-preferences>
        @csrf
        @method('PATCH')
        @foreach ($preferenceFields as $field => $label)
          <div>
            <input type="hidden" name="{{ $field }}" value="0">
            <label class="work-checkbox">
              <input type="checkbox" name="{{ $field }}" value="1"
                @checked(in_array(old($field, $noticePreferences[$field]), [true, 1, '1'], true))
                @error($field) aria-invalid="true" aria-describedby="work-notice-{{ $field }}-error" @enderror>
              {{ $label }}
            </label>
            @error($field)
              <p class="work-error" id="work-notice-{{ $field }}-error" role="alert">{{ $message }}</p>
            @enderror
          </div>
        @endforeach
        <div class="work-actions">
          <button class="workspace-action" type="submit">Save preferences</button>
        </div>
      </form>
    </section>
  </div>
@endsection
