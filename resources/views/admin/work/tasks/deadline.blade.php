@if ($task->deadline_kind === 'date' && $task->due_on)
  <time datetime="{{ $task->due_on }}">{{ $task->due_on }}</time> <span class="work-muted">(date only)</span>
@elseif ($task->deadline_kind === 'time' && $task->due_at)
  @php
    $due = \Carbon\CarbonImmutable::parse($task->due_at, 'UTC')->utc();
  @endphp
  <time datetime="{{ $due->toIso8601String() }}">{{ $due->format('Y-m-d H:i') }} UTC</time>
@else
  None
@endif
