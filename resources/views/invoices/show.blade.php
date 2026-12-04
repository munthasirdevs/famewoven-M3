@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Invoice')
@section('header_title', 'Invoice details')

@include('invoices.styles')

@section('content')
  <div class="invoice-workspace {{ $invoiceAudience === 'staff' ? 'finance-billing' : '' }}" data-invoice-detail>
    @if ($invoiceAudience === 'staff')
      <x-billing-heading :title="$invoice->invoice_number" :back-url="route('admin.invoices.index')" back-label="Invoice register" />
    @endif
    <div class="invoice-actions">
      @if ($invoiceAudience !== 'staff')
        <a class="workspace-action" href="{{ route($portal->routeName('invoices.index')) }}">Back to invoices</a>
      @endif
      @if ($invoice->document_state === 'issued')
        @if (($invoice->pdf_status ?? 'pending') === 'ready')
          <a class="workspace-action" href="{{ route($portal->routeName('invoices.pdf'), $invoice->id) }}">Download PDF</a>
        @elseif ($invoiceAudience === 'staff')
          <form method="POST" action="{{ route('admin.invoices.pdf.retry', $invoice->id) }}">
            @csrf
            <button type="submit" class="workspace-action">Retry PDF generation ({{ $invoice->pdf_status }})</button>
          </form>
        @endif
      @endif
    </div>

    @include('invoices.sheet', [
      'sheetMode' => 'issued',
      'document' => $invoiceDocument,
      'seller' => $invoiceDocument,
      'invoiceNumber' => $invoiceDocument['invoice_number'],
      'calculation' => $invoiceDocument,
    ])

    <section class="workspace-panel invoice-details" aria-labelledby="invoice-detail-heading">
      <h2 class="invoice-number" id="invoice-detail-heading">{{ $invoiceAudience === 'staff' ? 'Invoice details' : $invoice->invoice_number }}</h2>
      @include('invoices.facts')

      @if ($invoice->outstanding === null && ! in_array($invoice->document_state, ['draft', 'voided'], true))
        <p class="invoice-muted">The outstanding amount cannot be confirmed from the current invoice record.</p>
      @endif
      @if (($invoice->overpayment_credit ?? '0.00') > 0)
        <p class="invoice-muted">Customer overpayment credit held separately: {{ $invoice->overpayment_credit }} {{ $invoice->currency }}</p>
      @endif
    </section>

    @if (isset($payments) && $payments->isNotEmpty())
      <section class="workspace-panel invoice-details" aria-labelledby="invoice-payments-heading">
        <h3 id="invoice-payments-heading">Payment receipts</h3>
        <ul class="invoice-list invoice-payment-list">
          @foreach ($payments as $p)
            <li class="invoice-payment-row">
              <div class="invoice-actions">
                <strong class="invoice-money">{{ $p->amount }} {{ $p->currency }}</strong>
                <span class="invoice-muted">{{ \Illuminate\Support\Str::headline($p->payment_method) }} &middot; {{ ucfirst($p->source ?? 'manual') }}</span>
                <span class="invoice-payment-status">{{ $p->reversed_at ? 'Reversed' : ($p->confirmed_at ? 'Confirmed' : 'Pending verification') }}</span>
              </div>
              @if ($p->ambiguous_reference)
                <p class="invoice-muted">Ambiguous reference flagged</p>
              @endif
              @if ($invoiceAudience === 'staff' && ! $p->reversed_at)
                <div class="invoice-actions">
                  @if (! $p->confirmed_at)
                    <form method="POST" action="{{ route('admin.invoices.payments.confirm', [$invoice->id, $p->id]) }}">
                      @csrf
                      <button type="submit" class="workspace-action">Confirm payment</button>
                    </form>
                  @endif
                  <form method="POST" action="{{ route('admin.invoices.payments.reverse', [$invoice->id, $p->id]) }}" class="invoice-actions">
                    @csrf
                    <input type="text" name="reason" required placeholder="Reversal reason" aria-label="Reversal reason" class="workspace-field">
                    <button type="submit" class="workspace-action">Reverse</button>
                  </form>
                </div>
              @endif
            </li>
          @endforeach
        </ul>
      </section>
    @endif

    @if ($invoiceAudience === 'staff' && $invoice->document_state === 'issued')
      <section class="workspace-panel invoice-details" aria-labelledby="invoice-actions-heading">
        <h3 id="invoice-actions-heading">Invoice lifecycle &amp; accounting actions</h3>

        @if (! ($invoice->written_off ?? false))
          <form method="POST" action="{{ route('admin.invoices.payments.store', $invoice->id) }}" class="invoice-lifecycle-form">
            @csrf
            <input type="number" step="0.01" name="amount" placeholder="Amount" aria-label="Payment amount" required class="workspace-field">
            <input type="text" name="currency" value="{{ $invoice->currency ?? 'USD' }}" aria-label="Payment currency" required class="workspace-field">
            <input type="text" name="payment_method" value="bank_transfer" aria-label="Payment method" required class="workspace-field">
            <input type="text" name="reference_number" placeholder="Reference" aria-label="Payment reference" class="workspace-field">
            <select name="confirmed" aria-label="Receipt status" class="workspace-field">
              <option value="1">Confirmed receipt</option>
              <option value="0">Pending receipt</option>
            </select>
            <button type="submit" class="workspace-action">Record payment</button>
          </form>

          <form method="POST" action="{{ route('admin.invoices.credits.store', $invoice->id) }}" class="invoice-lifecycle-form">
            @csrf
            <input type="number" step="0.01" name="amount" placeholder="Credit amount" aria-label="Credit amount" required class="workspace-field">
            <input type="text" name="reason" placeholder="Credit note reason" aria-label="Credit note reason" required class="workspace-field">
            <button type="submit" class="workspace-action">Issue credit note</button>
          </form>

          <form method="POST" action="{{ route('admin.invoices.refunds.store', $invoice->id) }}" class="invoice-lifecycle-form">
            @csrf
            <input type="number" step="0.01" name="amount" placeholder="Refund amount" aria-label="Refund amount" required class="workspace-field">
            <input type="hidden" name="payment_method" value="bank_transfer">
            <input type="text" name="reason" placeholder="Refund approval reason" aria-label="Refund approval reason" required class="workspace-field">
            <button type="submit" class="workspace-action">Record refund</button>
          </form>

          <form method="POST" action="{{ route('admin.invoices.write-off', $invoice->id) }}" class="invoice-lifecycle-form">
            @csrf
            <input type="text" name="reason" placeholder="Write-off approval reason" aria-label="Write-off approval reason" required class="workspace-field">
            <button type="submit" class="workspace-action">Write off</button>
          </form>

          <form method="POST" action="{{ route('admin.invoices.void', $invoice->id) }}" class="invoice-lifecycle-form">
            @csrf
            <input type="text" name="reason" placeholder="Void reason (unpaid clean invoice only)" aria-label="Reason to void invoice" required class="workspace-field">
            <button type="submit" class="workspace-action">Void invoice</button>
          </form>
        @endif

        <form method="POST" action="{{ route('admin.invoices.deliver', $invoice->id) }}" class="invoice-lifecycle-form">
          @csrf
          <input type="email" name="recipient_email" placeholder="Recipient email" aria-label="Recipient email" required class="workspace-field">
          <input type="number" name="expires_hours" value="48" min="1" max="168" aria-label="Link lifetime in hours" class="workspace-field">
          <button type="submit" class="workspace-action">Send invoice access link</button>
        </form>
      </section>

      @if (isset($ledgerEvents) && $ledgerEvents->isNotEmpty())
        <section class="workspace-panel invoice-details" aria-labelledby="invoice-ledger-heading">
          <div class="finance-panel-heading">
            <h3 id="invoice-ledger-heading">Finance ledger trail</h3>
            <a class="finance-link" href="{{ route('admin.finance.section', 'journals') }}">View journals</a>
          </div>
          <ul class="invoice-list invoice-payment-list">
            @foreach ($ledgerEvents as $ev)
              <li class="invoice-payment-row">
                <strong>{{ \Illuminate\Support\Str::headline($ev->event_type) }} &middot; {{ $ev->amount }} {{ $ev->currency }}</strong>
                <p class="invoice-muted">{{ $ev->debit_account }} &rarr; {{ $ev->credit_account }} &middot; {{ $ev->revenue_recognition }}</p>
                <code class="invoice-muted">{{ $ev->event_key }}</code>
              </li>
            @endforeach
          </ul>
        </section>
      @endif
    @endif
  </div>
@endsection
