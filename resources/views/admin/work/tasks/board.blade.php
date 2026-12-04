@php
  $columns = $tasks->getCollection()->groupBy('status');
  $primaryLanes = array_fill_keys(['todo', 'in_progress', 'in_review', 'done'], true);
  $boardStatuses = array_replace(array_intersect_key($primaryLanes, $statuses), $statuses);
@endphp

<div class="work-ui-board" role="region" aria-label="Task board columns" tabindex="0">
  @foreach ($boardStatuses as $status => $heading)
    @php($cards = $columns->get($status, collect()))
    <section class="work-ui-lane" aria-labelledby="work-column-{{ $status }}" data-work-board-column="{{ $status }}">
      <div class="work-ui-lane-heading">
        <span class="work-ui-status-dot" aria-hidden="true"></span>
        <h3 id="work-column-{{ $status }}">{{ $heading }}</h3>
        <span class="work-ui-count">{{ $cards->count() }}</span>
      </div>
      @if ($cards->isNotEmpty())
        <ul class="work-list work-ui-cards" role="list">
          @foreach ($cards as $task)
            <li class="work-ui-task-card" data-work-task-row>
              <div class="work-ui-task-card-main">
                <span class="work-ui-badge" data-work-priority="{{ $task->priority }}">@include('admin.work.tasks.priority')</span>
                <h4><a href="{{ route('admin.work.tasks.show', ['task' => $task->id]) }}">{{ $task->title }}</a></h4>
                <p class="work-muted">{{ $task->project_title }}</p>
              </div>
              @include('admin.work.tasks.browse-facts', ['isBoardCard' => true])
              @if ($task->board_moves !== [])
                <details class="work-ui-move">
                  <summary aria-label="Move task {{ $task->title }}">
                    Move task @include('admin.work.icon', ['icon' => 'chevron'])
                  </summary>
                  <form method="POST" action="{{ route('admin.work.tasks.status', ['task' => $task->id] + $taskFilters) }}" data-work-status-form>
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="revision" value="{{ $task->revision }}">
                    <div>
                      <label class="workspace-label" for="work-move-{{ $task->id }}">Move to</label>
                      <select class="workspace-field" id="work-move-{{ $task->id }}" name="status" required>
                        <option value="">Select</option>
                        @foreach ($task->board_moves as $choice => $name)
                          <option value="{{ $choice }}">{{ $name }}</option>
                        @endforeach
                      </select>
                    </div>
                    <button class="workspace-action" type="submit" aria-label="Move task {{ $task->title }}">Move</button>
                  </form>
                </details>
              @endif
            </li>
          @endforeach
        </ul>
      @else
        <p class="work-ui-lane-empty">No tasks to show.</p>
      @endif
    </section>
  @endforeach
</div>
