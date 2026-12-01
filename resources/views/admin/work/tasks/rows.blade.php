<ul class="work-list" role="list">
  @foreach ($entries as $task)
    <li class="work-row" data-work-task-row>
      <div>
        <a class="work-link" href="{{ route('admin.work.tasks.show', ['task' => $task->id]) }}">{{ $task->title }}</a>
        <p class="work-muted">{{ $task->project_title }}</p>
      </div>
      @include('admin.work.tasks.browse-facts')
    </li>
  @endforeach
</ul>
