@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'New project')
@section('header_title', 'New project')

@include('admin.work.styles')

@section('content')
  <div class="work-page" data-portal-session-private>
    <div class="work-actions">
      <a class="work-link" href="{{ route('admin.work.index') }}">Back to projects</a>
    </div>
    <form class="workspace-panel work-stack" method="POST" action="{{ route('admin.work.projects.store') }}"
      aria-labelledby="work-project-form-heading" data-work-project-form>
      @csrf
      <input type="hidden" name="submission_id" value="{{ $submissionId }}">
      <div>
        <h2 id="work-project-form-heading">Project details</h2>
        <p class="work-muted">You will own this project.</p>
      </div>
      @include('admin.work.fields')
      <div class="work-actions">
        <button class="workspace-action workspace-action--primary" type="submit">Create project</button>
      </div>
    </form>
  </div>
@endsection
