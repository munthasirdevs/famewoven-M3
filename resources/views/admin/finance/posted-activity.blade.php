<section class="workspace-panel finance-panel finance-filtered-list" id="finance-posted-list" aria-labelledby="finance-posted-heading">
  <div class="finance-panel-heading">
    <h2 id="finance-posted-heading">{{ $activityTitle }}</h2>
    @if ($postedActivity->isNotEmpty())
      <p class="finance-muted">Showing {{ $postedActivity->firstItem() }}–{{ $postedActivity->lastItem() }}</p>
    @endif
  </div>
  @include('admin.finance.list-filters', [
    'listId' => 'finance-posted-list', 'listTitle' => $activityTitle,
    'searchHint' => $section === 'income' ? 'Description or journal number' : 'Vendor, description, or reference',
    'filters' => $postedFilters, 'filterCurrencies' => $currencies,
    'otherFilters' => $queueFilters ?? [], 'otherPages' => $expenses ?? null,
  ])
  <ul class="finance-list finance-record-list" role="list">
    @forelse ($postedActivity as $entry)
      <li class="finance-record">
        <div>
          <strong>{{ $entry->description }}</strong>
          <p class="finance-muted">{{ $entry->journal_number }} · <time datetime="{{ $entry->entry_date }}">{{ $entry->entry_date }}</time></p>
        </div>
        <strong class="finance-list-amount">{{ number_format($entry->amount, 2) }} {{ $currency }}</strong>
      </li>
    @empty
      <li class="finance-empty">
        {{ $postedActivity->currentPage() > 1 ? 'There are no entries on this page.' : (array_diff_key($postedFilters, ['currency' => true]) === [] ? 'No posted activity in '.$currency.'.' : 'No posted entries match these filters.') }}
      </li>
    @endforelse
  </ul>
  @include('admin.finance.pagination', ['pages' => $postedActivity, 'pageLabel' => $activityTitle])
</section>
