@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Tasks')
@section('header_title', 'Tasks')

@include('admin.work.styles')

@php
  $views = ['list' => 'List', 'board' => 'Board', 'calendar' => 'Calendar', 'mine' => 'My work'];
  $filterNames = ['project', 'assignee', 'status', 'priority', 'overdue', 'due_from', 'due_to'];
  $hasFilters = array_intersect_key($taskFilters, array_fill_keys($filterNames, true)) !== [];
  $viewBase = ['view' => $taskView] + ($calendarMonth ? ['month' => $calendarMonth] : []);
@endphp

@section('content')
  <div class="work-page" data-work-task-index data-work-view="{{ $taskView }}" data-portal-session-private>
    <div class="work-actions">
      <a class="work-link" href="{{ route('admin.work.index') }}">Back to projects</a>
      <a class="work-link" href="{{ route('admin.work.notifications.index') }}" data-work-notifications-link>Work notifications</a>
    </div>

    <nav aria-label="Task views" data-work-views>
      <ul class="work-actions work-list work-view-links" role="list">
        @foreach ($views as $view => $label)
          @php
            $parameters = array_replace($taskFilters, ['view' => $view]);
            if ($view !== 'calendar') unset($parameters['month']);
            if ($view === 'mine') unset($parameters['assignee']);
          @endphp
          <li>
            <a class="workspace-action" href="{{ route('admin.work.tasks.index', $parameters) }}"
              @if ($taskView === $view) aria-current="page" @endif>{{ $label }}</a>
          </li>
        @endforeach
      </ul>
    </nav>

    @if (session()->has('workStatus'))
      <p class="workspace-panel" role="status" data-work-feedback>{{ session('workStatus') }}</p>
    @endif

    @include('admin.work.tasks.filters')

    @if ($taskView === 'calendar')
      @include('admin.work.tasks.calendar-navigation')
    @endif

    <section class="workspace-panel work-stack" aria-labelledby="work-task-results-heading" data-work-task-results>
      <h2 id="work-task-results-heading">{{ $taskView === 'mine' ? 'Tasks assigned to me' : 'Tasks' }}</h2>
      @if ($tasks->isEmpty())
        @if ($tasks->total() > 0)
          <div class="workspace-empty">
            <p>This page has no tasks.</p>
            <a class="work-link" href="{{ $tasks->url(1) }}">Return to the first page</a>
          </div>
        @elseif ($hasFilters)
          <div class="workspace-empty">
            <p>No tasks match these filters.</p>
            <a class="work-link" href="{{ route('admin.work.tasks.index', $viewBase) }}">Clear filters</a>
          </div>
        @elseif ($taskView === 'calendar')
          <p class="workspace-empty">No deadlines this month.</p>
        @elseif ($taskView === 'mine')
          <p class="workspace-empty">No tasks are assigned to you.</p>
        @else
          <p class="workspace-empty">No tasks to show.</p>
        @endif
      @else
        <p class="work-muted">Showing {{ $tasks->firstItem() }}–{{ $tasks->lastItem() }} of {{ $tasks->total() }}.</p>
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
