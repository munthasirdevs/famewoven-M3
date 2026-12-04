<div class="work-ui-task-details">
  <dl class="work-ui-task-facts">
    @unless ($isBoardCard ?? false)
      <div>
        <dt>Status</dt>
        <dd><span class="work-ui-badge" data-work-task-state="{{ $task->status }}">@include('admin.work.tasks.status')</span></dd>
      </div>
      <div>
        <dt>Priority</dt>
        <dd><span class="work-ui-badge" data-work-priority="{{ $task->priority }}">@include('admin.work.tasks.priority')</span></dd>
      </div>
    @endunless
    <div>
      <dt>Assignee</dt>
      <dd class="work-ui-task-person">
        @if ($task->assignee_name)
          <span class="work-ui-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::initials($task->assignee_name, true) }}</span>
        @endif
        {{ $task->assignee_name ?? 'Unassigned' }}
      </dd>
    </div>
    <div>
      <dt>Deadline</dt>
      <dd @class(['work-warning' => $task->overdue])>
        @include('admin.work.tasks.deadline')
        @if ($task->overdue)
          <span class="work-ui-overdue" data-work-overdue>Overdue</span>
        @endif
      </dd>
    </div>
  </dl>
  @include('admin.work.tasks.dependency-waiting')
  @if ($task->unassigned_active)
    <p class="work-warning">This active task is unassigned.</p>
  @endif
</div>
