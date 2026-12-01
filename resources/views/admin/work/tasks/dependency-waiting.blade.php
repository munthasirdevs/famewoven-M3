@if ($task->waiting_on_prerequisite ?? false)
  <p class="work-warning" data-work-dependency-waiting>Waiting on a prerequisite.</p>
@endif
