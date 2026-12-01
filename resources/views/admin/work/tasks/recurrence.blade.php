<section class="workspace-panel work-stack" aria-labelledby="work-recurrence-heading" data-work-recurrence>
  <h2 id="work-recurrence-heading">Recurring task</h2>
  @if ($project->paused_at !== null)
    <p class="work-warning">Automatic task creation is paused for this project.</p>
  @endif

  @if ($recurrence !== null && $recurrence->disabled_at === null)
    @php
      $nextAt = \Carbon\CarbonImmutable::parse($recurrence->next_at, 'UTC');
    @endphp
    <dl class="work-facts">
      <div>
        <dt>Repeat</dt>
        <dd>{{ $recurrence->frequency === 'daily' ? 'Every day' : 'Every week' }} at {{ $recurrence->local_time }} in {{ $recurrence->timezone }}</dd>
      </div>
      <div>
        <dt>Next scheduled time</dt>
        <dd><time datetime="{{ $nextAt->toIso8601String() }}">{{ $recurrence->next_local_date }} {{ $recurrence->local_time }} {{ $recurrence->timezone }}</time></dd>
      </div>
    </dl>
    <form class="work-actions" method="POST" action="{{ route('admin.work.tasks.recurrence.stop', ['task' => $task->id]) }}" data-work-recurrence-stop>
      @csrf
      @method('DELETE')
      <input type="hidden" name="rule_revision" value="{{ $recurrence->revision }}">
      <button class="workspace-action" type="submit">Stop recurrence</button>
    </form>
  @else
    @if ($recurrence?->hold_reason)
      <p class="work-warning">{{ $recurrence->hold_reason }}</p>
    @endif
    <p class="work-muted">Each occurrence creates a task from the current template and sets its start date to the scheduled day.</p>
    <form class="work-stack" method="POST" action="{{ route('admin.work.tasks.recurrence.store', ['task' => $task->id]) }}" data-work-recurrence-form>
      @csrf
      <input type="hidden" name="rule_revision" value="{{ $recurrence->revision ?? 0 }}">
      <div class="work-grid">
        <div>
          <label class="workspace-label" for="work-recurrence-frequency">Repeat</label>
          <select class="workspace-field" id="work-recurrence-frequency" name="frequency" required>
            <option value="">Choose frequency</option>
            <option value="daily" @selected(old('frequency', $recurrence->frequency ?? null) === 'daily')>Every day</option>
            <option value="weekly" @selected(old('frequency', $recurrence->frequency ?? null) === 'weekly')>Every week</option>
          </select>
        </div>
        <div>
          <label class="workspace-label" for="work-recurrence-timezone">Timezone</label>
          <select class="workspace-field" id="work-recurrence-timezone" name="timezone" required>
            @foreach ($recurrenceTimezones as $timezone)
              <option value="{{ $timezone }}" @selected(old('timezone', $recurrence->timezone ?? 'UTC') === $timezone)>{{ $timezone }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label class="workspace-label" for="work-recurrence-date">First date</label>
          <input class="workspace-field" id="work-recurrence-date" name="next_local_date" type="date" required
            value="{{ is_string(old('next_local_date')) ? old('next_local_date') : '' }}">
        </div>
        <div>
          <label class="workspace-label" for="work-recurrence-time">Local time</label>
          <input class="workspace-field" id="work-recurrence-time" name="local_time" type="time" required
            value="{{ is_string(old('local_time')) ? old('local_time') : ($recurrence->local_time ?? '') }}">
        </div>
      </div>
      <p class="work-muted">When clocks skip the scheduled time, that occurrence is skipped. When the time repeats, the earlier occurrence is used.</p>
      @foreach (['rule_revision', 'frequency', 'timezone', 'next_local_date', 'local_time'] as $field)
        @error($field)
          <p class="work-error" role="alert">{{ $message }}</p>
        @enderror
      @endforeach
      <div class="work-actions">
        <button class="workspace-action" type="submit">Schedule recurrence</button>
      </div>
    </form>
  @endif
</section>
