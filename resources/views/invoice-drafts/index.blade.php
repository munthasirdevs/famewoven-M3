@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Invoice drafts')
@section('header_title', 'Invoice drafts')

@include('invoice-drafts.styles')

@section('content')
  <div class="draft-workspace finance-billing" data-invoice-draft-list data-portal-session-private>
    <x-billing-heading title="Invoice drafts" :back-url="route('admin.invoices.index')" back-label="Invoices">
      <div class="billing-heading-actions">
        @can('manage-invoice-templates')
          <a class="workspace-action" href="{{ route('admin.invoice-templates.index') }}">Templates</a>
        @endcan
        <a class="workspace-action workspace-action--primary" href="{{ route('admin.invoices.create') }}">New entry</a>
      </div>
    </x-billing-heading>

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
