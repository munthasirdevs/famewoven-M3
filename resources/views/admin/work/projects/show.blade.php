@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Project details')
@section('header_title', 'Project details')

@include('admin.work.styles')
@push('styles')
  <link rel="stylesheet" href="{{ asset('css/work-dashboard.css') }}">
@endpush

@section('content')
  <div class="work-page work-ui" data-work-project data-portal-session-private>
    <header class="work-ui-hero work-ui-hero--project">
      <div class="work-ui-intro">
        @if ($projectState === 'archived')
          <a class="work-ui-back" href="{{ route('admin.work.index', ['project_state' => 'archived']) }}">Back to archived projects</a>
        @else
          <a class="work-ui-back" href="{{ route('admin.work.index') }}">Task Dashboard</a>
        @endif

        <div class="work-ui-project-title">
          <h2 id="work-project-details">{{ $project->title }}</h2>
          <span class="work-ui-badge" data-work-project-state="{{ $projectState }}">{{ ucfirst($projectState) }}</span>
        </div>

        <p class="work-ui-project-owner">
          @include('admin.work.icon', ['icon' => 'person'])
          <span>Owner {{ $project->owner_name ?? 'Unavailable' }}</span>
        </p>

        @if (filled($project->description))
          <p class="work-text work-ui-project-description">{{ $project->description }}</p>
        @endif
      </div>
      <div class="work-actions">
        <a class="workspace-action" href="{{ route('admin.work.tasks.index', ['view' => 'board', 'project' => $project->id]) }}">
          @include('admin.work.icon', ['icon' => 'board']) Open task board
        </a>
        @if ($canCreateTask)
          <a class="workspace-action workspace-action--primary" href="{{ route('admin.work.tasks.create', ['project' => $project->id]) }}">
            @include('admin.work.icon', ['icon' => 'plus']) New task
          </a>
        @endif
      </div>
    </header>

    <div class="work-ui-project-layout">
      <section class="workspace-panel work-stack work-ui-panel work-ui-project-progress" aria-labelledby="work-project-progress-heading" data-work-project-progress>
        <div class="work-ui-panel-heading">
          <span class="work-ui-icon-tile">@include('admin.work.icon', ['icon' => 'progress'])</span>
          <h2 id="work-project-progress-heading">Delivery progress</h2>
        </div>
        <div class="work-ui-progress">
          <div class="work-ui-progress-label">
            <p>{{ $taskProgress['done'] }} of {{ $taskProgress['total'] }} top-level tasks complete</p>
            @if ($taskProgress['total'] > 0)
              <strong>{{ (int) round($taskProgress['done'] / $taskProgress['total'] * 100) }}%</strong>
            @endif
          </div>
          @if ($taskProgress['total'] > 0)
            <progress value="{{ $taskProgress['done'] }}" max="{{ $taskProgress['total'] }}" aria-label="Top-level tasks complete"></progress>
          @endif
        </div>
        <p class="work-muted">Progress counts visible top-level tasks and excludes cancelled tasks.</p>
      </section>

      <section class="workspace-panel work-stack work-ui-panel work-ui-project-tasks" aria-labelledby="work-project-tasks">
        <div class="work-ui-panel-heading">
          <span class="work-ui-icon-tile">@include('admin.work.icon', ['icon' => 'list'])</span>
          <h2 id="work-project-tasks">Tasks</h2>
          <span class="work-ui-count">{{ $tasks->total() }}</span>
        </div>

        @if ($tasks->isNotEmpty())
          @include('admin.work.tasks.rows', ['entries' => $tasks, 'showProjectTitle' => false])
          @include('admin.work.pagination', ['pages' => $tasks, 'label' => 'Task pages'])
        @elseif ($tasks->total() > 0)
          <div class="workspace-empty">
            <p>This page has no tasks.</p>
            <a class="work-link" href="{{ $tasks->url(1) }}">Return to the first page</a>
          </div>
        @else
          <p class="workspace-empty">No tasks to show.</p>
        @endif
      </section>

      @if ($canCreateTask || $canManageProjectState)
        <div class="work-stack work-ui-project-settings">
          @if ($canCreateTask)
            @include('admin.work.projects.presence')
          @endif
          @if ($canManageProjectState)
            @include('admin.work.projects.lifecycle')
          @endif
        </div>
      @endif
    </div>
  </div>
@endsection
