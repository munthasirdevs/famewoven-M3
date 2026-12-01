@php
  $actionLabels = [
      'move' => 'Moved on board',
      'start' => 'Work started',
      'submit_review' => 'Submitted for review',
      'approve_review' => 'Review approved',
      'request_changes' => 'Changes requested',
      'complete' => 'Work completed',
      'block' => 'Task blocked',
      'unblock' => 'Blocker resolved',
      'cancel' => 'Task cancelled',
      'reopen' => 'Task reopened',
  ];
@endphp

<section class="workspace-panel work-stack" aria-labelledby="work-task-history-heading" data-work-task-history>
  <h2 id="work-task-history-heading">Status history</h2>
  @if ($transitions->isEmpty())
    @if ($transitions->total() > 0)
      <div class="workspace-empty">
        <p>This page has no status changes.</p>
        <a class="work-link" href="{{ $transitions->url(1) }}">Return to the first page</a>
      </div>
    @else
      <p class="work-muted">No status changes recorded.</p>
    @endif
  @else
    <ol class="work-list" role="list">
      @foreach ($transitions as $entry)
        @php
          $createdAt = \Carbon\CarbonImmutable::parse($entry->created_at);
        @endphp
        <li class="work-row" data-work-task-history-entry data-work-history-action="{{ $entry->action }}">
          <div>
            <h3>{{ $actionLabels[$entry->action] ?? 'Status changed' }}</h3>
            <p class="work-muted"><time datetime="{{ $createdAt->toIso8601String() }}">{{ $createdAt->format('M j, Y H:i T') }}</time></p>
          </div>
          <dl class="work-facts">
            <div>
              <dt>Status change</dt>
              <dd>{{ $statuses[$entry->old_status] ?? 'Unavailable' }} to {{ $statuses[$entry->new_status] ?? 'Unavailable' }}</dd>
            </div>
            <div>
              <dt>Changed by</dt>
              <dd>{{ $entry->actor_name ?? 'Former staff member' }}</dd>
            </div>
            @if (filled($entry->reason))
              <div>
                <dt>Reason</dt>
                <dd class="work-text">{{ $entry->reason }}</dd>
              </div>
            @endif
          </dl>
        </li>
      @endforeach
    </ol>
    @include('admin.work.pagination', ['pages' => $transitions, 'label' => 'Task history pages'])
  @endif
</section>
