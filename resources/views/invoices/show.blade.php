@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Invoice')
@section('header_title', 'Invoice details')

@include('invoices.styles')

@section('content')
  <div class="invoice-workspace" data-invoice-detail>
    <div style="display:flex;flex-wrap:wrap;gap:0.75rem;align-items:center;">
      <a class="workspace-action" href="{{ route($portal->routeName('invoices.index')) }}">Back to invoices</a>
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
      <h2 class="invoice-number" id="invoice-detail-heading">{{ $invoice->invoice_number }}</h2>
      @include('invoices.facts')

      @if ($invoice->outstanding === null && ! in_array($invoice->document_state, ['draft', 'voided'], true))
        <p class="invoice-muted">The outstanding amount cannot be confirmed from the current invoice record.</p>
      @endif
      @if (($invoice->overpayment_credit ?? '0.00') > 0)
        <p class="invoice-muted">Customer overpayment credit held separately: {{ $invoice->overpayment_credit }} {{ $invoice->currency }}</p>
      @endif
    </section>

    @if (isset($payments) && $payments->isNotEmpty())
      <section class="workspace-panel" aria-labelledby="invoice-payments-heading">
        <h3 id="invoice-payments-heading">Payment receipts</h3>
        <ul style="list-style:none;padding:0;margin:0.75rem 0 0;display:grid;gap:0.75rem;">
          @foreach ($payments as $p)
            <li style="border-top:1px solid rgba(255,255,255,0.1);padding-top:0.5rem;">
              <strong>{{ $p->amount }} {{ $p->currency }}</strong> ({{ $p->payment_method }} / {{ $p->source ?? 'manual' }})
              — Status: {{ $p->reversed_at ? 'Reversed' : ($p->confirmed_at ? 'Confirmed' : 'Pending verification') }}
              @if ($p->ambiguous_reference)
                <span style="color:#fbbf24;">[Ambiguous reference flagged]</span>
              @endif
              @if ($invoiceAudience === 'staff' && ! $p->reversed_at)
                <div style="display:flex;flex-wrap:wrap;gap:0.5rem;margin-top:0.4rem;">
                  @if (! $p->confirmed_at)
                    <form method="POST" action="{{ route('admin.invoices.payments.confirm', [$invoice->id, $p->id]) }}">
                      @csrf
                      <button type="submit" class="workspace-action">Confirm payment</button>
                    </form>
                  @endif
                  <form method="POST" action="{{ route('admin.invoices.payments.reverse', [$invoice->id, $p->id]) }}" style="display:flex;gap:0.35rem;">
                    @csrf
                    <input type="text" name="reason" required placeholder="Reversal reason" class="workspace-field">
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
      <section class="workspace-panel" aria-labelledby="invoice-actions-heading" style="display:grid;gap:1.25rem;">
        <h3 id="invoice-actions-heading">Invoice lifecycle &amp; accounting actions</h3>

        @if (! ($invoice->written_off ?? false))
          <form method="POST" action="{{ route('admin.invoices.payments.store', $invoice->id) }}" style="display:flex;flex-wrap:wrap;gap:0.5rem;align-items:end;">
            @csrf
            <input type="number" step="0.01" name="amount" placeholder="Amount" required class="workspace-field">
            <input type="text" name="currency" value="{{ $invoice->currency ?? 'USD' }}" required class="workspace-field" style="width:5rem;">
            <input type="text" name="payment_method" value="bank_transfer" required class="workspace-field">
            <input type="text" name="reference_number" placeholder="Reference" class="workspace-field">
            <select name="confirmed" class="workspace-field">
              <option value="1">Confirmed receipt</option>
              <option value="0">Pending receipt</option>
            </select>
            <button type="submit" class="workspace-action">Record payment</button>
          </form>

          <form method="POST" action="{{ route('admin.invoices.credits.store', $invoice->id) }}" style="display:flex;flex-wrap:wrap;gap:0.5rem;">
            @csrf
            <input type="number" step="0.01" name="amount" placeholder="Credit amount" required class="workspace-field">
            <input type="text" name="reason" placeholder="Credit note reason" required class="workspace-field">
            <button type="submit" class="workspace-action">Issue credit note</button>
          </form>

          <form method="POST" action="{{ route('admin.invoices.refunds.store', $invoice->id) }}" style="display:flex;flex-wrap:wrap;gap:0.5rem;">
            @csrf
            <input type="number" step="0.01" name="amount" placeholder="Refund amount" required class="workspace-field">
            <input type="hidden" name="payment_method" value="bank_transfer">
            <input type="text" name="reason" placeholder="Refund approval reason" required class="workspace-field">
            <button type="submit" class="workspace-action">Record refund</button>
          </form>

          <form method="POST" action="{{ route('admin.invoices.write-off', $invoice->id) }}" style="display:flex;flex-wrap:wrap;gap:0.5rem;">
            @csrf
            <input type="text" name="reason" placeholder="Write-off approval reason" required class="workspace-field">
            <button type="submit" class="workspace-action">Write off</button>
          </form>

          <form method="POST" action="{{ route('admin.invoices.void', $invoice->id) }}" style="display:flex;flex-wrap:wrap;gap:0.5rem;">
            @csrf
            <input type="text" name="reason" placeholder="Void reason (unpaid clean invoice only)" required class="workspace-field">
            <button type="submit" class="workspace-action">Void invoice</button>
          </form>
        @endif

        <form method="POST" action="{{ route('admin.invoices.deliver', $invoice->id) }}" style="display:flex;flex-wrap:wrap;gap:0.5rem;">
          @csrf
          <input type="email" name="recipient_email" placeholder="Recipient email" required class="workspace-field">
          <input type="number" name="expires_hours" value="48" min="1" max="168" class="workspace-field" style="width:5rem;">
          <button type="submit" class="workspace-action">Send invoice access link</button>
        </form>
      </section>

      @if (isset($ledgerEvents) && $ledgerEvents->isNotEmpty())
        <section class="workspace-panel" aria-labelledby="invoice-ledger-heading">
          <h3 id="invoice-ledger-heading">Finance ledger trail</h3>
          <ul style="list-style:none;padding:0;margin:0.5rem 0 0;">
            @foreach ($ledgerEvents as $ev)
              <li><code>{{ $ev->event_key }}</code> — {{ $ev->event_type }}: {{ $ev->debit_account }} &rarr; {{ $ev->credit_account }} ({{ $ev->amount }} {{ $ev->currency }}, {{ $ev->revenue_recognition }})</li>
            @endforeach
          </ul>
        </section>
      @endif
    @endif
  </div>
@endsection
