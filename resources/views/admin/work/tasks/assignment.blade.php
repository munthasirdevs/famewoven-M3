@php
  $selectedAssignee = old('assignee_id', $task->assignee_user_id);
  $selectedAssignee = is_scalar($selectedAssignee) ? (string) $selectedAssignee : '';
  $hasUnavailableAssignee = $selectedAssignee !== '' && ! array_key_exists($selectedAssignee, $assignmentChoices);
@endphp

<section class="workspace-panel work-stack" aria-labelledby="work-assignment-heading">
  <h2 id="work-assignment-heading">Change assignee</h2>
  <form class="work-stack" method="POST" action="{{ route('admin.work.tasks.assignment', ['task' => $task->id]) }}" data-work-assignment-form>
    @csrf
    @method('PATCH')
    <input type="hidden" name="revision" value="{{ $task->revision }}">
    <div>
      <label class="workspace-label" for="work-change-assignee">Assignee</label>
      <select class="workspace-field" id="work-change-assignee" name="assignee_id"
        @error('assignee_id') aria-invalid="true" aria-describedby="work-change-assignee-error" @enderror>
        @if ($hasUnavailableAssignee)
          <option value="" disabled selected>Assignee unavailable</option>
        @endif
        <option value="" @selected($selectedAssignee === '')>Unassigned</option>
        @foreach ($assignmentChoices as $id => $name)
          <option value="{{ $id }}" @selected($selectedAssignee === (string) $id)>{{ $name }}</option>
        @endforeach
      </select>
      @error('assignee_id')
        <p id="work-change-assignee-error" class="work-error" role="alert">{{ $message }}</p>
      @enderror
    </div>
    <div class="work-actions">
      <button class="workspace-action" type="submit">Save assignee</button>
    </div>
  </form>
</section>
