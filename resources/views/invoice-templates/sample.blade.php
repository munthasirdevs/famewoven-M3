@include('invoice-templates.sample-styles')

@php
  $optionalFields = [
      'project_reference' => 'Project reference',
      'service_period' => 'Service period',
      'notes' => 'Notes',
  ];
  $amountLabels = ['subtotal' => 'Subtotal', 'discount' => 'Discount', 'tax' => 'Illustrative tax', 'total' => 'Total'];
@endphp

<article class="template-paper" aria-labelledby="invoice-sample-title" data-invoice-template-sample
  data-invoice-layout="{{ $template['layout'] }}" data-invoice-spacing="{{ $settings['spacing'] }}">
  <header class="sample-header">
    <div>
      <p class="sample-label">Sample invoice</p>
      <h2 id="invoice-sample-title">{{ $settings['labels']['title'] }}</h2>
    </div>
    <p class="sample-muted">Fictional billing details and amounts.</p>
  </header>

  <div class="sample-body">
    <dl class="sample-meta sample-facts">
      <div>
        <dt>Invoice number</dt>
        <dd data-invoice-required="number">{{ $sample['number'] }}</dd>
      </div>
      <div>
        <dt>Issue date</dt>
        <dd><time datetime="{{ $sample['issue_date'] }}" data-invoice-required="issue_date">{{ $sample['issue_date'] }}</time></dd>
      </div>
      <div>
        <dt>Due date</dt>
        <dd><time datetime="{{ $sample['due_date'] }}" data-invoice-required="due_date">{{ $sample['due_date'] }}</time></dd>
      </div>
      <div>
        <dt>Currency</dt>
        <dd data-invoice-required="currency">{{ $sample['currency'] }}</dd>
      </div>
    </dl>

    <div class="sample-parties">
      <div>
        <h3>Seller</h3>
        <p data-invoice-required="seller">{{ $sample['seller'] }}</p>
        <p class="sample-muted">{{ $sample['seller_address'] }}</p>
      </div>
      <div>
        <h3>Customer</h3>
        <p data-invoice-required="customer">{{ $sample['customer'] }}</p>
        <p class="sample-muted">{{ $sample['customer_address'] }}</p>
      </div>
    </div>

    @if ($settings['optional_fields'] !== [])
      <dl class="sample-optional sample-facts">
        @foreach ($optionalFields as $key => $label)
          @if (in_array($key, $settings['optional_fields'], true))
            <div data-invoice-optional="{{ $key }}">
              <dt>{{ $label }}</dt>
              <dd>{{ $sample[$key] }}</dd>
            </div>
          @endif
        @endforeach
      </dl>
    @endif

    <section class="sample-items" aria-labelledby="invoice-sample-items-title" data-invoice-required="line_items">
      <h3 id="invoice-sample-items-title">{{ $settings['labels']['lines'] }}</h3>
      <ul class="template-collection" role="list">
        @foreach ($sample['line_items'] as $line)
          <li class="sample-line">
            <h4>{{ $line['description'] }}</h4>
            <dl class="sample-line-values sample-facts">
              <div>
                <dt>Quantity</dt>
                <dd>{{ $line['quantity'] }}</dd>
              </div>
              <div>
                <dt>Unit price</dt>
                <dd>{{ $line['unit_price'] }}</dd>
              </div>
              <div>
                <dt>Amount</dt>
                <dd>{{ $line['amount'] }}</dd>
              </div>
            </dl>
          </li>
        @endforeach
      </ul>
    </section>

    <section class="sample-totals" aria-labelledby="invoice-sample-totals-title">
      <h3 id="invoice-sample-totals-title">Amounts in {{ $sample['currency'] }}</h3>
      <dl class="sample-facts">
        @foreach ($amountLabels as $key => $label)
          <div @if ($key === 'total') class="sample-total" @endif>
            <dt>{{ $label }}</dt>
            <dd data-invoice-amount="{{ $key }}">{{ $sample[$key] }}</dd>
          </div>
        @endforeach
      </dl>
    </section>

    <section class="sample-terms" aria-labelledby="invoice-sample-terms-title" data-invoice-required="terms">
      <h3 id="invoice-sample-terms-title">{{ $settings['labels']['terms'] }}</h3>
      @if ($settings['terms'] !== '')
        <p class="sample-terms-value">{{ $settings['terms'] }}</p>
      @else
        <p class="sample-muted">No terms added.</p>
      @endif
    </section>
  </div>
</article>
