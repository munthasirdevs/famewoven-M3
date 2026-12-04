@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Task Manager')
@section('header_title', 'Task Manager')

@include('admin.work.styles')
@push('styles')
  <link rel="stylesheet" href="{{ asset('css/work-dashboard.css') }}">
  <link rel="stylesheet" href="{{ asset('css/work-task-manager.css') }}">
@endpush

@php
  $views = ['list' => ['List', 'list'], 'board' => ['Board', 'board'], 'calendar' => ['Calendar', 'calendar'], 'mine' => ['My work', 'person']];
  $filterNames = ['project', 'assignee', 'status', 'priority', 'overdue', 'due_from', 'due_to'];
  $filterCount = count(array_intersect_key($taskFilters, array_fill_keys($filterNames, true)));
  $hasFilters = $filterCount > 0;
  $viewBase = ['view' => $taskView] + ($calendarMonth ? ['month' => $calendarMonth] : []);
  $projectTitle = $projects[$taskFilters['project'] ?? ''] ?? null;
@endphp

@section('content')
  <div class="work-page work-ui work-ui-manager" data-work-task-index data-work-view="{{ $taskView }}" data-portal-session-private>
    <header class="work-ui-hero work-ui-hero--manager">
      <div class="work-ui-intro">
        <a class="work-ui-back" href="{{ route('admin.work.index') }}">Task Dashboard</a>
        <h2>{{ $projectTitle ?? 'All tasks' }}</h2>
        <p>{{ $tasks->total() }} {{ \Illuminate\Support\Str::plural('task', $tasks->total()) }}{{ $hasFilters ? ' matching filters' : '' }}</p>
      </div>
      <a class="workspace-action" href="{{ route('admin.work.notifications.index') }}" data-work-notifications-link>
        @include('admin.work.icon', ['icon' => 'bell']) Work notifications
      </a>
    </header>

    <div class="work-ui-toolbar">
      <nav class="work-ui-tabs" aria-label="Task views" data-work-views>
        @foreach ($views as $view => [$label, $icon])
          @php
            $parameters = array_replace($taskFilters, ['view' => $view]);
            if ($view !== 'calendar') unset($parameters['month']);
            if ($view === 'mine') unset($parameters['assignee']);
          @endphp
          <a href="{{ route('admin.work.tasks.index', $parameters) }}" @if ($taskView === $view) aria-current="page" @endif>
            @include('admin.work.icon', ['icon' => $icon]) {{ $label }}
          </a>
        @endforeach
      </nav>

      <details class="work-ui-filters" @if ($errors->any()) open @endif>
        <summary class="workspace-action">
          @include('admin.work.icon', ['icon' => 'filter']) Filters
          @if ($filterCount > 0)
            <span class="work-ui-count" aria-label="{{ $filterCount }} active filters">{{ $filterCount }}</span>
          @endif
          @include('admin.work.icon', ['icon' => 'chevron'])
        </summary>
        @include('admin.work.tasks.filters')
      </details>
    </div>

    @if ($taskView === 'calendar')
      @include('admin.work.tasks.calendar-navigation')
    @endif

    <section class="work-stack work-ui-results" aria-labelledby="work-task-results-heading" data-work-task-results>
      <div class="work-ui-results-heading">
        <h2 id="work-task-results-heading">{{ ['board' => 'Task board', 'calendar' => 'Scheduled tasks', 'mine' => 'Tasks assigned to me'][$taskView] ?? 'Task list' }}</h2>
        @if ($tasks->isNotEmpty())
          <p class="work-muted">Showing {{ $tasks->firstItem() }}–{{ $tasks->lastItem() }} of {{ $tasks->total() }}</p>
        @endif
      </div>

      @if ($tasks->isEmpty())
        <div class="workspace-panel work-ui-panel">
          @if ($tasks->total() > 0)
            <p class="workspace-empty">This page has no tasks.</p>
            <a class="work-link" href="{{ $tasks->url(1) }}">Return to the first page</a>
          @elseif ($hasFilters)
            <p class="workspace-empty">No tasks match these filters.</p>
            <a class="work-link" href="{{ route('admin.work.tasks.index', $viewBase) }}">Clear filters</a>
          @elseif ($taskView === 'calendar')
            <p class="workspace-empty">No deadlines this month.</p>
          @elseif ($taskView === 'mine')
            <p class="workspace-empty">No tasks are assigned to you.</p>
          @else
            <p class="workspace-empty">No tasks to show.</p>
          @endif
        </div>
      @endif

      @if ($taskView === 'board')
        @include('admin.work.tasks.board')
      @elseif ($taskView === 'calendar' && $tasks->isNotEmpty())
        @include('admin.work.tasks.calendar')
      @elseif ($tasks->isNotEmpty())
        @include('admin.work.tasks.rows', ['entries' => $tasks])
      @endif

      @unless ($tasks->isEmpty())
        @include('admin.work.pagination', ['pages' => $tasks, 'label' => 'Task pages'])
      @endunless
    </section>
  </div>
@endsection
