@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Draft preview')
@section('header_title', 'Draft preview')

@include('invoice-drafts.styles')
@include('invoice-templates.sample-styles')

@php
  $document = $draft->document;
  $settings = $template['settings'];
  $display = static fn (string $value): string => trim($value) === '' ? 'Not entered' : $value;
  $optionalFields = array_intersect_key([
      'project_reference' => 'Project reference', 'service_period' => 'Service period', 'notes' => 'Notes',
  ], array_flip($settings['optional_fields']));
  $billingFields = array_filter([
      'customer_contact_name' => 'Contact name',
      'customer_billing_email' => 'Billing email',
      'customer_billing_address' => 'Billing address',
      'customer_tax_id' => 'Customer tax ID',
      'customer_reference' => 'Customer reference',
  ], static fn (string $field): bool => trim($document[$field]) !== '', ARRAY_FILTER_USE_KEY);
  $dates = ['issue_date' => 'Issue date', 'due_date' => 'Due date'];
  $taxLabel = match ($calculation['tax_mode'] ?? null) {
      'inclusive' => 'Tax included',
      'exclusive' => 'Tax added',
      default => 'Tax',
  };
  $amountLabels = ['subtotal' => 'Subtotal', 'discount' => 'Discount', 'net' => 'Net before tax', 'tax' => $taxLabel, 'total' => 'Total'];
@endphp

