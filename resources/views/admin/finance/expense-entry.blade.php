@php
  $entryMode = $entryMode ?? false;
  $expenseValue = static fn (string $name, string $default = ''): string => is_scalar(old($name)) ? (string) old($name) : $default;
@endphp

<section class="workspace-panel finance-panel" id="finance-expense-entry" aria-labelledby="finance-expense-heading">
  <h2 id="finance-expense-heading">{{ $entryMode ? 'Expense details' : 'Submit an expense' }}</h2>
  <form class="finance-stack" id="finance-expense-form" method="POST" action="{{ route('admin.finance.expenses.store') }}">
    @csrf
    @if ($entryMode)
      <input type="hidden" name="register_entry_type" value="expense">
    @endif
    <div class="finance-fields">
      <label class="finance-field">
        <span class="workspace-label">Vendor or supplier</span>
        <input class="workspace-field" name="vendor_name" type="text" value="{{ $expenseValue('vendor_name') }}" maxlength="160" required>
      </label>
      <label class="finance-field">
        <span class="workspace-label">Category</span>
        <select class="workspace-field" name="category_kind">
          @foreach (['expense' => 'Operating expense (5000)', 'asset' => 'Equipment or asset (1200)', 'loan_repayment' => 'Loan repayment (2000)', 'owner_draw' => 'Owner draw (3000)'] as $kind => $label)
            <option value="{{ $kind }}" @selected(old('category_kind', 'expense') === $kind)>{{ $label }}</option>
          @endforeach
        </select>
      </label>
      <label class="finance-field">
        <span class="workspace-label">Date incurred</span>
        <input class="workspace-field" name="incurred_date" type="date" value="{{ $expenseValue('incurred_date', now()->toDateString()) }}" required>
      </label>
      <div class="finance-amount-fields">
        <label class="finance-field">
          <span class="workspace-label">Currency</span>
          <input class="workspace-field" name="currency" type="text" value="{{ $expenseValue('currency', $currency) }}" maxlength="3" required>
        </label>
        <label class="finance-field">
          <span class="workspace-label">Amount</span>
          <input class="workspace-field" name="amount" type="number" step="0.01" min="0.01" value="{{ $expenseValue('amount') }}" required>
        </label>
      </div>
    </div>
    <label class="finance-field">
      <span class="workspace-label">Description and evidence note</span>
      <input class="workspace-field" name="description" type="text" value="{{ $expenseValue('description') }}" maxlength="255" required>
    </label>
    <div class="finance-actions">
      <button class="workspace-action workspace-action--primary" type="submit">{{ $entryMode ? 'Record expense' : 'Submit for approval' }}</button>
    </div>
  </form>
</section>
