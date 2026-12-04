<ul class="work-list work-ui-task-list" role="list">
  @foreach ($entries as $task)
    <li class="work-ui-task-row" data-work-task-row>
      <div>
        <a class="work-ui-task-title" href="{{ route('admin.work.tasks.show', ['task' => $task->id]) }}">{{ $task->title }}</a>
        @if ($showProjectTitle ?? true)
          <p class="work-muted">{{ $task->project_title }}</p>
        @endif
      </div>
      @include('admin.work.tasks.browse-facts')
    </li>
  @endforeach
</ul>
