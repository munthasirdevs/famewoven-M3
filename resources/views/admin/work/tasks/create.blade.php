@extends('layouts.workspace', ['workspacePortal' => $portal])

@php
  $isSubtask = isset($parentTask);
  $formTitle = $isSubtask ? 'New subtask' : 'New task';
  $returnUrl = $isSubtask
    ? route('admin.work.tasks.show', ['task' => $parentTask->id])
    : route('admin.work.projects.show', ['project' => $project->id]);
  $actionUrl = $isSubtask
    ? route('admin.work.tasks.subtasks.store', ['task' => $parentTask->id])
    : route('admin.work.tasks.store', ['project' => $project->id]);

  $oldStatus = old('status', 'backlog');
  $oldPriority = old('priority', 'normal');
  $oldAssignee = old('assignee_id', '');
  $oldAssignee = is_scalar($oldAssignee) ? (string) $oldAssignee : '';
  $oldReviewer = old('reviewer_id', '');
  $oldRequirement = old('is_required', true);
  $oldDeadline = old('deadline_kind', 'none');
  $dateValue = static fn (string $name): string => is_string(old($name)) ? old($name) : '';
  $deadlineTypes = ['none' => 'None', 'date' => 'Date only', 'time' => 'Date and time'];
  $dateFields = ['due_date' => ['Due date', 'date'], 'due_time' => ['Due time (UTC)', 'time']];
@endphp

@section('title', $formTitle)
@section('header_title', $formTitle)

@include('admin.work.styles')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/work-dashboard.css') }}">
@endpush

@push('scripts')
  <script src="{{ asset('js/work-deadline.js') }}" defer></script>
@endpush

