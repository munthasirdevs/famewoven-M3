<section class="workspace-panel work-stack" aria-labelledby="work-overview-heading" data-work-overview>
  <h2 id="work-overview-heading">Workload and progress</h2>

  <div class="work-stack">
    <h3>Deliverables</h3>
    @if ($workOverview['progress']['total'] === 0)
      <p data-work-deliverable-progress>No visible deliverables.</p>
    @else
      <p data-work-deliverable-progress>{{ $workOverview['progress']['done'] }} of {{ $workOverview['progress']['total'] }} deliverables complete</p>
    @endif
    <p class="work-muted">Progress counts visible top-level tasks, excluding cancelled tasks.</p>
  </div>

  <dl class="work-facts">
    <div>
      <dt>Overdue active tasks</dt>
      <dd data-work-overdue-total>{{ $workOverview['overdue'] }}</dd>
    </div>
    <div>
      <dt>Blocked or waiting tasks</dt>
      <dd data-work-blocked-total>{{ $workOverview['blocked'] }}</dd>
    </div>
  </dl>

  <div class="work-stack">
    <h3>Active tasks by assignee</h3>
    <p class="work-muted">The workload includes visible active tasks and subtasks.</p>
    @php($assignments = $workOverview['assignments'])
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
      <ul class="work-list" role="list" data-work-assignment-workload>
        @foreach ($assignments as $assignment)
          <li class="work-row">
            <span class="work-text">{{ $assignment->assignee_name }}</span>
            <span>{{ $assignment->active_tasks }} {{ $assignment->active_tasks === 1 ? 'task' : 'tasks' }}</span>
          </li>
        @endforeach
      </ul>
      @include('admin.work.pagination', ['pages' => $assignments, 'label' => 'Workload pages'])
    @endif
  </div>
</section>
