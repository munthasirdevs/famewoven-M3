@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Invoices unavailable')
@section('header_title', 'Invoices')

@include('invoices.styles')

@section('content')
  <div class="invoice-workspace">
    <section class="workspace-panel invoice-details" aria-labelledby="invoices-unavailable-title">
      <h2 id="invoices-unavailable-title">Invoices are temporarily unavailable</h2>
      <p class="invoice-muted">Invoice records could not be loaded. Try again in a moment.</p>
      <div class="invoice-actions">
        <a class="workspace-action" href="{{ route($portal->routeName('invoices.index')) }}">Retry loading invoices</a>
        <a class="invoice-link" href="{{ route($portal->homeRoute()) }}">Return to workspace</a>
      </div>
    </section>
  </div>
@endsection
