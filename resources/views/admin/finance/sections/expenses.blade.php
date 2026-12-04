<div class="finance-operations">
  @include('admin.finance.expense-entry')
  @include('admin.finance.income-expenses', ['pieKeys' => ['expenses']])
</div>

<section class="workspace-panel finance-panel finance-filtered-list" id="finance-expense-queue" aria-labelledby="finance-expense-queue-heading">
  <div class="finance-panel-heading">
    <h2 id="finance-expense-queue-heading">Expense queue</h2>
    @if ($expenses->isNotEmpty())
      <p class="finance-muted">Showing {{ $expenses->firstItem() }}–{{ $expenses->lastItem() }}</p>
    @endif
  </div>
  @include('admin.finance.list-filters', [
    'listId' => 'finance-expense-queue', 'listTitle' => 'Expense queue', 'prefix' => 'queue_',
    'searchHint' => 'Vendor, description, or receipt reference',
    'filters' => $queueFilters, 'filterCurrencies' => $queueCurrencies,
    'otherFilters' => $postedFilters, 'otherPages' => $postedActivity,
  ])
  <ul class="finance-list finance-record-list" role="list">
    @forelse ($expenses as $expense)
      @include('admin.finance.expense-record', ['showExpenseDetails' => true])
    @empty
      <li class="finance-empty">
        {{ $expenses->currentPage() > 1 ? 'There are no expenses on this page.' : ($queueFilters === [] ? 'No expenses submitted yet.' : 'No expenses match these filters.') }}
      </li>
    @endforelse
  </ul>
  @include('admin.finance.pagination', ['pages' => $expenses, 'pageLabel' => 'Expense queue'])
</section>

@include('admin.finance.posted-activity', ['activityTitle' => 'Posted expenses'])
