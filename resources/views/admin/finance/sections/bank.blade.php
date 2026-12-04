<div class="finance-operations">
  <section class="workspace-panel finance-panel" id="finance-bank-entry" aria-labelledby="finance-bank-entry-heading">
    <div>
      <h2 id="finance-bank-entry-heading">Import bank statement</h2>
      <p class="finance-muted">Use positive amounts for deposits and negative amounts for withdrawals.</p>
    </div>
    <form class="finance-stack" method="POST" action="{{ route('admin.finance.bank-imports.store') }}" data-finance-rows>
      @csrf
      <div class="finance-fields">
        <label class="finance-field">
          <span class="workspace-label">Bank account name</span>
          <input class="workspace-field" name="bank_account_name" value="{{ $oldValue('bank_account_name') }}" maxlength="120" required>
        </label>
        <label class="finance-field">
          <span class="workspace-label">Currency</span>
          <input class="workspace-field" name="currency" value="{{ $oldValue('currency', 'USD') }}" minlength="3" maxlength="3" required>
        </label>
        <label class="finance-field">
          <span class="workspace-label">Opening balance</span>
          <input class="workspace-field" name="opening_balance" type="number" value="{{ $oldValue('opening_balance') }}" step=".01" required>
        </label>
        <label class="finance-field">
          <span class="workspace-label">Closing balance</span>
          <input class="workspace-field" name="closing_balance" type="number" value="{{ $oldValue('closing_balance') }}" step=".01" required>
        </label>
      </div>
      <div class="finance-stack" data-finance-row-list>
        @php($rowCount = max(1, is_array(old('rows')) ? count(old('rows')) : 0))
        @for ($row = 0; $row < $rowCount; $row++)
          @include('admin.finance.bank-line', ['row' => $row, 'removable' => $row > 0])
        @endfor
      </div>
      <template data-finance-row-template>
        @include('admin.finance.bank-line', ['row' => '__row__', 'removable' => true])
      </template>
      <div class="finance-actions">
        <button class="workspace-action workspace-action--primary" type="submit">Import statement</button>
        <button class="workspace-action" type="button" data-finance-add-row hidden>Add transaction</button>
      </div>
    </form>
  </section>
  <div class="finance-stack finance-section-side">
    <section class="workspace-panel finance-panel" aria-labelledby="finance-imports-heading">
      <h2 id="finance-imports-heading">Recent statements</h2>
      @forelse ($imports as $import)
        <div class="finance-record">
          <div>
            <strong>{{ $import->bank_account_name }}</strong>
            <p class="finance-muted">Closing balance {{ $import->closing_balance }} {{ $import->currency }}</p>
          </div>
          <span class="finance-chip" data-finance-status="{{ $import->status }}">{{ ucfirst($import->status) }}</span>
        </div>
      @empty
        <p class="finance-empty">No bank statements imported yet.</p>
      @endforelse
    </section>
    <section class="workspace-panel finance-panel" aria-labelledby="finance-bank-lines-heading">
      <h2 id="finance-bank-lines-heading">Recent bank transactions</h2>
      @forelse ($bankLines as $line)
        <div class="finance-record">
          <div>
            <strong>{{ $line->description }}</strong>
            <p class="finance-muted">{{ $line->tx_date }} &middot; {{ $line->bank_account_name }} @if ($line->reference) &middot; {{ $line->reference }} @endif</p>
          </div>
          <div class="finance-record-controls">
            <strong>{{ $line->amount }} {{ $line->currency }}</strong>
            <span class="finance-chip" data-finance-status="{{ $line->reconcile_status }}">{{ ucfirst($line->reconcile_status) }}</span>
          </div>
        </div>
      @empty
        <p class="finance-empty">No bank transactions imported yet.</p>
      @endforelse
    </section>
  </div>
</div>
