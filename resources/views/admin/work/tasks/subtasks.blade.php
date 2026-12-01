<section class="workspace-panel work-stack" aria-labelledby="work-subtasks-heading" data-work-subtasks>
  <div class="work-actions">
    <h2 id="work-subtasks-heading">Subtasks</h2>
    @if ($canCreateSubtask)
      <a class="workspace-action" href="{{ route('admin.work.tasks.subtasks.create', ['task' => $task->id]) }}" data-work-subtask-create>New subtask</a>
    @endif
  </div>
  <div data-work-subtask-progress>
    <p>{{ $subtaskProgress['done'] }} of {{ $subtaskProgress['total'] }} required subtasks complete</p>
    <p class="work-muted">Progress counts visible required subtasks. Cancelled required subtasks remain incomplete.</p>
  </div>

  @if ($subtasks->isEmpty())
    <div class="workspace-empty">
      @if ($subtasks->total() > 0)
        <p>This page has no subtasks.</p>
        <a class="work-link" href="{{ $subtasks->url(1) }}">Return to the first page</a>
      @else
        <p>No subtasks to show.</p>
      @endif
    </div>
  @else
    <ul class="work-list" role="list">
      @foreach ($subtasks as $subtask)
        <li class="work-row" data-work-subtask-row>
          <h3><a class="work-link work-text" href="{{ route('admin.work.tasks.show', ['task' => $subtask->id]) }}">{{ $subtask->title }}</a></h3>
          <dl class="work-facts">
            <div>
              <dt>Status</dt>
              <dd>@include('admin.work.tasks.status', ['task' => $subtask])</dd>
            </div>
            <div>
              <dt>Assignee</dt>
              <dd>{{ $subtask->assignee_name ?? 'Unassigned' }}</dd>
            </div>
            <div>
              <dt>Requirement</dt>
              <dd>{{ $subtask->is_required ? 'Required' : 'Optional' }}</dd>
            </div>
          </dl>
        </li>
      @endforeach
    </ul>
    @include('admin.work.pagination', ['pages' => $subtasks, 'label' => 'Subtask pages'])
  @endif
</section>
