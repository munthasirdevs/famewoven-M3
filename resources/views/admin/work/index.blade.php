@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Work')
@section('header_title', 'Work')

@include('admin.work.styles')

@section('content')
  <div class="work-page" data-work-index data-portal-session-private>
    @include('admin.work.overview')
    <section class="workspace-panel work-stack" aria-labelledby="work-projects-heading">
      <div class="work-actions">
        <h2 id="work-projects-heading">Projects</h2>
        <a class="workspace-action" href="{{ route('admin.work.tasks.index') }}">Browse tasks</a>
        <a class="workspace-action" href="{{ route('admin.work.notifications.index') }}" data-work-notifications-link>Work notifications</a>
        <a class="workspace-action" href="{{ route('admin.work.presence.settings') }}" data-work-presence-settings-link>Availability settings</a>
        @if ($canCreateProject)
          <a class="workspace-action workspace-action--primary" href="{{ route('admin.work.projects.create') }}">New project</a>
        @endif
      </div>
      @if ($projects->isEmpty())
        @if ($projects->total() > 0)
          <div class="workspace-empty">
            <p>This page has no projects.</p>
            <a class="work-link" href="{{ $projects->url(1) }}">Return to the first page</a>
          </div>
        @else
          <p class="workspace-empty">No projects to show.</p>
        @endif
      @else
        <ul class="work-list" role="list">
          @foreach ($projects as $project)
            <li class="work-row">
              <h3><a class="work-link" href="{{ route('admin.work.projects.show', ['project' => $project->id]) }}">{{ $project->title }}</a></h3>
              <p class="work-muted">Owner {{ $project->owner_name ?? 'Unavailable' }}</p>
            </li>
          @endforeach
        </ul>
        @include('admin.work.pagination', ['pages' => $projects, 'label' => 'Project pages'])
      @endif
    </section>
  </div>
@endsection
