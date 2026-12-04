@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Draft preview')
@section('header_title', 'Draft preview')

@include('invoice-drafts.styles')

@section('content')
  <div class="draft-workspace" data-invoice-draft-preview data-portal-session-private data-draft-revision="{{ $draft->revision }}"
    data-template-revision="{{ $template['revision'] }}">
    <div class="draft-actions">
      <a class="draft-link" href="{{ route('admin.invoice-drafts.edit', ['draft' => $draft->id]) }}">Back to editing</a>
      <span class="draft-muted">Draft revision {{ $draft->revision }}</span>
      @if ($draft->document['invoice_number'] === '')
        <span class="draft-muted">Unassigned until issued</span>
      @endif
    </div>

    @include('invoices.sheet', [
      'sheetMode' => 'draft',
      'document' => $draft->document,
      'invoiceNumber' => $draft->document['invoice_number'] === '' ? $suggestedInvoiceNumber : $draft->document['invoice_number'],
    ])

    @if ($calculation !== null)
      <form method="POST" action="{{ route('admin.invoice-drafts.issue', ['draft' => $draft->id]) }}" class="draft-actions">
        @csrf
        <input type="hidden" name="issue_id" value="{{ \Illuminate\Support\Str::uuid()->toString() }}">
        <input type="hidden" name="draft_revision" value="{{ $draft->revision }}">
        <button type="submit" class="workspace-action workspace-action--primary">Create invoice</button>
      </form>
    @endif
  </div>
@endsection
