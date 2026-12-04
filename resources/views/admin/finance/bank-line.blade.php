<fieldset class="finance-entry-row" data-finance-row>
  <legend>Statement transaction</legend>
  <div class="finance-entry-pair">
    <label class="finance-field">
      <span class="workspace-label">Date</span>
      <input class="workspace-field" name="rows[{{ $row }}][tx_date]" type="date" value="{{ $oldValue("rows.$row.tx_date", now()->toDateString()) }}" required>
    </label>
    <label class="finance-field">
      <span class="workspace-label">Amount</span>
      <input class="workspace-field" name="rows[{{ $row }}][amount]" type="number" value="{{ $oldValue("rows.$row.amount") }}" step=".01" required>
    </label>
  </div>
  <label class="finance-field">
    <span class="workspace-label">Description</span>
    <input class="workspace-field" name="rows[{{ $row }}][description]" value="{{ $oldValue("rows.$row.description") }}" maxlength="255" required>
  </label>
  <label class="finance-field">
    <span class="workspace-label">Reference (optional)</span>
    <input class="workspace-field" name="rows[{{ $row }}][reference]" value="{{ $oldValue("rows.$row.reference") }}" maxlength="120">
  </label>
  @if ($removable)
    <button class="workspace-action" type="button" data-finance-remove-row hidden>Remove transaction</button>
  @endif
</fieldset>
