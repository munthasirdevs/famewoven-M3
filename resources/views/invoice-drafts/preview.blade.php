@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Draft preview')
@section('header_title', 'Draft preview')

@include('invoice-drafts.styles')
@include('invoice-templates.sample-styles')

@php
  $document = $draft->document;
  $settings = $template['settings'];
  $display = static fn (string $value): string => trim($value) === '' ? 'Not entered' : $value;
  $optionalFields = array_intersect_key(['project_reference' => 'Project reference', 'notes' => 'Notes'], array_flip($settings['optional_fields']));
  $dates = ['issue_date' => 'Issue date', 'due_date' => 'Due date'];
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
          </div>
        </div>

        @if ($optionalFields !== [])
          <dl class="sample-optional sample-facts">
            @foreach ($optionalFields as $field => $label)
              <div data-draft-preview-optional="{{ $field }}">
                <dt>{{ $label }}</dt>
                <dd class="draft-text">{{ $display($document[$field]) }}</dd>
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
                      <dt>Unit price</dt>
                      <dd data-draft-preview-unit-price>{{ $display($item['unit_price']) }}</dd>
                    </div>
                  </dl>
                </li>
              @endforeach
            </ol>
          @endif
        </section>

        <section class="sample-totals" aria-labelledby="draft-preview-totals-heading" data-draft-preview-totals>
          <h3 class="sample-total" id="draft-preview-totals-heading">Totals</h3>
          <p class="sample-muted">Totals are unavailable until an invoice calculation policy is approved.</p>
        </section>

        <section class="sample-terms" aria-labelledby="draft-preview-terms-heading">
          <h3 id="draft-preview-terms-heading">{{ $settings['labels']['terms'] }}</h3>
          <p class="sample-terms-value" data-draft-preview-terms>{{ $display($document['terms']) }}</p>
        </section>
      </div>
    </article>
  </div>
@endsection
