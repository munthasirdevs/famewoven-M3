<fieldset class="finance-entry-row" data-finance-row>
  <legend>Journal line</legend>
  <label class="finance-field">
    <span class="workspace-label">Account</span>
    <select class="workspace-field" name="lines[{{ $row }}][account_code]" required>
      <option value="">Select an account</option>
      @foreach ($accounts as $account)
        <option value="{{ $account->code }}" @selected($oldValue("lines.$row.account_code") === $account->code)>{{ $account->code }} &middot; {{ $account->name }}</option>
      @endforeach
    </select>
  </label>
  <div class="finance-entry-pair">
    <label class="finance-field">
      <span class="workspace-label">Debit</span>
      <input class="workspace-field" type="number" name="lines[{{ $row }}][debit]" value="{{ $oldValue("lines.$row.debit", '0') }}" min="0" step=".01" required>
    </label>
    <label class="finance-field">
      <span class="workspace-label">Credit</span>
      <input class="workspace-field" type="number" name="lines[{{ $row }}][credit]" value="{{ $oldValue("lines.$row.credit", '0') }}" min="0" step=".01" required>
    </label>
  </div>
  @if ($removable)
    <button class="workspace-action" type="button" data-finance-remove-row hidden>Remove line</button>
  @endif
</fieldset>