@section('content')
  <div class="draft-workspace" data-invoice-draft-preview data-portal-session-private data-draft-revision="{{ $draft->revision }}"
    data-template-revision="{{ $template['revision'] }}">
    <div class="draft-actions">
      <a class="draft-link" href="{{ route('admin.invoice-drafts.edit', ['draft' => $draft->id]) }}">Back to editing</a>
      <span class="draft-muted">Saved draft revision {{ $draft->revision }}</span>
    </div>

    <article class="template-paper draft-preview-paper" aria-labelledby="draft-preview-title"
      data-invoice-layout="{{ $template['layout'] }}" data-invoice-spacing="{{ $settings['spacing'] }}">
      <header class="sample-header">
        <div>
          <p class="sample-label draft-preview-status">Draft</p>
          <h2 id="draft-preview-title">{{ $settings['labels']['title'] }}</h2>
        </div>
        <p class="sample-muted">{{ $template['name'] }} · {{ $template['revision'] === 0 ? 'Default layout' : 'Published revision '.$template['revision'] }}</p>
      </header>

      <div class="sample-body">
        <dl class="sample-meta sample-facts">
          <div>
            <dt>Invoice number</dt>
            <dd>Unassigned</dd>
          </div>
          @foreach ($dates as $field => $label)
            <div>
              <dt>{{ $label }}</dt>
              <dd>
                @if ($document[$field] !== '')
                  <time datetime="{{ $document[$field] }}">{{ $document[$field] }}</time>
                @else
                  Not entered
                @endif
              </dd>
            </div>
          @endforeach
          <div>
            <dt>Currency</dt>
            <dd>{{ $display($document['currency']) }}</dd>
          </div>
        </dl>

        <div class="sample-parties">
          <div>
            <h3>Seller</h3>
            <p class="sample-muted">Business identity not configured.</p>
          </div>
          <div>
            <h3>Customer</h3>
            <p>{{ $display($document['customer_name']) }}</p>
            @if ($billingFields !== [])
              <dl class="sample-facts draft-preview-customer">
                @foreach ($billingFields as $field => $label)
                  <div>
                    <dt>{{ $label }}</dt>
                    <dd class="draft-text" data-draft-preview-field="{{ $field }}">{{ $document[$field] }}</dd>
                  </div>
                @endforeach
              </dl>
            @endif
          </div>
        </div>

        @if ($optionalFields !== [])
          <dl class="sample-optional sample-facts">
            @foreach ($optionalFields as $field => $label)
              <div data-draft-preview-optional="{{ $field }}">
                <dt>{{ $label }}</dt>
                @if ($field === 'service_period')
                  <dd>
                    @if ($document['service_start_date'] !== '')
                      From <time datetime="{{ $document['service_start_date'] }}">{{ $document['service_start_date'] }}</time>
                      @if ($document['service_end_date'] !== '')
                        through <time datetime="{{ $document['service_end_date'] }}">{{ $document['service_end_date'] }}</time>
                      @endif
                    @elseif ($document['service_end_date'] !== '')
                      Through <time datetime="{{ $document['service_end_date'] }}">{{ $document['service_end_date'] }}</time>
                    @else
                      Not entered
                    @endif
                  </dd>
                @else
                  <dd class="draft-text">{{ $display($document[$field]) }}</dd>
                @endif
              </div>
            @endforeach
          </dl>
        @endif

        <section class="sample-items" aria-labelledby="draft-preview-items-heading">
          <h3 id="draft-preview-items-heading">{{ $settings['labels']['lines'] }}</h3>
          @if ($document['items'] === [])
            <p class="sample-muted">No line items yet.</p>
          @else
            <ol class="draft-list" role="list">
              @foreach ($document['items'] as $item)
                <li class="sample-line" data-draft-preview-line>
                  <h4 class="draft-text">{{ $display($item['description']) }}</h4>
                  <dl class="sample-line-values sample-facts">
                    <div>
                      <dt>Quantity</dt>
                      <dd data-draft-preview-quantity>{{ $display($item['quantity']) }}</dd>
                    </div>
                    <div>
                      <dt>Unit</dt>
                      <dd data-draft-preview-unit>{{ $display($item['unit']) }}</dd>
                    </div>
                    <div>
                      <dt>Unit price</dt>
                      <dd data-draft-preview-unit-price>{{ $display($item['unit_price']) }}</dd>
                    </div>
                    @if ($calculation !== null)
                      <div>
                        <dt>Amount ({{ $calculation['currency'] }})</dt>
                        <dd data-draft-preview-line-amount>{{ $calculation['line_amounts'][$loop->index] }}</dd>
                      </div>
                    @endif
                  </dl>
                </li>
              @endforeach
            </ol>
          @endif
        </section>

        <section class="sample-totals" aria-labelledby="draft-preview-totals-heading" data-draft-preview-totals>
          <h3 class="sample-total" id="draft-preview-totals-heading">{{ $calculation === null ? 'Totals' : 'Totals in '.$calculation['currency'] }}</h3>
          @if ($calculation === null)
            <p class="sample-muted" data-draft-calculation-problem>{{ $calculationProblem }}</p>
          @else
            <p><span class="sample-muted">Calculation policy</span> <strong data-draft-calculation-policy>{{ $calculation['policy_label'] }}</strong></p>
            <dl class="sample-facts">
              @foreach ($amountLabels as $key => $label)
                <div @if ($key === 'total') class="sample-total" @endif>
                  <dt>{{ $label }}</dt>
                  <dd data-draft-preview-total="{{ $key }}">{{ $calculation[$key] }}</dd>
                </div>
              @endforeach
            </dl>
          @endif
        </section>

        <section class="sample-terms" aria-labelledby="draft-preview-terms-heading">
          <h3 id="draft-preview-terms-heading">{{ $settings['labels']['terms'] }}</h3>
          <p class="sample-terms-value" data-draft-preview-terms>{{ $display($document['terms']) }}</p>
        </section>
      </div>
    </article>

    @if ($calculation !== null)
      <form method="POST" action="{{ route('admin.invoice-drafts.issue', ['draft' => $draft->id]) }}" class="workspace-panel" style="margin-top:1rem;display:flex;flex-wrap:wrap;gap:0.75rem;align-items:center;">
        @csrf
        <input type="hidden" name="issue_id" value="{{ \Illuminate\Support\Str::uuid()->toString() }}">
        <button type="submit" class="workspace-action">Issue invoice from draft</button>
      </form>
    @endif
  </div>
@endsection
