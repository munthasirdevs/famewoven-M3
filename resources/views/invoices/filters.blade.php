@php
  $isStaff = $invoiceAudience === 'staff';
  $stateOptions = $isStaff ? ['draft' => 'Draft', 'issued' => 'Issued', 'voided' => 'Voided'] : ['issued' => 'Issued'];

  $fields = [
      'q' => ['name' => 'Search invoices', 'type' => 'search', 'hint' => 'Invoice number, customer or project reference.', 'max' => 120],
      'from' => ['name' => 'Issued on or after', 'type' => 'date'],
      'to' => ['name' => 'Issued on or before', 'type' => 'date'],
  ];
  if ($isStaff) {
      $fields['client'] = ['name' => 'Client', 'options' => $invoiceClientOptions, 'default' => 'All clients'];
  }
  $fields['project'] = ['name' => 'Project reference', 'type' => 'text', 'hint' => 'Exact project reference.', 'max' => 100];
  $fields['state'] = ['name' => 'Document state', 'options' => $stateOptions, 'default' => 'All states'];
@endphp

<form class="workspace-panel invoice-filter" method="GET" action="{{ $invoiceIndexUrl }}" aria-labelledby="invoice-filter-heading" data-invoice-filters>
  @if ($isStaff)
    <input type="hidden" name="view" value="register">
  @endif
  <h2 id="invoice-filter-heading">Search and filter invoices</h2>
  @if ($errors->any())
    <p class="invoice-error-summary" role="alert">Check the highlighted filters and submit again.</p>
  @endif

  <div class="invoice-filter-grid">
    @foreach ($fields as $name => $field)
      @php
        $id = 'invoice-filter-'.$name;
        $submitted = old($name, $invoiceFilters[$name] ?? '');
        $value = is_scalar($submitted) ? (string) $submitted : '';
        $invalid = $errors->has($name);
        $description = implode(' ', array_filter([isset($field['hint']) ? $id.'-hint' : null, $invalid ? $id.'-error' : null]));
      @endphp
      <div>
        <label class="workspace-label" for="{{ $id }}">{{ $field['name'] }}</label>
        @if (isset($field['options']))
          <select class="workspace-field" id="{{ $id }}" name="{{ $name }}"
            @if ($invalid) aria-invalid="true" @endif @if ($description !== '') aria-describedby="{{ $description }}" @endif>
            <option value="">{{ $field['default'] }}</option>
            @foreach ($field['options'] as $optionValue => $optionLabel)
              <option value="{{ $optionValue }}" @selected($value === (string) $optionValue)>{{ $optionLabel }}</option>
            @endforeach
          </select>
        @else
          <input class="workspace-field" id="{{ $id }}" name="{{ $name }}" type="{{ $field['type'] }}" value="{{ $value }}"
            @if (isset($field['max'])) maxlength="{{ $field['max'] }}" @endif
            @if ($invalid) aria-invalid="true" @endif @if ($description !== '') aria-describedby="{{ $description }}" @endif>
        @endif
        @isset($field['hint'])
          <p class="invoice-muted" id="{{ $id }}-hint">{{ $field['hint'] }}</p>
        @endisset
        @if ($invalid)
          <p class="invoice-error" id="{{ $id }}-error">{{ $errors->first($name) }}</p>
        @endif
      </div>
    @endforeach
  </div>

  <div class="invoice-actions">
    <button class="workspace-action workspace-action--primary" type="submit">Apply filters</button>
    @if ($invoiceFilters !== [] || $errors->any())
      <a class="workspace-action" href="{{ $invoiceIndexUrl }}">Clear filters</a>
    @endif
  </div>
</form>
