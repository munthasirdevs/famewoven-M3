@php
  $balanceApplies = ! in_array($invoice->document_state, ['draft', 'voided'], true);
  $documentLabel = match ($invoice->document_state) {
      'draft' => 'Draft',
      'issued' => 'Issued',
      'voided' => 'Voided',
      default => 'Verification required',
  };
  $paymentLabel = match ($invoice->payment_state) {
      'unpaid' => 'Unpaid',
      'partially_paid' => 'Partially paid',
      'paid' => 'Paid',
      'settled_by_credits' => 'Settled by credits',
      'no_balance_due' => 'No balance due',
      'verification_required' => 'Verification required',
      default => $balanceApplies ? 'Verification required' : 'Not applicable',
  };
@endphp

<dl class="invoice-facts">
  <div>
    <dt>Customer</dt>
    <dd>{{ $invoice->client_name }}</dd>
  </div>
  <div>
    <dt>Project reference</dt>
    <dd>{{ $invoice->project_reference ?? 'None' }}</dd>
  </div>
  <div>
    <dt>Issue date</dt>
    <dd><time datetime="{{ $invoice->issue_date }}">{{ $invoice->issue_date }}</time></dd>
  </div>
  <div>
    <dt>Due date</dt>
    <dd>
      <time datetime="{{ $invoice->due_date }}">{{ $invoice->due_date }}</time>
      @if ($invoice->collection_state === 'overdue')
        <strong data-invoice-collection-state="overdue">Overdue</strong>
      @endif
    </dd>
  </div>
  <div>
    <dt>Currency</dt>
    <dd>{{ $invoice->currency ?? 'Currency unavailable' }}</dd>
  </div>
  <div>
    <dt>Total</dt>
    <dd class="invoice-money">{{ $invoice->total ?? 'Unknown' }}</dd>
  </div>
  <div>
    <dt>Outstanding</dt>
    <dd class="invoice-money" data-invoice-outstanding>{{ $invoice->outstanding ?? ($balanceApplies ? 'Unknown' : 'Not applicable') }}</dd>
  </div>
  <div>
    <dt>Document state</dt>
    <dd>{{ $documentLabel }}</dd>
  </div>
  <div>
    <dt>Payment state</dt>
    <dd data-invoice-payment-state>{{ $paymentLabel }}</dd>
  </div>
  @if ($invoice->written_off ?? false)
    <div>
      <dt>Collection classification</dt>
      <dd data-invoice-written-off>Written off ({{ $invoice->written_off_reason }})</dd>
    </div>
  @endif
</dl>
