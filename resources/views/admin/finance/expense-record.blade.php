<li class="finance-record">
  <div>
    <strong>{{ $expense->vendor_name }}</strong>
    <p class="finance-muted">{{ $expense->expense_number }} · {{ \Illuminate\Support\Str::headline($expense->category_kind) }} · {{ $expense->incurred_date }}</p>
    @if ($showExpenseDetails ?? false)
      <p class="finance-expense-description">{{ $expense->description }}</p>
      @if ($expense->receipt_reference)
        <p class="finance-muted">Receipt {{ $expense->receipt_reference }}</p>
      @endif
    @endif
  </div>
  <div class="finance-record-controls">
    <strong>{{ $expense->amount }} {{ $expense->currency }}</strong>
    <span class="finance-chip" data-finance-status="{{ $expense->status }}">{{ \Illuminate\Support\Str::headline($expense->status) }}</span>
    @if (in_array($expense->status, ['draft', 'submitted'], true))
      @php($needsIndependentApproval = $expense->requires_dual_approval && (int) $expense->submitted_by === (int) auth()->id())
      @if ($needsIndependentApproval && ! auth()->user()->isDesignatedOwner())
        <span class="finance-muted">Needs a second approver</span>
      @else
        <form class="finance-actions" method="POST" action="{{ route('admin.finance.expenses.approve', $expense->id) }}">
          @csrf
          @if ($needsIndependentApproval)
            <input class="workspace-field" name="sole_owner_override_reason" type="text" placeholder="Audit reason" aria-label="Audit reason for {{ $expense->expense_number }}" required>
          @endif
          <button class="workspace-action" type="submit" aria-label="Approve expense {{ $expense->expense_number }}">Approve</button>
        </form>
      @endif
    @endif
  </div>
</li>
