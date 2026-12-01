@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Task details')
@section('header_title', 'Task details')

@include('admin.work.styles')

@section('content')
  <div class="work-page" data-work-task data-work-task-revision="{{ $task->revision }}" data-portal-session-private>
    <div class="work-actions">
      <a class="work-link" href="{{ route('admin.work.projects.show', ['project' => $project->id]) }}">Back to project</a>
      @if ($canEditSchedule)
        <a class="workspace-action" href="{{ route('admin.work.tasks.schedule.edit', ['task' => $task->id]) }}" data-work-schedule-edit>Edit schedule</a>
      @endif
    </div>
    @if (session()->has('workStatus'))
      <p class="workspace-panel" role="status" data-work-feedback>{{ session('workStatus') }}</p>
    @endif
    <section class="workspace-panel work-stack" aria-labelledby="work-task-details">
      <h2 id="work-task-details">{{ $task->title }}</h2>
      <dl class="work-facts">
        <div>
          <dt>Project</dt>
          <dd>{{ $project->title }}</dd>
        </div>
        @if (isset($parentTask))
          <div>
            <dt>Parent task</dt>
            <dd><a class="work-link" href="{{ route('admin.work.tasks.show', ['task' => $parentTask->id]) }}" data-work-task-parent>{{ $parentTask->title }}</a></dd>
          </div>
        @endif
        <div>
          <dt>Status</dt>
          <dd data-work-task-status>@include('admin.work.tasks.status')</dd>
        </div>
        <div>
          <dt>Priority</dt>
          <dd data-work-task-priority>@include('admin.work.tasks.priority')</dd>
        </div>
        <div>
          <dt>Assignee</dt>
          <dd data-work-task-assignee>{{ $task->assignee_name ?? 'Unassigned' }}</dd>
        </div>
        <div>
          <dt>Reviewer</dt>
          <dd data-work-task-reviewer>{{ $task->review_required ? ($task->reviewer_name ?? 'Unavailable') : 'No review required' }}</dd>
        </div>
        <div>
          <dt>Created by</dt>
          <dd>{{ $task->creator_name ?? 'Unavailable' }}</dd>
        </div>
        <div>
          <dt>Start date</dt>
          <dd data-work-task-start>
            @if ($task->start_date)
              <time datetime="{{ $task->start_date }}">{{ $task->start_date }}</time>
            @else
              None
            @endif
          </dd>
        </div>
        <div>
          <dt>Deadline</dt>
          <dd data-work-task-deadline>@include('admin.work.tasks.deadline')</dd>
        </div>
      </dl>
      @if ($task->status === 'blocked')
        <dl class="work-facts">
          <div>
            <dt>Blocker owner</dt>
            <dd data-work-task-blocker>{{ $task->blocker_name ?? 'Unavailable' }}</dd>
          </div>
          <div>
            <dt>Block reason</dt>
            <dd class="work-text" data-work-task-block-reason>{{ $task->block_reason ?? 'Unavailable' }}</dd>
          </div>
        </dl>
      @endif
      @if ($task->overdue)
        <p class="work-warning" data-work-overdue>Overdue</p>
      @endif
      @include('admin.work.tasks.dependency-waiting')
      @if ($task->schedule_warning)
        <p class="work-warning" data-work-schedule-warning>The deadline is earlier than the start date.</p>
      @endif
      @if ($task->unassigned_active)
        <p class="work-warning" data-work-assignment-warning>This active task is unassigned.</p>
      @endif
      @if (filled($task->description))
        <p class="work-text">{{ $task->description }}</p>
      @endif
    </section>

    @if ($canManageAssignment)
      @include('admin.work.tasks.assignment')
    @endif
    @if ($task->available_actions !== [])
      @include('admin.work.tasks.transition-actions')
    @endif
    @if ($canManageRecurrence)
      @include('admin.work.tasks.recurrence')
    @endif
    @include('admin.work.tasks.subtasks')
    @include('admin.work.tasks.checklist')
    @include('admin.work.tasks.dependencies')
    @include('admin.work.tasks.comments')
    @if ($canManageShares)
      @include('admin.work.tasks.shares')
    @endif
    @include('admin.work.tasks.history')
    @include('admin.work.tasks.activity')
  </div>
@endsection
