@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Shared work')
@section('header_title', 'Shared work')

@include('admin.work.styles')

@section('content')
  <div class="work-page" data-client-work data-portal-session-private>
    <div class="work-actions">
      <a class="work-link" href="{{ route($portal->homeRoute()) }}">Back to workspace home</a>
    </div>
    <section class="workspace-panel work-stack" aria-labelledby="client-shared-work-heading">
      <h2 id="client-shared-work-heading">Shared tasks</h2>
      @if ($sharedTasks->isEmpty())
        <div class="workspace-empty">
          @if ($sharedTasks->total() > 0)
            <p>This page has no shared tasks.</p>
            <a class="work-link" href="{{ $sharedTasks->url(1) }}">Return to the first page</a>
          @else
            <p>No shared tasks yet.</p>
          @endif
        </div>
      @else
        <ul class="work-list" role="list">
          @foreach ($sharedTasks as $sharedTask)
            <li class="work-row" data-client-work-row>
              <h3><a class="work-link work-text" href="{{ route('portal.client.work.tasks.show', ['task' => $sharedTask->task_id]) }}">{{ $sharedTask->client_title }}</a></h3>
              <dl class="work-facts">
                <div>
                  <dt>Status</dt>
                  <dd>@include('admin.work.tasks.status', ['task' => $sharedTask])</dd>
                </div>
              </dl>
            </li>
          @endforeach
        </ul>
        @include('admin.work.pagination', ['pages' => $sharedTasks, 'label' => 'Shared task pages'])
      @endif
    </section>
  </div>
@endsection
