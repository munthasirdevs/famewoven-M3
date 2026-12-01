@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Edit invoice draft')
@section('header_title', 'Edit invoice draft')

@include('invoice-drafts.styles')

@push('scripts')
  <script src="{{ asset('js/invoice-drafts.js') }}" defer></script>
@endpush

@php
  $document = $draft->document;
  $draftRoute = ['draft' => $draft->id];
  $fields = [
      'customer_name' => ['label' => 'Customer name', 'type' => 'text', 'max' => 255],
      'project_reference' => ['label' => 'Project reference', 'type' => 'text', 'max' => 100],
      'currency' => ['label' => 'Currency code', 'type' => 'text', 'max' => 3, 'hint' => 'Three letters, such as BDT.'],
      'issue_date' => ['label' => 'Issue date', 'type' => 'date'],
      'due_date' => ['label' => 'Due date', 'type' => 'date'],
  ];
  $billingFields = [
      'customer_contact_name' => ['label' => 'Contact name', 'type' => 'text', 'max' => 255],
      'customer_billing_email' => ['label' => 'Billing email', 'type' => 'email', 'max' => 254],
      'customer_tax_id' => ['label' => 'Customer tax ID', 'type' => 'text', 'max' => 80],
      'customer_reference' => ['label' => 'Customer reference', 'type' => 'text', 'max' => 100],
  ];
  $serviceDates = ['service_start_date' => 'Service start date', 'service_end_date' => 'Service end date'];
  $savedPolicy = $document['calculation_policy'];
  $discountKinds = ['' => 'None selected', 'fixed' => 'Fixed amount', 'percent' => 'Percentage'];
@endphp

