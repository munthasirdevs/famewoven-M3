@php
  $label = $version === 'winning' ? 'Saved revision '.$conflict->current_revision : 'Proposed version';
  $display = static fn (string $value): string => trim($value) === '' ? 'Not entered' : $value;
  $fields = [
      'invoice_number' => 'Invoice number',
      'invoice_theme' => 'Invoice appearance',
      'customer_name' => 'Customer name',
      'customer_contact_name' => 'Contact name',
      'customer_billing_email' => 'Billing email',
      'customer_billing_address' => 'Billing address',
      'customer_tax_id' => 'Customer tax ID',
      'customer_reference' => 'Customer reference',
      'project_reference' => 'Project reference',
      'currency' => 'Currency code',
      'issue_date' => 'Issue date',
      'due_date' => 'Due date',
      'service_start_date' => 'Service start date',
      'service_end_date' => 'Service end date',
      'calculation_policy' => 'Calculation policy ID',
      'discount_kind' => 'Discount type',
      'discount_value' => 'Discount value',
      'payment_platform' => 'Bank / platform',
      'payment_account_name' => 'Account holder name',
      'payment_account_reference' => 'Account no. / IBAN / email',
      'prepared_by' => 'Prepared by',
      'authorized_by' => 'Authorized by',
  ];
@endphp

<article class="workspace-panel draft-stack" aria-labelledby="draft-version-{{ $version }}" data-draft-snapshot="{{ $version }}">
  <div>
    <h2 id="draft-version-{{ $version }}">{{ $label }}</h2>
    @if ($version === 'proposed')
      <p class="draft-muted">Based on revision {{ $conflict->base_revision }}.</p>
    @else
      <p class="draft-muted">The saved version when the conflict occurred.</p>
    @endif
  </div>

  <dl class="draft-facts">
    @foreach ($fields as $field => $label)
      <div>
        <dt>{{ $label }}</dt>
        <dd class="draft-text" data-draft-snapshot-field="{{ $field }}">{{ $display($snapshot[$field]) }}</dd>
      </div>
    @endforeach
  </dl>
  <div>
    <h3>Terms</h3>
    <p class="draft-text">{{ $snapshot['terms'] === '' ? 'Not entered' : $snapshot['terms'] }}</p>
  </div>
  <div>
    <h3>Notes</h3>
    <p class="draft-text">{{ $snapshot['notes'] === '' ? 'Not entered' : $snapshot['notes'] }}</p>
  </div>
  <section aria-labelledby="draft-lines-{{ $version }}">
    <h3 id="draft-lines-{{ $version }}">Line items</h3>
    @if ($snapshot['items'] === [])
      <p class="draft-muted">No line items.</p>
    @else
      <ol class="draft-list draft-snapshot-lines" role="list">
        @foreach ($snapshot['items'] as $item)
          <li>
            <h4>Line item {{ $loop->iteration }}</h4>
            <dl class="draft-facts">
              <div>
                <dt>Description</dt>
                <dd class="draft-text">{{ $item['description'] === '' ? 'Not entered' : $item['description'] }}</dd>
              </div>
              <div>
                <dt>Quantity</dt>
                <dd>{{ $item['quantity'] === '' ? 'Not entered' : $item['quantity'] }}</dd>
              </div>
              <div>
                <dt>Unit</dt>
                <dd data-draft-snapshot-unit>{{ $display($item['unit']) }}</dd>
              </div>
              <div>
                <dt>Unit price</dt>
                <dd>{{ $item['unit_price'] === '' ? 'Not entered' : $item['unit_price'] }}</dd>
              </div>
            </dl>
          </li>
        @endforeach
      </ol>
    @endif
  </section>
</article>
