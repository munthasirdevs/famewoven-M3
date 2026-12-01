@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Preview '.$template['name'])
@section('header_title', 'Preview '.$template['name'])

@include('invoice-templates.styles')

@section('content')
  <div class="template-workspace" data-portal-session-private>
    <div class="template-actions">
      <a class="template-link" href="{{ route('admin.invoice-templates.edit', ['layout' => $template['layout'], 'preview' => $preview]) }}">Back to editing</a>
      <p class="template-muted">{{ $baseRevision === 0 ? 'Preview based on the default layout' : 'Preview based on revision '.$baseRevision }}</p>
    </div>

    @include('invoice-templates.sample')

    @if ($publicationConflict)
      <section class="workspace-panel template-stack" aria-labelledby="template-conflict-heading">
        <h2 id="template-conflict-heading">A newer revision is published</h2>
        <p>Go back to editing and preview your settings again before publishing.</p>
        <div class="template-actions">
          <a class="workspace-action" href="{{ route('admin.invoice-templates.edit', ['layout' => $template['layout'], 'preview' => $preview]) }}">Review your settings</a>
        </div>
      </section>
    @else
      <section class="workspace-panel template-stack" aria-labelledby="template-publish-heading">
        <h2 id="template-publish-heading">Publish this design</h2>
        <p>Publishing makes the previewed design the current revision of {{ $template['name'] }}.</p>
        <form class="template-actions" method="POST" action="{{ route('admin.invoice-templates.publish', ['layout' => $template['layout'], 'preview' => $preview]) }}" data-invoice-template-publish>
          @csrf
          <button class="workspace-action workspace-action--primary" type="submit">Publish revision</button>
        </form>
      </section>
    @endif
  </div>
@endsection