@section('content')
  <div class="draft-workspace" data-invoice-draft-editor data-portal-session-private data-draft-revision="{{ $draft->revision }}"
    data-draft-save-url="{{ route('admin.invoice-drafts.autosave', $draftRoute) }}"
    data-draft-conflict-url="{{ route('admin.invoice-drafts.conflicts.show', $draftRoute + ['save' => 'SAVE-ID']) }}">
    <div class="draft-actions">
      <a class="draft-link" href="{{ route('admin.invoice-drafts.index') }}">Back to invoice drafts</a>
      <a class="workspace-action" href="{{ route('admin.invoice-drafts.preview', $draftRoute) }}" target="_blank" rel="noopener"
        data-draft-preview-link data-portal-session-private><span>Preview saved draft<span class="sr-only"> (opens in a new tab)</span></span></a>
      <a class="workspace-action" href="{{ route($portal->routeName('login')) }}" data-draft-sign-in hidden>Sign in</a>
    </div>

    <section class="workspace-panel draft-stack" aria-label="Draft save status">
      <p class="draft-feedback" role="status" aria-live="polite" aria-atomic="true" tabindex="-1" data-draft-status data-draft-state="saved">Saved</p>
      <div class="draft-actions">
        <button class="workspace-action" type="button" data-draft-retry hidden>Retry save</button>
        <a class="workspace-action" target="_blank" rel="noopener" data-draft-conflict-link hidden>Review conflict in a new tab</a>
      </div>
      <p class="draft-muted" data-draft-pending-conflict hidden>Changes made after this save started remain on this page. Keep it open while reviewing the saved versions.</p>
      <div class="draft-validation" role="alert" data-draft-errors hidden>
        <ul data-draft-error-list></ul>
      </div>
      <noscript><p class="draft-muted">Enable JavaScript to edit this draft and save changes automatically.</p></noscript>
    </section>

    <form class="workspace-panel draft-stack" method="POST" action="{{ route('admin.invoice-drafts.autosave', $draftRoute) }}"
      autocomplete="off" aria-labelledby="draft-details-heading" data-draft-form data-portal-session-private>
      @csrf
      @method('PATCH')
      <fieldset class="draft-fieldset draft-stack" aria-labelledby="draft-details-heading" data-draft-inputs disabled>
        <section class="draft-stack" aria-labelledby="draft-details-heading">
          <h2 id="draft-details-heading">Draft details</h2>
          <div class="draft-grid">
            @foreach ($fields as $name => $field)
              <div>
                <label class="workspace-label" for="draft-{{ $name }}">{{ $field['label'] }}</label>
                <input class="workspace-field" id="draft-{{ $name }}" type="{{ $field['type'] }}" name="{{ $name }}" data-draft-field="{{ $name }}"
                  value="{{ $document[$name] }}" @if (isset($field['max'])) maxlength="{{ $field['max'] }}" @endif
                  @if (isset($field['hint'])) aria-describedby="draft-{{ $name }}-hint" @endif>
                @isset($field['hint'])
                  <p class="draft-muted" id="draft-{{ $name }}-hint">{{ $field['hint'] }}</p>
                @endisset
              </div>
            @endforeach
            <div>
              <label class="workspace-label" for="draft-layout">Layout</label>
              <select class="workspace-field" id="draft-layout" name="layout" data-draft-field="layout">
                @foreach ($layouts as $layout => $name)
                  <option value="{{ $layout }}" @selected($document['layout'] === $layout)>{{ $name }}</option>
                @endforeach
              </select>
            </div>
          </div>
          <div class="draft-grid">
            <div>
              <label class="workspace-label" for="draft-terms">Terms</label>
              <textarea class="workspace-field draft-textarea" id="draft-terms" name="terms" data-draft-field="terms" maxlength="1500" rows="3">{{ "\n".$document['terms'] }}</textarea>
            </div>
            <div>
              <label class="workspace-label" for="draft-notes">Notes</label>
              <textarea class="workspace-field draft-textarea" id="draft-notes" name="notes" data-draft-field="notes" maxlength="2000" rows="3">{{ "\n".$document['notes'] }}</textarea>
            </div>
          </div>
        </section>

        <section class="draft-stack" aria-labelledby="draft-billing-heading" data-draft-billing>
          <h2 id="draft-billing-heading">Customer billing</h2>
          <div class="draft-grid">
            @foreach ($billingFields as $name => $field)
              <div>
                <label class="workspace-label" for="draft-{{ $name }}">{{ $field['label'] }}</label>
                <input class="workspace-field" id="draft-{{ $name }}" type="{{ $field['type'] }}" name="{{ $name }}" data-draft-field="{{ $name }}"
                  maxlength="{{ $field['max'] }}" value="{{ $document[$name] }}">
              </div>
            @endforeach
          </div>
          <div>
            <label class="workspace-label" for="draft-customer_billing_address">Billing address</label>
            <textarea class="workspace-field draft-textarea" id="draft-customer_billing_address" name="customer_billing_address"
              data-draft-field="customer_billing_address" maxlength="1000" rows="3">{{ "\n".$document['customer_billing_address'] }}</textarea>
          </div>
        </section>

        <section class="draft-stack" aria-labelledby="draft-service-period-heading">
          <h2 id="draft-service-period-heading">Service period</h2>
          <div class="draft-grid">
            @foreach ($serviceDates as $name => $label)
              <div>
                <label class="workspace-label" for="draft-{{ $name }}">{{ $label }}</label>
                <input class="workspace-field" id="draft-{{ $name }}" type="date" name="{{ $name }}" data-draft-field="{{ $name }}" value="{{ $document[$name] }}">
              </div>
            @endforeach
          </div>
        </section>

        <section class="draft-stack" aria-labelledby="draft-calculation-heading">
          <h2 id="draft-calculation-heading">Calculation policy and discount</h2>
          <div class="draft-grid">
            <div>
              <label class="workspace-label" for="draft-calculation_policy">Calculation policy</label>
              <select class="workspace-field" id="draft-calculation_policy" name="calculation_policy" data-draft-field="calculation_policy"
                @if ($calculationPolicies === []) aria-describedby="draft-calculation-policy-help" @endif>
                <option value="" @selected($savedPolicy === '')>None selected</option>
                @if ($savedPolicy !== '' && ! array_key_exists($savedPolicy, $calculationPolicies))
                  <option value="{{ $savedPolicy }}" selected>Saved policy unavailable ({{ $savedPolicy }})</option>
                @endif
                @foreach ($calculationPolicies as $id => $label)
                  <option value="{{ $id }}" @selected($savedPolicy === (string) $id)>{{ $label }}</option>
                @endforeach
              </select>
              @if ($calculationPolicies === [])
                <p class="draft-muted" id="draft-calculation-policy-help">No approved calculation policies are configured for this workspace.</p>
              @endif
            </div>
            <div>
              <label class="workspace-label" for="draft-discount_kind">Discount type</label>
              <select class="workspace-field" id="draft-discount_kind" name="discount_kind" data-draft-field="discount_kind">
                @foreach ($discountKinds as $kind => $label)
                  <option value="{{ $kind }}" @selected($document['discount_kind'] === $kind)>{{ $label }}</option>
                @endforeach
              </select>
            </div>
            <div>
              <label class="workspace-label" for="draft-discount_value">Discount value</label>
              <input class="workspace-field" id="draft-discount_value" type="text" name="discount_value" inputmode="decimal" maxlength="19"
                data-draft-field="discount_value" value="{{ $document['discount_value'] }}" aria-describedby="draft-discount-value-help">
              <p class="draft-muted" id="draft-discount-value-help">Enter a fixed amount in the invoice currency or a percentage such as 10 for 10%.</p>
            </div>
          </div>
        </section>

        <section class="draft-stack" aria-labelledby="draft-lines-heading">
          <div>
            <h2 id="draft-lines-heading">Line items</h2>
            <p class="draft-muted" id="draft-decimal-help">Use a decimal point for fractions, such as 2.5.</p>
          </div>
          <div class="draft-actions">
            <button class="workspace-action" type="button" data-draft-add-line>Add line item</button>
            <p class="draft-muted" data-draft-line-limit hidden>Maximum of 100 line items reached.</p>
          </div>
          <p class="workspace-empty" data-draft-empty @if ($document['items'] !== []) hidden @endif>No line items yet.</p>
          <ol class="draft-list" role="list" data-draft-lines>
            @foreach ($document['items'] as $item)
              @include('invoice-drafts.line', ['item' => $item, 'number' => $loop->iteration])
            @endforeach
          </ol>
          <template data-draft-line-template>
            @include('invoice-drafts.line', ['item' => ['id' => '', 'description' => '', 'quantity' => '', 'unit' => '', 'unit_price' => ''], 'number' => ''])
          </template>
        </section>
      </fieldset>
    </form>

    @if ($draftConflicts->total() > 0)
      <section class="workspace-panel draft-stack" aria-labelledby="draft-conflict-history-heading" data-draft-conflict-history data-portal-session-private>
        <h2 id="draft-conflict-history-heading">Saved conflicts</h2>
        @if ($draftConflicts->isEmpty())
          <a class="draft-link" href="{{ $draftConflicts->url(1) }}">Return to the first page of conflicts</a>
        @else
          <ul class="draft-list" role="list">
            @foreach ($draftConflicts as $savedConflict)
              @php
                $savedAt = \Carbon\CarbonImmutable::parse($savedConflict->created_at);
              @endphp
              <li class="draft-list-row">
                <a class="draft-link" href="{{ route('admin.invoice-drafts.conflicts.show', $draftRoute + ['save' => $savedConflict->save_id]) }}" target="_blank" rel="noopener"><span>Review conflict from <time datetime="{{ $savedAt->toIso8601String() }}">{{ $savedAt->format('M j, Y H:i:s T') }}</time><span class="sr-only"> (opens in a new tab)</span></span></a>
                <p class="draft-muted">Proposed from revision {{ $savedConflict->base_revision }}. Saved revision {{ $savedConflict->current_revision }}.</p>
              </li>
            @endforeach
          </ul>
          @if ($draftConflicts->hasPages())
            <nav class="draft-actions" aria-label="Conflict pages">
              @if ($draftConflicts->previousPageUrl())
                <a class="workspace-action" rel="prev" href="{{ $draftConflicts->previousPageUrl() }}">Previous page</a>
              @endif
              <span class="draft-muted">Page {{ $draftConflicts->currentPage() }} of {{ $draftConflicts->lastPage() }}</span>
              @if ($draftConflicts->nextPageUrl())
                <a class="workspace-action" rel="next" href="{{ $draftConflicts->nextPageUrl() }}">Next page</a>
              @endif
            </nav>
          @endif
        @endif
      </section>
    @endif
  </div>
@endsection
