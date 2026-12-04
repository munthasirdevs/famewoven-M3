@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Invoices')
@section('header_title', 'Invoices')

@include('invoices.styles')

@php($invoiceIndexUrl = route($portal->routeName('invoices.index')))

@section('content')
  @if ($invoiceEditor !== null)
    @include('invoice-drafts.editor', $invoiceEditor)
  @endif
  <div class="invoice-workspace" data-invoice-register>
    @if ($invoiceAudience === 'staff')
      @canany(['manage-invoice-templates', 'manage-invoice-drafts'])
        <div class="invoice-actions">
          @can('manage-invoice-drafts')
            @if ($invoiceEditor === null)
              <a class="workspace-action workspace-action--primary" href="{{ $invoiceIndexUrl }}">New invoice</a>
            @endif
            <a class="workspace-action" href="{{ route('admin.invoice-drafts.index') }}">Invoice drafts</a>
          @endcan
          @can('manage-invoice-templates')
            <a class="workspace-action" href="{{ route('admin.invoice-templates.index') }}">Invoice templates</a>
          @endcan
        </div>
      @endcanany
    @endif

    @if (count($currencyTotals) > 0)
      <section class="workspace-panel invoice-register" aria-labelledby="invoice-totals-heading">
        <div>
          <h2 id="invoice-totals-heading">Totals by currency</h2>
          <p class="invoice-muted">Includes matching issued invoices with a recorded currency across all pages.</p>
        </div>
        <ul class="invoice-totals invoice-totals-list" role="list">
          @foreach ($currencyTotals as $currency => $totals)
            <li class="invoice-summary" data-invoice-currency="{{ $currency }}">
              <h3>{{ $currency }}</h3>
              <dl class="invoice-facts">
                <div>
                  <dt>Issued total</dt>
                  <dd class="invoice-money">{{ $totals['issued_total'] ?? 'Unknown' }}</dd>
                </div>
                <div>
                  <dt>Outstanding</dt>
                  <dd class="invoice-money">{{ $totals['outstanding'] ?? 'Unknown' }}</dd>
                </div>
              </dl>
              @if ($totals['unverified_count'] > 0)
                <p class="invoice-muted">Payment verification needed for {{ $totals['unverified_count'] }} {{ \Illuminate\Support\Str::plural('invoice', $totals['unverified_count']) }}.</p>
              @endif
            </li>
          @endforeach
        </ul>
      </section>
    @endif

    <section class="workspace-panel invoice-register" aria-labelledby="invoice-results-heading" data-invoice-list>
      <h2 id="invoice-results-heading">Invoice list</h2>
      @if ($invoices->isEmpty())
        <div class="workspace-empty">
          @if ($invoices->total() > 0)
            <p>This page has no invoices.</p>
            <a class="invoice-link" href="{{ $invoices->url(1) }}">Return to the first page</a>
          @elseif ($invoiceFilters !== [])
            <p>No matching invoices.</p>
            <a class="invoice-link" href="{{ $invoiceIndexUrl }}">View all invoices</a>
          @else
            <p>No invoices yet.</p>
          @endif
        </div>
      @else
        <p class="invoice-muted">Showing {{ $invoices->firstItem() }}–{{ $invoices->lastItem() }} of {{ $invoices->total() }}.</p>
        <ul class="invoice-list" role="list">
          @foreach ($invoices as $invoice)
            <li class="invoice-list-item">
              <h3>
                <a class="invoice-link" href="{{ route($portal->routeName('invoices.show'), $invoice->id) }}">{{ $invoice->invoice_number }}</a>
              </h3>
              @include('invoices.facts', ['invoice' => $invoice])
            </li>
          @endforeach
        </ul>

        @if ($invoices->hasPages())
          <nav class="invoice-actions" aria-label="Invoice pages">
            @if ($invoices->previousPageUrl())
              <a class="workspace-action" href="{{ $invoices->previousPageUrl() }}" rel="prev">Previous page</a>
            @endif
            <span class="invoice-muted">Page {{ $invoices->currentPage() }} of {{ $invoices->lastPage() }}</span>
            @if ($invoices->nextPageUrl())
              <a class="workspace-action" href="{{ $invoices->nextPageUrl() }}" rel="next">Next page</a>
            @endif
          </nav>
        @endif
      @endif
    </section>
  </div>
@endsection
