<dialog class="billing-dialog" id="billing-payment-dialog" aria-labelledby="billing-payment-title" aria-describedby="billing-payment-description">
  <div class="billing-dialog-heading">
    <h2 id="billing-payment-title">Confirm payment</h2>
  </div>
  <p id="billing-payment-description"></p>
  <div class="billing-dialog-actions">
    <form method="dialog">
      <button class="workspace-action" type="submit" autofocus>No</button>
    </form>
    <form method="POST" data-billing-complete-form>
      @csrf
      <input name="register_entry_type" type="hidden" value="{{ $entryType }}">
      <input name="register_payment" type="hidden" value="{{ $invoiceFilters['payment'] ?? 'all' }}">
      <input name="expected_outstanding" type="hidden" disabled>
      <label class="billing-approval-reason" data-billing-approval-reason hidden>
        <span class="workspace-label">Audit reason</span>
        <input class="workspace-field" name="sole_owner_override_reason" type="text" maxlength="255" disabled>
      </label>
      <button class="workspace-action workspace-action--primary" type="submit">Yes, mark paid</button>
    </form>
  </div>
</dialog>
