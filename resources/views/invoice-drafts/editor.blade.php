@include('invoice-drafts.styles')
@include('invoices.sheet-styles')

@push('scripts')
  <script src="{{ asset('js/invoice-drafts.js') }}" defer></script>
@endpush

@php
  $document = $draft->document;
  $draftRoute = $draft->id === null ? null : ['draft' => $draft->id];
  $draftStoreUrl = route('admin.invoice-drafts.store');
  $draftSaveUrl = $draftRoute === null ? null : route('admin.invoice-drafts.autosave', $draftRoute);
  $savedPolicy = $document['calculation_policy'];
  $amountLabels = ['subtotal' => 'Subtotal', 'discount' => 'Discount', 'tax' => 'Tax', 'total' => 'Total due'];
@endphp

  <div class="draft-workspace" data-invoice-draft-editor data-portal-session-private data-draft-revision="{{ $draft->revision }}"
    @if ($draftRoute === null) data-draft-store-url="{{ $draftStoreUrl }}" data-draft-creation-id="{{ $creationId }}"
    @else data-draft-save-url="{{ $draftSaveUrl }}"
      data-draft-conflict-url="{{ route('admin.invoice-drafts.conflicts.show', $draftRoute + ['save' => 'SAVE-ID']) }}"
    @endif>

    @include('invoice-drafts.entry-options', ['entryType' => 'income', 'paymentForm' => 'invoice-issue-form'])

    <div class="invoice-editor-bar">
      <div class="invoice-editor-toolbar">
        <div class="invoice-editor-themes" role="group" aria-label="Invoice appearance">
          @foreach (['light' => 'Light mode', 'dark' => 'Dark mode'] as $theme => $label)
            <button class="workspace-action" type="button" data-invoice-theme-option="{{ $theme }}"
              aria-pressed="{{ $document['invoice_theme'] === $theme ? 'true' : 'false' }}" disabled>{{ $label }}</button>
          @endforeach
        </div>
      </div>
      <div class="invoice-editor-toolbar">
        <p class="draft-feedback" role="status" aria-atomic="true" tabindex="-1" data-draft-status
          data-draft-state="{{ $draftRoute === null ? 'new' : 'saved' }}">{{ $draftRoute === null ? 'Unsaved' : 'Saved' }}</p>
        <div class="draft-actions">
          <button class="workspace-action" type="button" data-draft-save disabled>Save draft</button>
          @if ($draftRoute === null)
            <button class="workspace-action" type="button" data-draft-preview-link disabled>Preview</button>
          @else
            <a class="workspace-action" href="{{ route('admin.invoice-drafts.preview', $draftRoute) }}" target="_blank" rel="noopener"
              data-draft-preview-link>Preview<span class="sr-only"> saved draft</span></a>
          @endif
          <button class="workspace-action workspace-action--primary" type="button" data-draft-create-invoice disabled>Create invoice</button>
        </div>
      </div>
      <div class="draft-actions">
        <button class="workspace-action" type="button" data-draft-retry hidden>Retry save</button>
        <a class="workspace-action" target="_blank" rel="noopener" data-draft-conflict-link hidden>Review conflict in a new tab</a>
        <a class="workspace-action" href="{{ route($portal->routeName('login')) }}" data-draft-sign-in hidden>Sign in</a>
      </div>
      <p class="draft-muted" data-draft-pending-conflict hidden>Changes made after this save started remain on this page. Keep it open while reviewing the saved versions.</p>
      <div class="draft-validation" role="alert" data-draft-errors hidden><ul data-draft-error-list></ul></div>
      @if ($errors->any())
        <div class="draft-validation" role="alert">
          <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
      @endif
      <noscript><p class="draft-muted">Enable JavaScript to edit the invoice and save the draft.</p></noscript>
    </div>

    <form class="invoice-sheet" method="POST" action="{{ $draftSaveUrl ?? $draftStoreUrl }}"
      autocomplete="off" aria-labelledby="draft-details-heading" data-invoice-theme="{{ $document['invoice_theme'] }}" data-draft-form>
      @csrf
      @method('PATCH')
      <fieldset class="draft-fieldset invoice-sheet-body" aria-labelledby="draft-details-heading" data-draft-inputs disabled>
        <input type="hidden" name="invoice_theme" data-draft-field="invoice_theme" value="{{ $document['invoice_theme'] }}">
        <input type="hidden" name="layout" data-draft-field="layout" value="{{ $document['layout'] }}">

        @include('invoices.sheet-brand', ['sheetTitleId' => 'draft-details-heading'])

        <div class="invoice-sheet-meta">
          @include('invoice-drafts.field', [
            'name' => 'invoice_number', 'label' => 'Invoice no.', 'max' => 50,
            'value' => $document['invoice_number'] === '' ? $suggestedInvoiceNumber : $document['invoice_number'],
            'suggestion' => $document['invoice_number'] === '' ? $suggestedInvoiceNumber : null,
          ])
          @include('invoice-drafts.field', ['name' => 'issue_date', 'label' => 'Issue date', 'type' => 'date'])
          @include('invoice-drafts.field', ['name' => 'due_date', 'label' => 'Due date', 'type' => 'date'])
        </div>

        <div class="invoice-sheet-pair" data-draft-billing>
          <section aria-labelledby="draft-billing-heading">
            <h3 id="draft-billing-heading">Billed to</h3>
            <div class="invoice-sheet-box">
              @include('invoice-drafts.field', ['name' => 'customer_name', 'label' => 'Client / company name', 'max' => 255])
              @include('invoice-drafts.field', ['name' => 'customer_billing_address', 'label' => 'Billing address', 'rows' => 2, 'max' => 1000])
              <div class="invoice-sheet-split">
                @include('invoice-drafts.field', ['name' => 'customer_contact_name', 'label' => 'Contact name', 'max' => 255])
                @include('invoice-drafts.field', ['name' => 'customer_billing_email', 'label' => 'Billing email', 'type' => 'email', 'max' => 254])
              </div>
              @include('invoice-drafts.field', ['name' => 'customer_tax_id', 'label' => 'Customer tax ID', 'max' => 80])
            </div>
          </section>
          <section aria-labelledby="draft-project-heading">
            <h3 id="draft-project-heading">Project details</h3>
            <div class="invoice-sheet-box">
              @include('invoice-drafts.field', ['name' => 'project_reference', 'label' => 'Project name / reference', 'max' => 100])
              <div class="invoice-sheet-split">
                @include('invoice-drafts.field', ['name' => 'currency', 'label' => 'Currency', 'max' => 3])
                @include('invoice-drafts.field', ['name' => 'customer_reference', 'label' => 'PO / client ref.', 'max' => 100])
              </div>
              <div class="invoice-sheet-split">
                @include('invoice-drafts.field', ['name' => 'service_start_date', 'label' => 'Service start date', 'type' => 'date'])
                @include('invoice-drafts.field', ['name' => 'service_end_date', 'label' => 'Service end date', 'type' => 'date'])
              </div>
              @include('invoice-drafts.field', ['name' => 'terms', 'label' => 'Payment terms', 'rows' => 2, 'max' => 1500])
            </div>
          </section>
        </div>

        <section class="invoice-sheet-lines" aria-labelledby="draft-lines-heading">
          <h3 id="draft-lines-heading">Line items</h3>
          <p class="sr-only" id="draft-decimal-help">Use a decimal point for fractions, such as 2.5.</p>
          <ol class="draft-list" role="list" data-draft-lines>
            @foreach ($document['items'] as $item)
              @include('invoice-drafts.line', ['item' => $item, 'number' => $loop->iteration, 'lineAmount' => $calculation['line_amounts'][$loop->index] ?? null])
            @endforeach
          </ol>
          <p class="draft-muted" data-draft-empty @if ($document['items'] !== []) hidden @endif>No line items yet.</p>
          <div class="draft-actions">
            <button class="workspace-action" type="button" data-draft-add-line>Add line item</button>
            <span class="draft-muted" data-draft-line-limit hidden>Maximum of 100 line items reached.</span>
          </div>
          <template data-draft-line-template>
            @include('invoice-drafts.line', ['item' => ['id' => '', 'description' => '', 'quantity' => '', 'unit' => '', 'unit_price' => ''], 'number' => ''])
          </template>
        </section>

        <div class="invoice-sheet-pair invoice-sheet-bottom">
          <div class="invoice-sheet-body">
            <section aria-labelledby="draft-payment-heading">
              <h3 id="draft-payment-heading">Payment details</h3>
              <div class="invoice-sheet-box">
                @include('invoice-drafts.field', ['name' => 'payment_platform', 'label' => 'Bank / platform', 'max' => 160])
                @include('invoice-drafts.field', ['name' => 'payment_account_name', 'label' => 'Account holder name', 'max' => 160])
                @include('invoice-drafts.field', ['name' => 'payment_account_reference', 'label' => 'Account no. / IBAN / email', 'max' => 180])
              </div>
            </section>
            <section aria-labelledby="draft-notes-heading">
              <h3 id="draft-notes-heading">Notes / terms</h3>
              <div class="invoice-sheet-box">
                @include('invoice-drafts.field', ['name' => 'notes', 'label' => 'Notes', 'rows' => 3, 'max' => 2000])
              </div>
            </section>
          </div>
          <section class="invoice-sheet-amounts" aria-labelledby="draft-calculation-heading">
            <h3 id="draft-calculation-heading">Totals</h3>
            <dl class="invoice-sheet-totals">
              @foreach ($amountLabels as $key => $label)
                <div @class(['invoice-sheet-total' => $key === 'total'])>
                  <dt>{{ $label }}</dt>
                  <dd data-invoice-total="{{ $key }}">{{ $calculation === null ? '—' : $calculation[$key].' '.$calculation['currency'] }}</dd>
                </div>
              @endforeach
            </dl>
            <div class="invoice-sheet-box">
              <label class="invoice-sheet-field">
                <span>Calculation policy</span>
                <select class="workspace-field" name="calculation_policy" data-draft-field="calculation_policy">
                  <option value="">None selected</option>
                  @if ($savedPolicy !== '' && ! array_key_exists($savedPolicy, $calculationPolicies))
                    <option value="{{ $savedPolicy }}" selected>Saved policy unavailable ({{ $savedPolicy }})</option>
                  @endif
                  @foreach ($calculationPolicies as $id => $label)
                    <option value="{{ $id }}" @selected($savedPolicy === (string) $id)>{{ $label }}</option>
                  @endforeach
                </select>
              </label>
              <div class="invoice-sheet-split">
                <label class="invoice-sheet-field">
                  <span>Discount type</span>
                  <select class="workspace-field" name="discount_kind" data-draft-field="discount_kind">
                    @foreach (['' => 'None selected', 'fixed' => 'Fixed amount', 'percent' => 'Percentage'] as $kind => $label)
                      <option value="{{ $kind }}" @selected($document['discount_kind'] === $kind)>{{ $label }}</option>
                    @endforeach
                  </select>
                </label>
                @include('invoice-drafts.field', ['name' => 'discount_value', 'label' => 'Discount value', 'max' => 19, 'decimal' => true])
              </div>
              <p class="invoice-sheet-note" data-invoice-calculation-problem>{{ $calculationProblem }}</p>
            </div>
          </section>
        </div>

        <div class="invoice-sheet-signatures">
          @include('invoice-drafts.field', ['name' => 'prepared_by', 'label' => 'Invoice prepared by', 'max' => 160])
          @include('invoice-drafts.field', ['name' => 'authorized_by', 'label' => 'Authorized by', 'max' => 160])
        </div>

        @include('invoices.sheet-footer')
      </fieldset>
    </form>

    <form method="POST" id="invoice-issue-form" action="{{ $draftRoute === null ? $draftStoreUrl : route('admin.invoice-drafts.issue', $draftRoute) }}" data-invoice-issue-form hidden>
      @csrf
      <input type="hidden" name="issue_id" value="{{ \Illuminate\Support\Str::uuid()->toString() }}">
      <input type="hidden" name="draft_revision" value="{{ $draft->revision }}">
    </form>


    @if ($draftConflicts?->total() > 0)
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

