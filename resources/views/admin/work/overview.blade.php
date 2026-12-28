@php
  $progress = $workOverview['progress'];
  $assignments = $workOverview['assignments'];
@endphp

<div class="work-stack" data-work-overview>
  <section class="workspace-panel work-stack work-ui-panel" aria-labelledby="work-overview-heading">
    <div class="work-ui-panel-heading">
      <span class="work-ui-icon-tile">@include('admin.work.icon', ['icon' => 'progress'])</span>
      <h2 id="work-overview-heading">Delivery progress</h2>
    </div>

    @if ($progress['total'] === 0)
      <p class="workspace-empty" data-work-deliverable-progress>No visible deliverables.</p>
    @else
      <div class="work-ui-progress">
        <div class="work-ui-progress-label">
          <p data-work-deliverable-progress>{{ $progress['done'] }} of {{ $progress['total'] }} deliverables complete</p>
          <strong>{{ (int) round($progress['done'] / $progress['total'] * 100) }}%</strong>
        </div>
        <progress value="{{ $progress['done'] }}" max="{{ $progress['total'] }}" aria-label="Deliverables complete"></progress>
      </div>
    @endif
    <p class="work-muted">Progress counts visible top-level tasks, excluding cancelled tasks.</p>

    <dl class="work-ui-metrics">
      <div>
        <dt>@if (\App\Support\PageAccess::visible('admin.work.tasks.index'))<a class="work-ui-metric-link" href="{{ route('admin.work.tasks.index', ['overdue' => 1]) }}">Overdue active tasks</a>@endif</dt>
        <dd data-work-overdue-total>{{ $workOverview['overdue'] }}</dd>
      </div>
      <div>
        <dt>Blocked or waiting tasks</dt>
        <dd data-work-blocked-total>{{ $workOverview['blocked'] }}</dd>
      </div>
    </dl>
  </section>

  <section class="workspace-panel work-stack work-ui-panel" aria-labelledby="work-workload-heading">
    <div class="work-ui-panel-heading">
      <span class="work-ui-icon-tile">@include('admin.work.icon', ['icon' => 'person'])</span>
      <h2 id="work-workload-heading">Active tasks by assignee</h2>
    </div>
    <p class="work-muted">The workload includes visible active tasks and subtasks.</p>
    @if ($assignments->isEmpty())
      <div class="workspace-empty">
        @if ($assignments->total() > 0)
          <p>This page has no assignments.</p>
          <a class="work-link" href="{{ $assignments->url(1) }}">Return to the first workload page</a>
        @else
          <p>No active tasks to show.</p>
        @endif
      </div>
    @else
      <ul class="work-list work-ui-list" role="list" data-work-assignment-workload>
        @foreach ($assignments as $assignment)
          <li class="work-ui-list-item work-ui-assignment">
            <span class="work-ui-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::initials($assignment->assignee_name, true) }}</span>
            <strong>{{ $assignment->assignee_name }}</strong>
            <span class="work-ui-badge">{{ $assignment->active_tasks }} {{ $assignment->active_tasks === 1 ? 'task' : 'tasks' }}</span>
          </li>
        @endforeach
      </ul>
      @include('admin.work.pagination', ['pages' => $assignments, 'label' => 'Workload pages'])
    @endif
  </section>
</div>
