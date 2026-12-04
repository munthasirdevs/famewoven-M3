<div class="finance-pending-grid">
  <section class="workspace-panel finance-panel" aria-labelledby="finance-approval-heading">
    <div class="finance-panel-heading">
      <h2 id="finance-approval-heading">Expense approvals</h2>
      <a class="finance-link" href="{{ $sectionUrl('expenses') }}">Expense submissions</a>
    </div>
    <ul class="finance-list finance-record-list" role="list">
      @forelse ($pendingExpenses as $expense)
        @include('admin.finance.expense-record')
      @empty
        <li class="finance-empty">No expenses awaiting approval.</li>
      @endforelse
    </ul>
    @include('admin.finance.pagination', ['pages' => $pendingExpenses, 'pageLabel' => 'Expense approvals'])
  </section>

  <section class="workspace-panel finance-panel" aria-labelledby="finance-outstanding-heading">
    <div class="finance-panel-heading">
      <h2 id="finance-outstanding-heading">Outstanding invoices</h2>
      <a class="finance-link" href="{{ route('admin.invoices.index', ['view' => 'register', 'entry_type' => 'income', 'payment' => 'pending']) }}">Invoice register</a>
    </div>
    <ul class="finance-list finance-record-list" role="list">
      @forelse ($openInvoices as $invoice)
        <li class="finance-record">
          <div>
            <a class="finance-link" href="{{ route('admin.invoices.show', $invoice->id) }}">{{ $invoice->invoice_number }}</a>
            <p class="finance-muted">{{ $invoice->client_name }} · Due {{ $invoice->due_date }}</p>
          </div>
          <strong>{{ $invoice->outstanding === null ? 'Payment verification needed' : $invoice->outstanding.' '.$invoice->currency }}</strong>
        </li>
      @empty
        <li class="finance-empty">No outstanding invoices.</li>
      @endforelse
    </ul>
    @include('admin.finance.pagination', ['pages' => $openInvoices, 'pageLabel' => 'Outstanding invoices'])
  </section>

  <section class="workspace-panel finance-panel" aria-labelledby="finance-reconcile-heading">
    <div class="finance-panel-heading">
      <h2 id="finance-reconcile-heading">Unmatched bank transactions</h2>
      <a class="finance-link" href="{{ $sectionUrl('bank') }}">Bank reconciliation</a>
    </div>
    <ul class="finance-list finance-record-list" role="list">
      @forelse ($unmatchedBankLines as $line)
        <li class="finance-record">
          <div>
            <strong>{{ $line->description }}</strong>
            <p class="finance-muted">{{ $line->bank_account_name }} · {{ $line->tx_date }}</p>
          </div>
          <strong>{{ $line->amount }} {{ $line->currency }}</strong>
        </li>
      @empty
        <li class="finance-empty">No unmatched bank transactions.</li>
      @endforelse
    </ul>
    @include('admin.finance.pagination', ['pages' => $unmatchedBankLines, 'pageLabel' => 'Bank transactions'])
  </section>
</div>
