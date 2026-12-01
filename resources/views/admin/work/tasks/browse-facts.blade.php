<div>
  <dl class="work-facts">
    @if ($taskView !== 'board')
      <div>
        <dt>Status</dt>
        <dd>{{ $statuses[$task->status] ?? 'Unavailable' }}</dd>
      </div>
    @endif
    <div>
      <dt>Priority</dt>
      <dd>@include('admin.work.tasks.priority')</dd>
    </div>
    <div>
      <dt>Assignee</dt>
      <dd>{{ $task->assignee_name ?? 'Unassigned' }}</dd>
    </div>
    <div>
      <dt>Deadline</dt>
      <dd>@include('admin.work.tasks.deadline')</dd>
    </div>
  </dl>
  @if ($task->overdue)
    <p class="work-warning" data-work-overdue>Overdue</p>
  @endif
  @include('admin.work.tasks.dependency-waiting')
  @if ($task->unassigned_active)
    <p class="work-warning">This active task is unassigned.</p>
  @endif
</div>
