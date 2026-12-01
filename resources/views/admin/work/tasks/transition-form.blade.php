@php
  $actionWasSubmitted = old('action') === $actionKey;
  $oldReason = $actionWasSubmitted ? old('reason') : null;
  $oldBlocker = $actionWasSubmitted ? old('blocker_user_id') : null;
  $reasonInput = 'work-transition-'.$actionKey.'-reason';
  $blockerInput = 'work-transition-'.$actionKey.'-blocker';
  $reasonLabel = match ($actionKey) {
      'request_changes' => 'Reason for requesting changes',
      'block' => 'Reason the task is blocked',
      'unblock' => 'How the blocker was resolved',
      'cancel' => 'Reason for cancellation',
      'reopen' => 'Reason for reopening',
      default => 'Reason',
  };
@endphp

<form class="work-stack" method="POST" action="{{ route('admin.work.tasks.transition', ['task' => $task->id]) }}"
  data-work-transition-form data-work-transition-action="{{ $actionKey }}">
  @csrf
  @method('PATCH')
  <input type="hidden" name="revision" value="{{ $task->revision }}">
  <input type="hidden" name="action" value="{{ $actionKey }}">

  @if ($action['requires_reason'])
    <div>
      <label class="workspace-label" for="{{ $reasonInput }}">{{ $reasonLabel }}</label>
      <textarea id="{{ $reasonInput }}" class="workspace-field work-textarea" name="reason" rows="3" maxlength="1000" required
        @if ($actionWasSubmitted && $errors->has('reason')) aria-invalid="true" aria-describedby="{{ $reasonInput }}-error" @endif>{{ is_string($oldReason) ? "\n".$oldReason : '' }}</textarea>
      @if ($actionWasSubmitted && $errors->has('reason'))
        <p class="work-error" id="{{ $reasonInput }}-error">{{ $errors->first('reason') }}</p>
      @endif
    </div>
  @endif

  @if ($action['requires_blocker'])
    <div>
      <label class="workspace-label" for="{{ $blockerInput }}">Person responsible for resolving the blocker</label>
      <select class="workspace-field" id="{{ $blockerInput }}" name="blocker_user_id" required
        @if ($actionWasSubmitted && $errors->has('blocker_user_id')) aria-invalid="true" aria-describedby="{{ $blockerInput }}-error" @endif>
        <option value="">Select a staff member</option>
        @foreach ($blockers as $id => $name)
          <option value="{{ $id }}" @selected(is_scalar($oldBlocker) && (string) $oldBlocker === (string) $id)>{{ $name }}</option>
        @endforeach
      </select>
      @if ($actionWasSubmitted && $errors->has('blocker_user_id'))
        <p class="work-error" id="{{ $blockerInput }}-error">{{ $errors->first('blocker_user_id') }}</p>
      @endif
    </div>
  @endif

  <div class="work-actions">
    <button class="workspace-action" type="submit">{{ $action['label'] }}</button>
  </div>
</form>
