@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Project details')
@section('header_title', 'Project details')

@include('admin.work.styles')

@section('content')
  <div class="work-page" data-work-project data-portal-session-private>
    <div class="work-actions">
      @if ($projectState === 'archived')
        <a class="work-link" href="{{ route('admin.work.index', ['project_state' => 'archived']) }}">Back to archived projects</a>
      @else
        <a class="work-link" href="{{ route('admin.work.index') }}">Back to projects</a>
      @endif
    </div>
    @if (session()->has('workStatus'))
      <p class="workspace-panel" role="status" data-work-feedback>{{ session('workStatus') }}</p>
    @endif
    <section class="workspace-panel work-stack" aria-labelledby="work-project-details">
      <h2 id="work-project-details">{{ $project->title }}</h2>
      <dl class="work-facts">
        <div>
          <dt>Owner</dt>
          <dd>{{ $project->owner_name ?? 'Unavailable' }}</dd>
        </div>
        <div>
          <dt>Project status</dt>
          <dd data-work-project-state="{{ $projectState }}">{{ ucfirst($projectState) }}</dd>
        </div>
      </dl>
      @if (filled($project->description))
        <p class="work-text">{{ $project->description }}</p>
      @endif
    </section>

    @if ($canCreateTask)
      @include('admin.work.projects.presence')
    @endif

    <section class="workspace-panel work-stack" aria-labelledby="work-project-tasks">
      <div class="work-actions">
        <h2 id="work-project-tasks">Tasks</h2>
        @if ($canCreateTask)
          <a class="workspace-action workspace-action--primary" href="{{ route('admin.work.tasks.create', ['project' => $project->id]) }}">New task</a>
        @endif
      </div>
      <div data-work-project-progress>
        <p>{{ $taskProgress['done'] }} of {{ $taskProgress['total'] }} top-level tasks complete</p>
        <p class="work-muted">Progress counts visible top-level tasks and excludes cancelled tasks.</p>
      </div>
      @if ($tasks->isEmpty())
        @if ($tasks->total() > 0)
          <div class="workspace-empty">
            <p>This page has no tasks.</p>
            <a class="work-link" href="{{ $tasks->url(1) }}">Return to the first page</a>
          </div>
        @else
          <p class="workspace-empty">No tasks to show.</p>
        @endif
      @else
        <ul class="work-list" role="list">
          @foreach ($tasks as $task)
            <li class="work-row">
              <h3><a class="work-link" href="{{ route('admin.work.tasks.show', ['task' => $task->id]) }}">{{ $task->title }}</a></h3>
              <div>
                <dl class="work-facts">
                  <div>
                    <dt>Status</dt>
                    <dd>@include('admin.work.tasks.status')</dd>
                  </div>
                  <div>
                    <dt>Priority</dt>
                    <dd>@include('admin.work.tasks.priority')</dd>
                  </div>
                  <div>
                    <dt>Assignee</dt>
                    <dd>{{ $task->assignee_name ?? 'Unassigned' }}</dd>
                  </div>
                  <div>
                    <dt>Deadline</dt>
                    <dd>@include('admin.work.tasks.deadline')</dd>
                  </div>
                </dl>
                @if ($task->overdue)
                  <p class="work-warning" data-work-overdue>Overdue</p>
                @endif
                @include('admin.work.tasks.dependency-waiting')
                @if ($task->unassigned_active)
                  <p class="work-warning">This active task is unassigned.</p>
                @endif
              </div>
            </li>
          @endforeach
        </ul>
        @include('admin.work.pagination', ['pages' => $tasks, 'label' => 'Task pages'])
      @endif
    </section>
    @if ($canManageProjectState)
      @include('admin.work.projects.lifecycle')
    @endif
  </div>
@endsection
