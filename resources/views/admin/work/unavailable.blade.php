@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Work unavailable')
@section('header_title', 'Work')

@include('admin.work.styles')

@section('content')
  <div class="work-page">
    <section class="workspace-panel work-stack" aria-labelledby="work-unavailable-heading">
      <h2 id="work-unavailable-heading">Work is temporarily unavailable</h2>
      <p>Try loading your projects again in a moment.</p>
      <div class="work-actions">
        <a class="workspace-action" href="{{ route('admin.work.index') }}">Return to projects</a>
      </div>
    </section>
  </div>
@endsection
