@php
  $columns = $tasks->getCollection()->groupBy('status');
@endphp

<div class="work-board" role="group" aria-label="Task board">
  @foreach ($statuses as $status => $heading)
    <section class="work-board-column work-stack" aria-labelledby="work-column-{{ $status }}" data-work-board-column="{{ $status }}">
      <h3 id="work-column-{{ $status }}">{{ $heading }}</h3>
      @if ($columns->has($status))
        <ul class="work-list work-stack" role="list">
          @foreach ($columns->get($status) as $task)
            <li class="work-board-card work-stack" data-work-task-row>
              <div>
                <h4><a class="work-link" href="{{ route('admin.work.tasks.show', ['task' => $task->id]) }}">{{ $task->title }}</a></h4>
                <p class="work-muted">{{ $task->project_title }}</p>
              </div>
              @include('admin.work.tasks.browse-facts')
              @if ($task->can_move)
                <form class="work-stack" method="POST" action="{{ route('admin.work.tasks.status', ['task' => $task->id] + $taskFilters) }}" data-work-status-form>
                  @csrf
                  @method('PATCH')
                  <input type="hidden" name="revision" value="{{ $task->revision }}">
                  <div>
                    <label class="workspace-label" for="work-move-{{ $task->id }}">Move to</label>
                    <select class="workspace-field" id="work-move-{{ $task->id }}" name="status" required>
                      <option value="">Select</option>
                      @foreach ($statuses as $choice => $name)
                        @if ($choice !== $task->status)
                          <option value="{{ $choice }}">{{ $name }}</option>
                        @endif
                      @endforeach
                    </select>
                  </div>
                  <div class="work-actions">
                    <button class="workspace-action" type="submit" aria-label="Move task {{ $task->title }}">Move task</button>
                  </div>
                </form>
              @endif
            </li>
          @endforeach
        </ul>
      @else
        <p class="work-muted">No tasks to show.</p>
      @endif
    </section>
  @endforeach
</div>
