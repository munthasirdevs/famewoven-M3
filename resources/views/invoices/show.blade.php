@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Invoice')
@section('header_title', 'Invoice details')

@include('invoices.styles')

@section('content')
  <div class="invoice-workspace" data-invoice-detail>
    <div>
      <a class="workspace-action" href="{{ route($portal->routeName('invoices.index')) }}">Back to invoices</a>
    </div>

    <section class="workspace-panel invoice-details" aria-labelledby="invoice-detail-heading">
      <h2 class="invoice-number" id="invoice-detail-heading">{{ $invoice->invoice_number }}</h2>
      @include('invoices.facts')

      @if ($invoice->outstanding === null && ! in_array($invoice->document_state, ['draft', 'voided'], true))
        <p class="invoice-muted">The outstanding amount cannot be confirmed from the current invoice record.</p>
      @endif
    </section>
  </div>
@endsection
