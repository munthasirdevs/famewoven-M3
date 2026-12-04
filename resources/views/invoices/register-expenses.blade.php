<section class="workspace-panel invoice-register" aria-labelledby="expense-results-heading" data-expense-list>
  <h2 id="expense-results-heading">Expense list</h2>
  @if ($expenses->isEmpty())
    <p class="invoice-muted">No matching expenses.</p>
  @else
    <ul class="invoice-list" role="list">
      @foreach ($expenses as $expense)
        @php
          $expensePending = in_array($expense->status, ['draft', 'submitted', 'approved'], true);
          $needsApprovalReason = $expense->requires_dual_approval && (int) $expense->submitted_by === (int) auth()->id();
          $canComplete = in_array($expense->status, ['draft', 'submitted'], true)
            && (! $needsApprovalReason || auth()->user()->isDesignatedOwner());
          $expenseStatus = match (true) {
            $expense->status === 'posted' => 'Paid',
            $expensePending => 'Pending',
            default => \Illuminate\Support\Str::headline($expense->status),
          };
        @endphp
        <li class="invoice-list-item" data-billing-row>
          <h3>{{ $expense->vendor_name }}</h3>
          <div class="billing-row-actions">
            <span class="billing-payment-status" data-register-status="{{ $expense->status === 'posted' ? 'paid' : ($expensePending ? 'pending' : 'other') }}">{{ $expenseStatus }}</span>
            @if ($canComplete)
              <button class="workspace-action billing-complete" type="button" data-billing-complete
                data-completion-url="{{ route('admin.finance.expenses.approve', $expense->id) }}"
                data-completion-title="Is this expense paid?"
                data-completion-description="{{ $expense->expense_number }} · {{ $expense->amount }} {{ $expense->currency }}. Confirming approves and posts this expense."
                @if ($needsApprovalReason) data-completion-reason @endif
                aria-haspopup="dialog" aria-controls="billing-payment-dialog">Complete</button>
            @elseif ($expensePending)
              <a class="workspace-action" href="{{ route('admin.finance.section', 'pending') }}">Review expense</a>
            @endif
          </div>
          <dl class="invoice-facts">
            <div><dt>Expense number</dt><dd>{{ $expense->expense_number }}</dd></div>
            <div><dt>Incurred</dt><dd>{{ $expense->incurred_date }}</dd></div>
            <div><dt>Category</dt><dd>{{ \Illuminate\Support\Str::headline($expense->category_kind) }}</dd></div>
            <div><dt>Amount</dt><dd>{{ $expense->amount }} {{ $expense->currency }}</dd></div>
          </dl>
        </li>
      @endforeach
    </ul>
  @endif
  @include('admin.finance.pagination', ['pages' => $expenses, 'pageLabel' => 'Expense list'])
</section>
