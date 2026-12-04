  <section class="workspace-panel finance-panel" id="finance-periods" aria-labelledby="finance-periods-heading">
    <h2 id="finance-periods-heading">Accounting periods</h2>
    <ul class="finance-list finance-records" role="list" tabindex="0" aria-label="Accounting periods">
      @foreach ($periods as $period)
        <li class="finance-record">
          <div class="finance-actions">
            <strong>{{ $period->period_key }}</strong>
            <span class="finance-chip" data-finance-status="{{ $period->status }}">{{ ucfirst($period->status) }}</span>
          </div>
          @if ($period->status !== 'closed')
            <form method="POST" action="{{ route('admin.finance.periods.close', $period->period_key) }}">
              @csrf
              <button class="workspace-action" type="submit" aria-label="Lock period {{ $period->period_key }}">Lock period</button>
            </form>
          @else
            <form class="finance-reopen" method="POST" action="{{ route('admin.finance.periods.reopen', $period->period_key) }}">
              @csrf
              <input class="workspace-field" name="reason" type="text" placeholder="Audit reason" aria-label="Audit reason to reopen {{ $period->period_key }}" maxlength="255" required>
              <button class="workspace-action" type="submit" aria-label="Reopen period {{ $period->period_key }}">Reopen</button>
            </form>
          @endif
        </li>
      @endforeach
    </ul>
  </section>
