@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Draft preview')
@section('header_title', 'Draft preview')

@include('invoice-drafts.styles')

@section('content')
  @php($previewPayment = old('payment_state', request()->query('payment_state')) === 'paid' ? ['payment_state' => 'paid'] : [])
  <div class="draft-workspace" data-invoice-draft-preview data-portal-session-private data-draft-revision="{{ $draft->revision }}"
    data-template-revision="{{ $template['revision'] }}">
    <x-billing-heading title="Draft preview"
      :detail="'Draft revision '.$draft->revision.($draft->document['invoice_number'] === '' ? ' · Unassigned until issued' : '')"
      :back-url="route('admin.invoice-drafts.edit', ['draft' => $draft->id, ...$previewPayment])" back-label="Back to editing" :preserve-payment="true" />

    @if ($errors->any())
      <div class="draft-validation" role="alert">
        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
      </div>
    @endif

    @if ($calculation !== null)
      @include('invoice-drafts.entry-options', ['entryType' => 'income', 'paymentForm' => 'preview-issue-form'])
    @endif

    @include('invoices.sheet', [
      'sheetMode' => 'draft',
      'document' => $draft->document,
      'invoiceNumber' => $draft->document['invoice_number'] === '' ? $suggestedInvoiceNumber : $draft->document['invoice_number'],
    ])

    @if ($calculation !== null)
      <form method="POST" id="preview-issue-form" action="{{ route('admin.invoice-drafts.issue', ['draft' => $draft->id]) }}" class="draft-actions">
        @csrf
        <input type="hidden" name="entry_origin" value="preview">
        <input type="hidden" name="issue_id" value="{{ \Illuminate\Support\Str::uuid()->toString() }}">
        <input type="hidden" name="draft_revision" value="{{ $draft->revision }}">
        <button type="submit" class="workspace-action workspace-action--primary">Create invoice</button>
      </form>
    @endif
  </div>
@endsection
