@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Invoice drafts')
@section('header_title', 'Invoice drafts')

@include('invoice-drafts.styles')

@section('content')
  <div class="draft-workspace" data-invoice-draft-list data-portal-session-private>
    <div class="draft-actions">
      <a class="draft-link" href="{{ route('admin.invoices.index') }}">Back to invoices</a>
      <form action="{{ route('admin.invoice-drafts.store') }}" method="POST" data-invoice-draft-create>
        @csrf
        <input type="hidden" name="creation_id" value="{{ $creationId }}">
        <button class="workspace-action workspace-action--primary" type="submit">New draft</button>
      </form>
    </div>

    <section class="workspace-panel draft-stack" aria-labelledby="invoice-draft-list-heading">
      <h2 id="invoice-draft-list-heading">Saved drafts</h2>
      @if ($drafts->isEmpty())
        @if ($drafts->total() > 0)
          <div class="workspace-empty">
            <p>This page has no drafts.</p>
            <a class="draft-link" href="{{ $drafts->url(1) }}">Return to the first page</a>
          </div>
        @else
          <p class="workspace-empty">No invoice drafts yet.</p>
        @endif
      @else
        <ul class="draft-list" role="list">
          @foreach ($drafts as $draft)
            @php
              $editedAt = \Carbon\CarbonImmutable::parse($draft->updated_at);
              $reference = substr($draft->id, 0, 8);
            @endphp
            <li class="draft-list-row">
              <div>
                <h3><a class="draft-link" href="{{ route('admin.invoice-drafts.edit', ['draft' => $draft->id]) }}">{{ $draft->customer_name === '' ? 'Untitled draft' : $draft->customer_name }} <span class="sr-only">Draft {{ $reference }}</span></a></h3>
                <p class="draft-muted">Draft {{ $reference }} · Revision {{ $draft->revision }} @if ($draft->currency !== '') · {{ $draft->currency }} @endif</p>
              </div>
              <p class="draft-muted">Last saved <time datetime="{{ $editedAt->toIso8601String() }}">{{ $editedAt->format('M j, Y H:i T') }}</time></p>
            </li>
          @endforeach
        </ul>
        @if ($drafts->hasPages())
          <nav class="draft-actions" aria-label="Draft pages">
            @if ($drafts->previousPageUrl())
              <a class="workspace-action" href="{{ $drafts->previousPageUrl() }}" rel="prev">Previous page</a>
            @endif
            <span class="draft-muted">Page {{ $drafts->currentPage() }} of {{ $drafts->lastPage() }}</span>
            @if ($drafts->nextPageUrl())
              <a class="workspace-action" href="{{ $drafts->nextPageUrl() }}" rel="next">Next page</a>
            @endif
          </nav>
        @endif
      @endif
    </section>
  </div>
@endsection
