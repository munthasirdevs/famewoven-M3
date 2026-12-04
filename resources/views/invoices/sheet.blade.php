@include('invoices.sheet-styles')

@php
  $display = static fn ($value): string => filled($value) ? (string) $value : 'Not entered';
  $sheetTitleId = $sheetTitleId ?? 'invoice-sheet-title';
  $settings = $sheetSettings ?? $template['settings'] ?? [];
  $labels = $settings['labels'] ?? [];
  $optional = $settings['optional_fields'] ?? \App\Support\InvoiceTemplates::OPTIONAL_FIELDS;
  $billing = [
      'customer_billing_address' => 'Billing address', 'customer_contact_name' => 'Contact name',
      'customer_billing_email' => 'Billing email', 'customer_tax_id' => 'Customer tax ID',
  ];
  $payment = ['payment_platform' => 'Bank / platform', 'payment_account_name' => 'Account holder name', 'payment_account_reference' => 'Account no. / IBAN / email'];
  $amounts = [
      'subtotal' => 'Subtotal', 'discount' => 'Discount', 'net' => 'Net before tax',
      'tax' => ($calculation['tax_mode'] ?? null) === 'inclusive' ? 'Tax included' : 'Tax',
      'total' => 'Total due',
  ];
@endphp

<article class="invoice-sheet invoice-sheet-body" aria-labelledby="{{ $sheetTitleId }}"
  data-invoice-theme="{{ $document['invoice_theme'] ?? 'light' }}"
  @if (isset($template)) data-invoice-layout="{{ $template['layout'] }}" data-invoice-spacing="{{ $settings['spacing'] }}" @endif
  @if ($sheetMode === 'sample') data-invoice-template-sample @endif>
  @include('invoices.sheet-brand', ['sheetTitle' => $labels['title'] ?? 'Invoice'])
  <dl class="invoice-sheet-meta">
    <div><dt>Invoice no.</dt><dd data-invoice-required="number">{{ $invoiceNumber }}</dd></div>
    @foreach (['issue_date' => 'Issue date', 'due_date' => 'Due date'] as $field => $label)
      <div>
        <dt>{{ $label }}</dt>
        <dd data-invoice-required="{{ $field }}">
          @if (filled($document[$field])) <time datetime="{{ $document[$field] }}">{{ $document[$field] }}</time>
          @else Not entered @endif
        </dd>
      </div>
    @endforeach
  </dl>

  <div class="invoice-sheet-pair">
    <section aria-labelledby="{{ $sheetTitleId }}-billed">
      <h3 id="{{ $sheetTitleId }}-billed">Billed to</h3>
      <dl class="invoice-sheet-box">
        <div><dt>Client / company name</dt><dd data-invoice-required="customer">{{ $display($document['customer_name']) }}</dd></div>
        @foreach ($billing as $field => $label)
          @if (filled($document[$field]))
            <div><dt>{{ $label }}</dt><dd data-draft-preview-field="{{ $field }}">{{ $document[$field] }}</dd></div>
          @endif
        @endforeach
        @if (filled($document['customer_reference']))
          <div><dt>Customer reference</dt><dd data-draft-preview-field="customer_reference">{{ $document['customer_reference'] }}</dd></div>
        @endif
      </dl>
    </section>
    <section aria-labelledby="{{ $sheetTitleId }}-project">
      <h3 id="{{ $sheetTitleId }}-project">Project details</h3>
      <dl class="invoice-sheet-box">
        @if (in_array('project_reference', $optional, true))
          <div data-draft-preview-optional="project_reference" data-invoice-optional="project_reference">
            <dt>Project name / reference</dt><dd>{{ $display($document['project_reference']) }}</dd>
          </div>
        @endif
        <div><dt>Currency</dt><dd data-invoice-required="currency">{{ $display($document['currency']) }}</dd></div>
        @if (in_array('service_period', $optional, true))
          <div data-draft-preview-optional="service_period" data-invoice-optional="service_period">
            <dt>Service period</dt>
            <dd>
              @if (filled($document['service_period'] ?? null))
                {{ $document['service_period'] }}
              @elseif ($document['service_start_date'] !== '' || $document['service_end_date'] !== '')
                @if ($document['service_start_date'] !== '') From <time datetime="{{ $document['service_start_date'] }}">{{ $document['service_start_date'] }}</time> @endif
                @if ($document['service_end_date'] !== '') Through <time datetime="{{ $document['service_end_date'] }}">{{ $document['service_end_date'] }}</time> @endif
              @else
                Not entered
              @endif
            </dd>
          </div>
        @endif
        <div>
          <dt>{{ $labels['terms'] ?? 'Payment terms' }}</dt>
          <dd data-invoice-required="terms" data-draft-preview-terms>{{ $display($document['terms']) }}</dd>
        </div>
      </dl>
    </section>
  </div>

  <section class="invoice-sheet-lines" aria-labelledby="{{ $sheetTitleId }}-items" data-invoice-required="line_items">
    <h3 id="{{ $sheetTitleId }}-items">{{ $labels['lines'] ?? 'Line items' }}</h3>
    @if ($document['items'] === [])
      <p class="invoice-sheet-note">No line items yet.</p>
    @else
      <table class="invoice-sheet-line-table">
        <thead><tr><th scope="col">Description</th><th scope="col">Qty</th><th scope="col">Rate</th><th scope="col">Amount</th></tr></thead>
        <tbody>
          @foreach ($document['items'] as $item)
            <tr data-draft-preview-line>
              <td>{{ $display($item['description']) }}</td>
              <td><span data-draft-preview-quantity>{{ $display($item['quantity']) }}</span> <span data-draft-preview-unit>{{ $display($item['unit'] ?? '') }}</span></td>
              <td data-draft-preview-unit-price>{{ $display($item['unit_price']) }}</td>
              @php($lineAmount = $item['amount'] ?? $calculation['line_amounts'][$loop->index] ?? null)
              <td @if ($lineAmount !== null) data-draft-preview-line-amount @endif>{{ $lineAmount ?? '—' }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @endif
  </section>

  <div class="invoice-sheet-pair invoice-sheet-bottom">
    <div class="invoice-sheet-body">
      <section aria-labelledby="{{ $sheetTitleId }}-payment">
        <h3 id="{{ $sheetTitleId }}-payment">Payment details</h3>
        <dl class="invoice-sheet-box">
          @foreach ($payment as $field => $label)
            <div><dt>{{ $label }}</dt><dd>{{ $document[$field] !== '' ? $document[$field] : '—' }}</dd></div>
          @endforeach
        </dl>
      </section>
      @if (in_array('notes', $optional, true))
        <section aria-labelledby="{{ $sheetTitleId }}-notes" data-draft-preview-optional="notes" data-invoice-optional="notes">
          <h3 id="{{ $sheetTitleId }}-notes">Notes / terms</h3>
          <div class="invoice-sheet-box"><p class="invoice-sheet-copy">{{ $display($document['notes']) }}</p></div>
        </section>
      @endif
    </div>
    <section class="invoice-sheet-amounts" aria-labelledby="{{ $sheetTitleId }}-totals" data-draft-preview-totals>
      <h3 id="{{ $sheetTitleId }}-totals">Totals{{ filled($document['currency']) ? ' in '.$document['currency'] : '' }}</h3>
      @if ($calculation === null)
        <p class="invoice-sheet-note" data-draft-calculation-problem>{{ $calculationProblem }}</p>
      @else
        @if (isset($calculation['policy_label']))
          <p class="invoice-sheet-note">Calculation policy <strong data-draft-calculation-policy>{{ $calculation['policy_label'] }}</strong></p>
        @endif
        <dl class="invoice-sheet-totals">
          @foreach ($amounts as $field => $label)
            @if (array_key_exists($field, $calculation))
              <div @class(['invoice-sheet-total' => $field === 'total'])>
                <dt>{{ $label }}</dt><dd data-draft-preview-total="{{ $field }}" data-invoice-amount="{{ $field }}">{{ $calculation[$field] }}</dd>
              </div>
            @endif
          @endforeach
        </dl>
      @endif
    </section>
  </div>
  <dl class="invoice-sheet-signatures">
    <div><dt>Invoice prepared by</dt><dd>{{ $document['prepared_by'] }}</dd></div>
    <div><dt>Authorized by</dt><dd>{{ $document['authorized_by'] }}</dd></div>
  </dl>
  @include('invoices.sheet-footer')
</article>
