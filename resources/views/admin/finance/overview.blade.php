@php
  $metrics = $summary[$currency] ?? [];
@endphp

<div class="finance-overview" id="finance-balances">
  <div class="finance-stack finance-balance-stack">
    <section class="workspace-panel finance-panel finance-cash" aria-labelledby="finance-cash-heading">
      <div class="finance-panel-heading">
        <h2 id="finance-cash-heading">Cash balance</h2>
        @if ($currency !== null)
          <span class="finance-chip">{{ $currency }}</span>
        @endif
      </div>
      @if ($metrics !== [])
        <p class="finance-cash-value" data-finance-cash>{{ number_format($metrics['cash_balance'], 2) }}</p>
        <p class="finance-muted">Cash and bank · All posted dates</p>
      @else
        <p class="finance-empty">No posted ledger journals yet.</p>
      @endif
    </section>

    <section class="workspace-panel finance-panel finance-period" aria-labelledby="finance-current-period-heading">
      <div class="finance-panel-heading">
        <h2 id="finance-current-period-heading">Accounting period</h2>
        <span class="finance-chip" data-finance-status="{{ $currentPeriod->status }}">{{ ucfirst($currentPeriod->status) }}</span>
      </div>
      <div class="finance-panel-heading">
        <p class="finance-period-date">{{ now()->format('F Y') }}</p>
        @if (\App\Support\PageAccess::visible('admin.finance.section.periods'))<a class="finance-link" href="{{ $sectionUrl('periods') }}">Manage periods <span aria-hidden="true">↗</span></a>@endif
      </div>
    </section>
  </div>

  <section class="workspace-panel finance-panel finance-activity" id="finance-activity" aria-labelledby="finance-recent-heading">
    <div class="finance-panel-heading">
      <h2 id="finance-recent-heading">Recent journals</h2>
      @if (\App\Support\PageAccess::visible('admin.finance.section.journals'))<a class="finance-link" href="{{ $sectionUrl('journals') }}">View all <span aria-hidden="true">↗</span></a>@endif
    </div>
    <nav class="finance-tabs finance-ranges" aria-label="Recent journal activity">
      @foreach (['all' => 'All', 'in' => 'Cash in', 'out' => 'Cash out'] as $key => $label)
        <a href="{{ route('admin.finance.index', ['currency' => $currency, 'range' => $range, 'activity' => $key]) }}#finance-activity"
          @if ($activity === $key) aria-current="true" @endif>{{ $label }}</a>
      @endforeach
    </nav>
    @if ($journals->isEmpty())
      <p class="finance-empty">{{ $activity === 'all' ? 'No journal activity yet.' : 'No matching cash movements.' }}</p>
    @else
      <ul class="finance-list finance-journal-feed" role="list">
        @foreach ($journals as $journal)
          @php
            $movement = (float) $journal->cash_movement;
            $direction = $movement < 0 ? 'out' : ($movement > 0 ? 'in' : 'posted');
          @endphp
          <li data-cash-direction="{{ $direction }}">
            <span class="finance-activity-icon" aria-hidden="true">{{ $direction === 'in' ? '↗' : ($direction === 'out' ? '↙' : '·') }}</span>
            <div class="finance-activity-copy">
              <strong>{{ $journal->description }}</strong>
              <p class="finance-muted">{{ $journal->journal_number }} <span aria-hidden="true">·</span> <time datetime="{{ $journal->entry_date }}">{{ $journal->entry_date }}</time></p>
            </div>
            @if ($direction === 'posted')
              <span class="finance-muted finance-activity-status">Posted</span>
            @else
              <div class="finance-activity-value">
                <strong>{{ $movement > 0 ? '+' : '−' }}{{ number_format(abs($movement), 2) }}</strong>
                <span class="finance-muted">{{ $journal->original_currency }}</span>
              </div>
            @endif
          </li>
        @endforeach
      </ul>
    @endif
  </section>

  <section class="workspace-panel finance-panel finance-ledger" aria-labelledby="finance-breakdown-heading">
    <div class="finance-panel-heading">
      <h2 id="finance-breakdown-heading">Ledger breakdown</h2>
      @if (\App\Support\PageAccess::visible('admin.finance.section.reports'))<a class="finance-link" href="{{ $sectionUrl('reports') }}">View report <span aria-hidden="true">↗</span></a>@endif
    </div>
    @if ($metrics !== [])
      @include('admin.finance.ledger-metrics', ['metrics' => $metrics])
    @else
      <p class="finance-empty">Balances appear after journals are posted.</p>
    @endif
  </section>
</div>
