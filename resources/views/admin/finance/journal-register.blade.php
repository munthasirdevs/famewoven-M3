  <section class="workspace-panel finance-panel" id="finance-journals" aria-labelledby="finance-journals-heading">
    <h2 id="finance-journals-heading">Posted journals</h2>
    @if ($journals->isEmpty())
      <p class="finance-empty">No posted journals yet.</p>
    @else
      <ul class="finance-list finance-records" role="list" tabindex="0" aria-label="Latest posted journals">
        @foreach ($journals as $journal)
          <li class="finance-record">
            <div>
              <strong>{{ $journal->description }}</strong>
              <p class="finance-muted">{{ $journal->journal_number }}</p>
            </div>
            <div class="finance-record-controls">
              <time class="finance-muted" datetime="{{ $journal->entry_date }}">{{ $journal->entry_date }}</time>
              <span class="finance-chip">{{ $journal->original_currency }}</span>
            </div>
          </li>
        @endforeach
      </ul>
    @endif
  </section>
