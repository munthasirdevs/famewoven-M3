@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Task details')
@section('header_title', 'Task details')

@include('admin.work.styles')

@section('content')
  <div class="work-page" data-work-task data-portal-session-private>
    <div class="work-actions">
      <a class="work-link" href="{{ route('admin.work.projects.show', ['project' => $project->id]) }}">Back to project</a>
    </div>
    <section class="workspace-panel work-stack" aria-labelledby="work-task-details">
      <h2 id="work-task-details">{{ $task->title }}</h2>
      <dl class="work-facts">
        <div>
          <dt>Project</dt>
          <dd>{{ $project->title }}</dd>
        </div>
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
          <dd>{{ $task->assignee_name ?? 'Unassigned' }}</dd>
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
      @if ($task->overdue)
        <p class="work-warning" data-work-overdue>Overdue</p>
      @endif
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
  </div>
@endsection
