@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Task Dashboard')
@section('header_title', 'Task Dashboard')

@include('admin.work.styles')
@push('styles')
  <link rel="stylesheet" href="{{ asset('css/work-dashboard.css') }}">
@endpush

@section('content')
  <div class="work-page work-ui" data-work-index data-portal-session-private>
    @php($today = today())
    <header class="work-ui-hero work-ui-hero--dashboard">
      <div class="work-ui-intro">
        <time class="work-ui-date" datetime="{{ $today->toDateString() }}">{{ $today->format('l, F j') }}</time>
        <h2>Welcome, {{ \Illuminate\Support\Str::before(trim(auth()->user()->name), ' ') }}</h2>
        <p>Track projects, deadlines, and team workload.</p>
      </div>
      <div class="work-actions">
        @if (\App\Support\PageAccess::visible('admin.work.tasks.index'))<a class="workspace-action" href="{{ route('admin.work.tasks.index', ['view' => 'board']) }}">
          @include('admin.work.icon', ['icon' => 'board']) Open task board
        </a>@endif
        @if ($canCreateProject)
          @if (\App\Support\PageAccess::visible('admin.work.projects.create'))<a class="workspace-action workspace-action--primary" href="{{ route('admin.work.projects.create') }}">
            @include('admin.work.icon', ['icon' => 'plus']) New project
          </a>@endif
        @endif
      </div>
    </header>

    <div @class(['work-ui-dashboard-grid', 'work-ui-dashboard-grid--archived' => $showArchived])>
      <div class="work-stack">
        <section class="workspace-panel work-stack work-ui-panel" aria-labelledby="work-projects-heading">
          <div class="work-ui-panel-heading">
            <span class="work-ui-icon-tile">@include('admin.work.icon', ['icon' => 'projects'])</span>
            <h2 id="work-projects-heading">{{ $showArchived ? 'Archived projects' : 'Projects' }}</h2>
            <span class="work-ui-count">{{ $projects->total() }}</span>
          </div>
          <nav class="work-ui-tabs" aria-label="Project views">
            @if (\App\Support\PageAccess::visible('admin.work.index'))<a href="{{ route('admin.work.index') }}" data-work-project-state-link="current"
              @unless ($showArchived) aria-current="page" @endunless>Current</a>@endif
            @if (\App\Support\PageAccess::visible('admin.work.index'))<a href="{{ route('admin.work.index', ['project_state' => 'archived']) }}" data-work-project-state-link="archived"
              @if ($showArchived) aria-current="page" @endif>Archived</a>@endif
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
            <ul class="work-list work-ui-list" role="list">
              @foreach ($projects as $project)
                @php($listedState = \App\Support\WorkProjectLifecycle::state($project))
                <li>
                  @if (\App\Support\PageAccess::visible('admin.work.projects.show'))<a class="work-ui-list-item work-ui-project" href="{{ route('admin.work.projects.show', ['project' => $project->id]) }}">
                    <span class="work-ui-icon-tile">@include('admin.work.icon', ['icon' => 'projects'])</span>
                    <span><strong>{{ $project->title }}</strong><small>Owner {{ $project->owner_name ?? 'Unavailable' }}</small></span>
                    <span class="work-ui-badge" data-work-project-state="{{ $listedState }}">{{ ucfirst($listedState) }}</span>
                    @include('admin.work.icon', ['icon' => 'arrow'])
                  </a>@endif
                </li>
              @endforeach
            </ul>
            @include('admin.work.pagination', ['pages' => $projects, 'label' => 'Project pages'])
          @endif
        </section>
        @include('admin.work.dashboard-shortcuts')
      </div>
      @unless ($showArchived)
        @include('admin.work.overview')
      @endunless
    </div>

    <div class="work-actions work-ui-footer">
      @if (\App\Support\PageAccess::visible('admin.work.tasks.index'))<a class="work-link" href="{{ route('admin.work.tasks.index') }}">Browse all tasks</a>@endif
      @if (\App\Support\PageAccess::visible('admin.work.presence.settings'))<a class="work-link" href="{{ route('admin.work.presence.settings') }}" data-work-presence-settings-link>Availability settings</a>@endif
    </div>
  </div>
@endsection
