@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Edit task schedule')
@section('header_title', 'Edit task schedule')

@include('admin.work.styles')

@php
  $default = $proposed ?? $schedule;
  $timedDue = $default['due_at'] ? \Carbon\CarbonImmutable::parse($default['due_at'], 'UTC')->utc() : null;
  $defaultDueDate = $timedDue?->toDateString() ?? $default['due_on'];
  $original = [
      'start_date' => $default['start_date'],
      'deadline_kind' => $default['deadline_kind'],
      'due_date' => $defaultDueDate,
      'due_time' => $timedDue?->format('H:i'),
  ];
  $fieldValue = static function (string $field) use ($original): string {
      $value = old($field, $original[$field]);

      return is_string($value) ? $value : '';
  };
  $deadlineTypes = ['none' => 'None', 'date' => 'Date only', 'time' => 'Date and time'];
  $dateFields = ['start_date' => ['Start date (optional)', 'date'], 'due_date' => ['Due date', 'date'], 'due_time' => ['Due time (UTC)', 'time']];
  $priorSchedule = ['current' => ['Current schedule', $schedule], 'proposed' => ['Proposed schedule', $proposed]];
@endphp

@section('content')
  <div class="work-page" data-portal-session-private @if ($proposed !== null) data-work-schedule-conflict @endif>
    <div class="work-actions">
      <a class="work-link" href="{{ route('admin.work.tasks.show', ['task' => $task->id]) }}">Back to task</a>
    </div>

    @if ($proposed !== null)
      <section class="workspace-panel work-stack" aria-labelledby="work-schedule-conflict-heading">
        <h2 id="work-schedule-conflict-heading">Schedule conflict</h2>
        <p>The task schedule changed while you were editing. Compare the current and proposed dates before saving again.</p>
        <div class="work-grid">
          @foreach ($priorSchedule as $version => [$label, $dates])
            <div class="work-stack" data-work-schedule-version="{{ $version }}">
              <h3>{{ $label }}</h3>
              <dl class="work-facts">
                <div>
                  <dt>Start date</dt>
                  <dd>
                    @if ($dates['start_date'] !== null)
                      <time datetime="{{ $dates['start_date'] }}">{{ $dates['start_date'] }}</time>
                    @else
                      None
                    @endif
                  </dd>
                </div>
                <div>
                  <dt>Deadline</dt>
                  <dd>@include('admin.work.tasks.deadline', ['task' => (object) $dates])</dd>
                </div>
              </dl>
            </div>
          @endforeach
        </div>
      </section>
    @endif

    <form class="workspace-panel work-stack" method="POST" action="{{ route('admin.work.tasks.schedule.update', ['task' => $task->id]) }}"
      aria-labelledby="work-edit-schedule-heading" data-work-schedule-form>
      @csrf
      @method('PATCH')
      <input type="hidden" name="revision" value="{{ $task->revision }}">
      <div>
        <h2 id="work-edit-schedule-heading">Task dates</h2>
        <p class="work-muted work-text">{{ $task->title }}</p>
      </div>
      @error('revision')
        <p class="work-error" role="alert">{{ $message }}</p>
      @enderror
      <fieldset class="work-fieldset" aria-describedby="work-edit-schedule-help">
        <legend>Schedule</legend>
        <p class="work-muted" id="work-edit-schedule-help">For a date-only deadline, enter the due date. For a timed deadline, enter the due date and time in UTC.</p>
        <div class="work-grid">
          <div>
            <label class="workspace-label" for="work-schedule-deadline-kind">Deadline type</label>
            <select class="workspace-field" id="work-schedule-deadline-kind" name="deadline_kind" required
              @error('deadline_kind') aria-invalid="true" aria-describedby="work-schedule-deadline-kind-error" @enderror>
              @foreach ($deadlineTypes as $kind => $label)
                <option value="{{ $kind }}" @selected($fieldValue('deadline_kind') === $kind)>{{ $label }}</option>
              @endforeach
            </select>
            @error('deadline_kind')
              <p class="work-error" id="work-schedule-deadline-kind-error" role="alert">{{ $message }}</p>
            @enderror
          </div>
          @foreach ($dateFields as $field => [$label, $type])
            <div>
              <label class="workspace-label" for="work-schedule-{{ $field }}">{{ $label }}</label>
              <input class="workspace-field" id="work-schedule-{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ $fieldValue($field) }}"
                @error($field) aria-invalid="true" aria-describedby="work-schedule-{{ $field }}-error" @enderror>
              @error($field)
                <p class="work-error" id="work-schedule-{{ $field }}-error" role="alert">{{ $message }}</p>
              @enderror
            </div>
          @endforeach
        </div>
      </fieldset>
      @if (! $errors->any() && $defaultDueDate && $default['start_date'] && $defaultDueDate < $default['start_date'])
        <p class="work-warning" data-work-schedule-warning>The deadline is earlier than the start date.</p>
      @endif
      <div class="work-actions">
        <button class="workspace-action workspace-action--primary" type="submit">{{ $proposed === null ? 'Save schedule' : 'Save proposed schedule' }}</button>
      </div>
    </form>
  </div>
@endsection