@section('content')
  <div class="work-page work-ui work-ui-create" data-portal-session-private>
    <header class="work-ui-hero work-ui-hero--manager">
      <div class="work-ui-intro">
        <a class="work-ui-back" href="{{ $returnUrl }}">{{ $isSubtask ? 'Back to parent task' : 'Back to project' }}</a>
        <h2>{{ $project->title }}</h2>
        @if ($isSubtask)
          <p class="work-text">Parent task {{ $parentTask->title }}</p>
        @endif
      </div>
    </header>

    <form class="work-stack" method="POST" action="{{ $actionUrl }}"
      aria-labelledby="work-task-form-heading" data-work-task-form @if ($isSubtask) data-work-subtask-form @endif>
      @csrf
      <input type="hidden" name="submission_id" value="{{ $submissionId }}">

      <div class="work-ui-create-layout">
        <div class="work-stack work-ui-create-main">
          <section class="workspace-panel work-stack work-ui-panel" aria-labelledby="work-task-form-heading">
            <div class="work-ui-panel-heading">
              <span class="work-ui-icon-tile">@include('admin.work.icon', ['icon' => 'list'])</span>
              <h2 id="work-task-form-heading">{{ $isSubtask ? 'Subtask details' : 'Task details' }}</h2>
            </div>
            @include('admin.work.fields')
          </section>

          <section class="workspace-panel work-stack work-ui-panel" aria-labelledby="work-task-schedule-heading">
            <div class="work-ui-panel-heading">
              <span class="work-ui-icon-tile">@include('admin.work.icon', ['icon' => 'calendar'])</span>
              <h2 id="work-task-schedule-heading">Schedule</h2>
            </div>
            <div>
              <div class="work-ui-create-fields">
                <div>
                  <label class="workspace-label" for="work-start-date">Start date (optional)</label>
                  <input class="workspace-field" id="work-start-date" name="start_date" type="date" value="{{ $dateValue('start_date') }}"
                    @error('start_date') aria-invalid="true" aria-describedby="work-start-date-error" @enderror>
                  @error('start_date')
                    <p class="work-error" id="work-start-date-error">{{ $message }}</p>
                  @enderror
                </div>
                <div>
                  <label class="workspace-label" for="work-deadline-kind">Deadline type</label>
                  <select class="workspace-field" id="work-deadline-kind" name="deadline_kind" required
                    @error('deadline_kind') aria-invalid="true" aria-describedby="work-deadline-kind-error" @enderror>
                    @foreach ($deadlineTypes as $kind => $label)
                      <option value="{{ $kind }}" @selected($oldDeadline === $kind)>{{ $label }}</option>
                    @endforeach
                  </select>
                  @error('deadline_kind')
                    <p class="work-error" id="work-deadline-kind-error">{{ $message }}</p>
                  @enderror
                </div>
                @foreach ($dateFields as $name => [$label, $type])
                  <div data-work-deadline-control="{{ $name }}">
                    <label class="workspace-label" for="work-{{ $name }}">{{ $label }}</label>
                    <input class="workspace-field" id="work-{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ $dateValue($name) }}"
                      @error($name) aria-invalid="true" aria-describedby="work-{{ $name }}-error" @enderror>
                    @error($name)
                      <p class="work-error" id="work-{{ $name }}-error">{{ $message }}</p>
                    @enderror
                  </div>
                @endforeach
              </div>
              <noscript><p class="work-muted">For a date-only deadline, enter the due date. For a timed deadline, enter the due date and UTC time.</p></noscript>
              <p class="work-warning" role="status" aria-atomic="true" data-work-schedule-warning>@if (in_array($oldDeadline, ['date', 'time'], true) && $dateValue('due_date') !== '' && $dateValue('start_date') !== '' && $dateValue('due_date') < $dateValue('start_date'))The deadline is earlier than the start date.@endif</p>
            </div>
          </section>
        </div>

        <section class="workspace-panel work-stack work-ui-panel" aria-labelledby="work-task-workflow-heading">
          <div class="work-ui-panel-heading">
            <span class="work-ui-icon-tile">@include('admin.work.icon', ['icon' => 'board'])</span>
            <h2 id="work-task-workflow-heading">Workflow</h2>
          </div>
          <div class="work-ui-create-fields">
            <div>
              <label class="workspace-label" for="work-status">Status</label>
              <select class="workspace-field" id="work-status" name="status" required
                @error('status') aria-invalid="true" aria-describedby="work-status-error" @enderror>
                @foreach ($statuses as $status => $label)
                  <option value="{{ $status }}" @selected($oldStatus === $status)>{{ $label }}</option>
                @endforeach
              </select>
              @error('status')
                <p class="work-error" id="work-status-error">{{ $message }}</p>
              @enderror
            </div>
            <div>
              <label class="workspace-label" for="work-priority">Priority (optional)</label>
              <select class="workspace-field" id="work-priority" name="priority"
                @error('priority') aria-invalid="true" aria-describedby="work-priority-error" @enderror>
                @foreach ($priorities as $priority => $label)
                  <option value="{{ $priority }}" @selected($oldPriority === $priority)>{{ $label }}</option>
                @endforeach
              </select>
              @error('priority')
                <p class="work-error" id="work-priority-error">{{ $message }}</p>
              @enderror
            </div>
          </div>
          <div>
            <label class="workspace-label" for="work-assignee">Assignee (optional)</label>
            <select class="workspace-field" id="work-assignee" name="assignee_id"
              @error('assignee_id') aria-invalid="true" aria-describedby="work-assignee-error" @enderror>
              <option value="">Unassigned</option>
              @foreach ($assignees as $id => $name)
                <option value="{{ $id }}" @selected($oldAssignee === (string) $id)>{{ $name }}</option>
              @endforeach
            </select>
            @error('assignee_id')
              <p class="work-error" id="work-assignee-error">{{ $message }}</p>
            @enderror
            <p class="work-warning" role="status" aria-atomic="true" data-work-assignment-warning>@if (in_array($oldStatus, ['todo', 'in_progress'], true) && $oldAssignee === '')This active task is unassigned.@endif</p>
          </div>
          <div>
            <label class="workspace-label" for="work-reviewer">Reviewer (optional)</label>
            <select class="workspace-field" id="work-reviewer" name="reviewer_id"
              aria-describedby="work-reviewer-help{{ $errors->has('reviewer_id') ? ' work-reviewer-error' : '' }}"
              @error('reviewer_id') aria-invalid="true" @enderror>
              <option value="">No reviewer</option>
              @foreach ($reviewers as $id => $name)
                <option value="{{ $id }}" @selected(is_scalar($oldReviewer) && (string) $oldReviewer === (string) $id)>{{ $name }}</option>
              @endforeach
            </select>
            <p class="work-muted" id="work-reviewer-help">Selecting a reviewer requires approval before completion.</p>
            @error('reviewer_id')
              <p class="work-error" id="work-reviewer-error">{{ $message }}</p>
            @enderror
          </div>
          @if ($isSubtask && $canRequireSubtask)
            <div>
              <label class="workspace-label" for="work-subtask-required">Subtask requirement</label>
              <select class="workspace-field" id="work-subtask-required" name="is_required" required
                aria-describedby="work-subtask-required-help{{ $errors->has('is_required') ? ' work-subtask-required-error' : '' }}"
                @error('is_required') aria-invalid="true" @enderror>
                <option value="1" @selected(in_array($oldRequirement, [true, 1, '1'], true))>Required</option>
                <option value="0" @selected(in_array($oldRequirement, [false, 0, '0'], true))>Optional</option>
              </select>
              <p class="work-muted" id="work-subtask-required-help">Required subtasks must be completed before the parent task can be completed.</p>
              @error('is_required')
                <p class="work-error" id="work-subtask-required-error">{{ $message }}</p>
              @enderror
            </div>
          @elseif ($isSubtask)
            <div>
              <input type="hidden" name="is_required" value="0">
              <p>Optional subtask</p>
              <p class="work-muted">The parent task’s current status allows optional subtasks only.</p>
              @error('is_required')
                <p class="work-error" role="alert">{{ $message }}</p>
              @enderror
            </div>
          @endif
        </section>
      </div>

      <div class="workspace-panel work-actions work-ui-panel work-ui-create-actions">
        <a class="workspace-action" href="{{ $returnUrl }}">Cancel</a>
        <button class="workspace-action workspace-action--primary" type="submit">
          @include('admin.work.icon', ['icon' => 'plus']) {{ $isSubtask ? 'Create subtask' : 'Create task' }}
        </button>
      </div>
    </form>
  </div>
@endsection
