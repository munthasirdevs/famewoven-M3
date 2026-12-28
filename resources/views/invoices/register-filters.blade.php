@php
  $filterContext = [...$invoiceFilters, 'entry_type' => $entryType];
  $paymentFilter = $invoiceFilters['payment'] ?? 'all';
@endphp

<section class="workspace-panel billing-register-filters" aria-label="Register filters">
  <form class="billing-register-search" method="GET" action="{{ $invoiceIndexUrl }}" role="search" aria-label="Search the invoice register">
    @foreach (\Illuminate\Support\Arr::except($filterContext, ['q']) as $name => $value)
      <input name="{{ $name }}" type="hidden" value="{{ $value }}">
    @endforeach
    <label class="sr-only" for="billing-register-search">{{ $entryType === 'expense' ? 'Search expenses' : 'Search invoices' }}</label>
    <input class="workspace-field" type="search" name="q" id="billing-register-search" maxlength="120"
      value="{{ $invoiceFilters['q'] ?? '' }}" placeholder="{{ $entryType === 'expense' ? 'Expense number, vendor, or description' : 'Invoice number, customer, or project' }}">
    <button type="submit" class="workspace-action">Search</button>
  </form>
  <div class="billing-filter-options">
    <div>
      <span class="billing-filter-label">Entry type</span>
      <nav class="finance-tabs finance-ranges" aria-label="Filter by entry type">
        @foreach (['income' => 'Income', 'expense' => 'Expense'] as $key => $label)
          @continue($key === 'expense' && (! Gate::allows('access-finance') || ! \App\Support\PageAccess::visible('admin.finance.section.expenses')))
    @php($typeContext = $key === 'expense' ? \Illuminate\Support\Arr::except($filterContext, ['client', 'project', 'state']) : $filterContext)
          <a href="{{ route('admin.invoices.index', [...$typeContext, 'entry_type' => $key]) }}"
            @if ($entryType === $key) aria-current="true" @endif>{{ $label }}</a>
        @endforeach
      </nav>
    </div>
    <div>
      <span class="billing-filter-label">Payment status</span>
      <nav class="finance-tabs finance-ranges" aria-label="Filter by payment status">
      @foreach (['all' => 'All', 'paid' => 'Paid', 'pending' => 'Pending'] as $key => $label)
        <a href="{{ route('admin.invoices.index', [...\Illuminate\Support\Arr::except($filterContext, ['state']), 'payment' => $key]) }}"
          @if ($paymentFilter === $key) aria-current="true" @endif>{{ $label }}</a>
      @endforeach
      </nav>
    </div>
    @if (\Illuminate\Support\Arr::except($invoiceFilters, ['entry_type', ...($paymentFilter === 'all' ? ['payment'] : [])]) !== [])
      <a class="billing-clear-filters" href="{{ route('admin.invoices.index', ['entry_type' => $entryType]) }}">Clear filters</a>
    @endif
  </div>
</section>
