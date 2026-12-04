@php
  $prefix = $prefix ?? '';
  $isQueue = $prefix === 'queue_';
  $otherFilters = $otherFilters ?? [];
  if (($otherPages ?? null)?->currentPage() > 1) {
    $otherFilters[$otherPages->getPageName()] = $otherPages->currentPage();
  }
  $filterValue = static fn (string $key, string $default = ''): string => $oldValue($prefix.$key, $filters[$prefix.$key] ?? $default);
  $advancedFields = array_map(fn ($key) => $prefix.$key, ['from', 'to', 'min_amount', 'max_amount', ...($isQueue ? ['status', 'category'] : [])]);
  $activeAdvanced = count(array_intersect_key($filters, array_flip($advancedFields)));
  $advancedHasErrors = $errors->hasAny($advancedFields);
  $filterHasErrors = $advancedHasErrors || $errors->hasAny([$prefix.'q', $prefix.'currency']);
@endphp
<form class="finance-list-filter" method="GET" action="{{ $sectionUrl($section) }}#{{ $listId }}" aria-label="Filter {{ strtolower($listTitle) }}">
  @foreach ($otherFilters as $name => $value)
    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
  @endforeach
  <div class="finance-list-filter-toolbar">
    <label class="finance-field finance-list-filter-search">
      <span class="workspace-label">Search</span>
      <span class="finance-list-filter-input">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4 4"/></svg>
        <input class="workspace-field" name="{{ $prefix }}q" type="search" value="{{ $filterValue('q') }}" maxlength="160" placeholder="{{ $searchHint }}"
          @error($prefix.'q') aria-invalid="true" @enderror>
      </span>
    </label>
    <label class="finance-field">
      <span class="workspace-label">Currency</span>
      <select class="workspace-field" name="{{ $prefix }}currency" @error($prefix.'currency') aria-invalid="true" @enderror>
        @if ($isQueue)
          <option value="">All</option>
        @endif
        @foreach ($filterCurrencies as $option)
          <option value="{{ $option }}" @selected($option === $filterValue('currency', $isQueue ? '' : $currency))>{{ $option }}</option>
        @endforeach
      </select>
    </label>
    <div class="finance-actions finance-list-filter-actions">
      <button class="workspace-action workspace-action--primary" type="submit">Search</button>
      @if ($filters !== [] || $filterHasErrors)
        <a class="workspace-action" href="{{ route('admin.finance.section', ['section' => $section, ...$otherFilters]) }}#{{ $listId }}">Clear filters</a>
      @endif
    </div>
  </div>

  <details class="finance-list-advanced" @if ($activeAdvanced || $advancedHasErrors) open @endif>
    <summary>
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 7h7m4 0h5M4 17h3m4 0h9"/><circle cx="13" cy="7" r="2"/><circle cx="9" cy="17" r="2"/></svg>
      <span>Advanced filters</span>
      @if ($activeAdvanced)
        <span class="finance-chip">{{ $activeAdvanced }} active</span>
      @endif
      <svg class="finance-list-advanced-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
    </summary>
    <div class="finance-list-advanced-content">
      <div class="finance-list-advanced-fields">
        @foreach (['from' => 'Start date', 'to' => 'End date'] as $key => $label)
          <label class="finance-field">
            <span class="workspace-label">{{ $label }}</span>
            <input class="workspace-field" type="date" name="{{ $prefix.$key }}" value="{{ $filterValue($key) }}" @error($prefix.$key) aria-invalid="true" @enderror>
          </label>
        @endforeach
        @foreach (['min_amount' => 'Minimum amount', 'max_amount' => 'Maximum amount'] as $key => $label)
          <label class="finance-field">
            <span class="workspace-label">{{ $label }}</span>
            <input class="workspace-field" type="number" name="{{ $prefix.$key }}" value="{{ $filterValue($key) }}" step="0.01"
              @if ($isQueue) min="0" @endif @error($prefix.$key) aria-invalid="true" @enderror>
          </label>
        @endforeach
        @if ($isQueue)
          @foreach (['status' => ['Approval status', $expenseStatuses], 'category' => ['Category', $expenseCategories]] as $key => [$label, $options])
            <label class="finance-field">
              <span class="workspace-label">{{ $label }}</span>
              <select class="workspace-field" name="{{ $prefix.$key }}" @error($prefix.$key) aria-invalid="true" @enderror>
                <option value="">{{ $key === 'status' ? 'All statuses' : 'All categories' }}</option>
                @foreach ($options as $option)
                  <option value="{{ $option }}" @selected($option === $filterValue($key))>{{ $key === 'category' && $option === 'expense' ? 'Operating expense' : \Illuminate\Support\Str::headline($option) }}</option>
                @endforeach
              </select>
            </label>
          @endforeach
        @endif
      </div>
      <button class="workspace-action" type="submit">Apply filters</button>
    </div>
  </details>
</form>
