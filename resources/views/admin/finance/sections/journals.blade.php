<div class="finance-operations">
  <section class="workspace-panel finance-panel" id="finance-journal-entry" aria-labelledby="finance-journal-entry-heading">
    <div>
      <h2 id="finance-journal-entry-heading">Post a journal</h2>
      <p class="finance-muted">Total debits and credits must match.</p>
    </div>
    <form class="finance-stack" method="POST" action="{{ route('admin.finance.journals.store') }}" data-finance-rows>
      @csrf
      <div class="finance-fields">
        <label class="finance-field">
          <span class="workspace-label">Entry date</span>
          <input class="workspace-field" type="date" name="entry_date" value="{{ $oldValue('entry_date', now()->toDateString()) }}" required>
        </label>
        <label class="finance-field">
          <span class="workspace-label">Description</span>
          <input class="workspace-field" name="description" value="{{ $oldValue('description') }}" maxlength="255" required>
        </label>
      </div>
      <div class="finance-fields">
        <label class="finance-field">
          <span class="workspace-label">Original currency</span>
          <input class="workspace-field" name="original_currency" value="{{ $oldValue('original_currency', 'USD') }}" minlength="3" maxlength="3" required>
        </label>
        <label class="finance-field">
          <span class="workspace-label">Reporting currency</span>
          <input class="workspace-field" name="reporting_currency" value="{{ $oldValue('reporting_currency', 'USD') }}" minlength="3" maxlength="3" required>
        </label>
        <label class="finance-field">
          <span class="workspace-label">Exchange rate</span>
          <input class="workspace-field" type="number" name="fx_rate" value="{{ $oldValue('fx_rate', '1') }}" min="0.000001" step="any" required>
        </label>
      </div>
      <div class="finance-stack" data-finance-row-list>
        @php($lineCount = max(2, is_array(old('lines')) ? count(old('lines')) : 0))
        @for ($row = 0; $row < $lineCount; $row++)
          @include('admin.finance.journal-line', ['row' => $row, 'removable' => $row >= 2])
        @endfor
      </div>
      <template data-finance-row-template>
        @include('admin.finance.journal-line', ['row' => '__row__', 'removable' => true])
      </template>
      <div class="finance-actions">
        <button class="workspace-action workspace-action--primary" type="submit">Post journal</button>
        <button class="workspace-action" type="button" data-finance-add-row hidden>Add line</button>
      </div>
    </form>
  </section>
  <div class="finance-stack finance-section-side">
    @include('admin.finance.journal-register')
    <section class="workspace-panel finance-panel" aria-labelledby="finance-sync-heading">
      <div>
        <h2 id="finance-sync-heading">Invoice ledger events</h2>
        <p class="finance-muted">Post journals for outstanding invoice events.</p>
      </div>
      <div class="finance-actions">
        <form method="POST" action="{{ route('admin.finance.sync-invoices') }}">
          @csrf
          <button class="workspace-action" type="submit">Sync invoice events</button>
        </form>
        <a class="finance-link" href="{{ route('admin.invoices.index') }}">View invoices</a>
      </div>
    </section>
  </div>
</div>
