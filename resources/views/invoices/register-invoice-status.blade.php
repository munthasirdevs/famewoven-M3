@php
  $pending = $invoice->document_state === 'issued'
    && ! $invoice->written_off
    && in_array($invoice->payment_state, ['unpaid', 'partially_paid', 'verification_required'], true);
  $status = match (true) {
    $invoice->written_off => 'Written off',
    $pending => 'Pending',
    $invoice->payment_state === 'paid' => 'Paid',
    $invoice->payment_state === 'no_balance_due' => 'No balance due',
    $invoice->payment_state === 'settled_by_credits' => 'Settled by credits',
    $invoice->document_state === 'draft' => 'Draft',
    $invoice->document_state === 'voided' => 'Voided',
    default => 'Review',
  };
@endphp

<div class="billing-row-actions">
  <span class="billing-payment-status" data-register-status="{{ $status === 'Paid' ? 'paid' : ($pending ? 'pending' : 'other') }}">{{ $status }}</span>
  @if ($invoice->can_complete_payment ?? false)
    <button class="workspace-action billing-complete" type="button" data-billing-complete
      data-completion-url="{{ route('admin.invoices.complete-payment', $invoice->id) }}"
      data-completion-amount="{{ $invoice->outstanding }}"
      data-completion-title="Is this invoice paid?"
      data-completion-description="{{ $invoice->invoice_number }} · {{ $invoice->outstanding }} {{ $invoice->currency }} outstanding."
      aria-haspopup="dialog" aria-controls="billing-payment-dialog">Complete</button>
  @elseif ($pending)
    <a class="workspace-action" href="{{ route('admin.invoices.show', $invoice->id) }}">Review payment</a>
  @endif
</div>
