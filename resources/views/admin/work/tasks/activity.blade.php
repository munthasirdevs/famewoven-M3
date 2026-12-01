@php
  $activityLabels = [
      'assignment_changed' => 'Assignee changed',
      'schedule_changed' => 'Schedule changed',
      'dependency_added' => 'Prerequisite added',
      'dependency_removed' => 'Prerequisite removed',
      'visibility_added' => 'Client access granted',
      'visibility_removed' => 'Client access revoked',
  ];
@endphp

<section class="workspace-panel work-stack" aria-labelledby="work-task-activity-heading" data-work-task-activity>
  <h2 id="work-task-activity-heading">Other changes</h2>
  @if ($activities->isEmpty())
    @if ($activities->total() > 0)
      <div class="workspace-empty">
        <p>This page has no changes.</p>
        <a class="work-link" href="{{ $activities->url(1) }}">Return to the first page</a>
      </div>
    @else
      <p class="work-muted">No other changes recorded.</p>
    @endif
  @else
    <ol class="work-list" role="list">
      @foreach ($activities as $activity)
        @php
          $recordedAt = \Carbon\CarbonImmutable::parse($activity->created_at, 'UTC')->utc();
        @endphp
        <li class="work-row" data-work-activity-row data-work-activity-action="{{ $activity->action }}">
          <div class="work-stack">
            <h3>{{ $activityLabels[$activity->action] ?? 'Task changed' }}</h3>
            <dl class="work-facts">
              <div>
                <dt>Changed by</dt>
                <dd data-work-activity-actor>{{ $activity->actor_name ?? 'Former staff member' }}</dd>
              </div>
              <div>
                <dt>Recorded</dt>
                <dd><time datetime="{{ $recordedAt->toIso8601String() }}">{{ $recordedAt->format('Y-m-d H:i:s') }} UTC</time></dd>
              </div>
            </dl>
          </div>
          @if ($activity->details !== [])
            <ul class="work-list work-stack" role="list">
              @foreach ($activity->details as $detail)
                <li data-work-activity-detail>
                  <h4>{{ $detail['label'] }}</h4>
                  <dl class="work-facts">
                    <div>
                      <dt>Before</dt>
                      <dd data-work-activity-before>{{ $detail['old'] }}</dd>
                    </div>
                    <div>
                      <dt>After</dt>
                      <dd data-work-activity-after>{{ $detail['new'] }}</dd>
                    </div>
                  </dl>
                </li>
              @endforeach
            </ul>
          @else
            <p class="work-muted">Change details are unavailable.</p>
          @endif
        </li>
      @endforeach
    </ol>
    @include('admin.work.pagination', ['pages' => $activities, 'label' => 'Task activity pages'])
  @endif
</section>
