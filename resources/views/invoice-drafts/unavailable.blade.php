@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Invoice drafts unavailable')
@section('header_title', 'Invoice drafts')

@include('invoice-drafts.styles')

@section('content')
  <div class="draft-workspace">
    <section class="workspace-panel draft-stack" aria-labelledby="draft-unavailable-heading">
      <h2 id="draft-unavailable-heading">Invoice drafts are temporarily unavailable</h2>
      <p class="draft-muted">Try loading invoice drafts again in a moment.</p>
      <div class="draft-actions">
        <a class="workspace-action" href="{{ route('admin.invoice-drafts.index') }}">Retry loading drafts</a>
        <a class="draft-link" href="{{ route('admin.invoices.index') }}">Back to invoices</a>
      </div>
    </section>
  </div>
@endsection
