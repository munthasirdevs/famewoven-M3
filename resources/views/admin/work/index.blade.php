@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Work')
@section('header_title', 'Work')

@include('admin.work.styles')

@section('content')
  <div class="work-page" data-work-index data-portal-session-private>
    @unless ($showArchived)
      @include('admin.work.overview')
    @endunless
    <section class="workspace-panel work-stack" aria-labelledby="work-projects-heading">
      <div class="work-actions">
        <h2 id="work-projects-heading">{{ $showArchived ? 'Archived projects' : 'Projects' }}</h2>
        <a class="workspace-action" href="{{ route('admin.work.tasks.index') }}">Browse tasks</a>
        <a class="workspace-action" href="{{ route('admin.work.notifications.index') }}" data-work-notifications-link>Work notifications</a>
        <a class="workspace-action" href="{{ route('admin.work.presence.settings') }}" data-work-presence-settings-link>Availability settings</a>
        @if ($canCreateProject)
          <a class="workspace-action workspace-action--primary" href="{{ route('admin.work.projects.create') }}">New project</a>
        @endif
      </div>
      <nav class="work-actions work-view-links" aria-label="Project views">
        <a class="workspace-action" href="{{ route('admin.work.index') }}" data-work-project-state-link="current"
          @unless ($showArchived) aria-current="page" @endunless>Current projects</a>
        <a class="workspace-action" href="{{ route('admin.work.index', ['project_state' => 'archived']) }}" data-work-project-state-link="archived"
          @if ($showArchived) aria-current="page" @endif>Archived projects</a>
      </nav>
      @if ($projects->isEmpty())
        @if ($projects->total() > 0)
          <div class="workspace-empty">
            <p>{{ $showArchived ? 'This page has no archived projects.' : 'This page has no projects.' }}</p>
            <a class="work-link" href="{{ $projects->url(1) }}">Return to the first page</a>
          </div>
        @else
          <p class="workspace-empty">{{ $showArchived ? 'No archived projects to show.' : 'No projects to show.' }}</p>
        @endif
      @else
        <ul class="work-list" role="list">
          @foreach ($projects as $project)
            @php
              $listedState = \App\Support\WorkProjectLifecycle::state($project);
            @endphp
            <li class="work-row">
              <h3><a class="work-link" href="{{ route('admin.work.projects.show', ['project' => $project->id]) }}">{{ $project->title }}</a></h3>
              <div>
                <p data-work-project-state="{{ $listedState }}">{{ ucfirst($listedState) }}</p>
                <p class="work-muted">Owner {{ $project->owner_name ?? 'Unavailable' }}</p>
              </div>
            </li>
          @endforeach
        </ul>
        @include('admin.work.pagination', ['pages' => $projects, 'label' => 'Project pages'])
      @endif
    </section>
  </div>
@endsection
