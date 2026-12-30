<div class="finance-pies" id="finance-income-expenses">
  @php
    $pieDefinitions = [
      'income' => ['Income', 'Posted revenue by month', ['#d4f54f', '#79c6a5', '#91a950', '#8eb8db', '#cbb55f', '#789080']],
      'expenses' => ['Expenses', 'Posted expenses by month', ['#f0ac9c', '#e0bf72', '#b8a4de', '#83b6c4', '#c88378', '#91847c']],
    ];
    $pies = array_intersect_key($pieDefinitions, array_flip($pieKeys ?? ['income', 'expenses']));
  @endphp
  @foreach ($pies as $key => [$title, $description, $colors])
    @php
      $chart = $incomeAndExpenses[$key] ?? ['total' => '0.00', 'adjustments' => '0.00', 'net' => '0.00', 'months' => []];
      $months = $chart['months'];
      $slices = $months;
      arsort($slices, SORT_NUMERIC);
      $showAllMonths = count($slices) > count($colors);
      if ($showAllMonths) {
          $slices = array_slice($slices, 0, count($colors) - 1, true)
              + ['other' => array_sum(array_slice($slices, count($colors) - 1))];
      }

      $stops = [];
      $previous = 0;
      foreach (array_values($slices) as $index => $amount) {
          $end = $index === count($slices) - 1 ? 100 : $previous + 100 * ($amount / $chart['total']);
          $stops[] = sprintf('%s %.6F%% %.6F%%', $colors[$index], $previous, $end);
          $previous = $end;
      }
      $monthLabel = static fn (string $month): string => \Carbon\CarbonImmutable::createFromFormat('!Y-m', $month)->format('M Y');
    @endphp

    <section class="workspace-panel finance-panel finance-pie-card" aria-labelledby="finance-{{ $key }}-heading" data-finance-pie="{{ $key }}">
      <div class="finance-panel-heading">
        <div>
          <h2 id="finance-{{ $key }}-heading">{{ $title }}</h2>
          <p class="finance-muted">{{ $description }}</p>
        </div>
        <span class="finance-chip">All posted dates</span>
      </div>

      @if ($slices === [])
        <p class="finance-empty finance-pie-empty">No posted {{ strtolower($title) }} yet.</p>
      @else
        <figure class="finance-pie-figure">
          <div class="finance-pie" data-pie="{{ $title }}" data-currency="{{ $currency }}" aria-label="{{ $title }} by month" style="--finance-pie-fill: conic-gradient({{ implode(', ', $stops) }})">
            <div class="finance-pie-total">
              <span>{{ (float) $chart['adjustments'] > 0 ? 'Gross total' : 'Posted total' }}</span>
              <strong>{{ number_format($chart['total'], 2) }}</strong>
              <span>{{ $currency }}</span>
            </div>
          </div>
          <ul class="finance-list finance-pie-legend" aria-label="{{ $title }} by month" role="list">
            @foreach ($slices as $month => $amount)
              <li data-slice="{{ $amount }}">
                <span class="finance-pie-swatch" style="--finance-pie-color: {{ $colors[$loop->index] }}" aria-hidden="true"></span>
                <span>{{ $month === 'other' ? 'Other months' : $monthLabel($month) }}</span>
                <strong>{{ number_format($amount, 2) }}</strong>
              </li>
            @endforeach
          </ul>
        </figure>
      @endif

      @if ((float) $chart['adjustments'] > 0)
        <dl class="finance-pie-adjustments">
          <div><dt>Adjustments</dt><dd>−{{ number_format($chart['adjustments'], 2) }} {{ $currency }}</dd></div>
          <div><dt>Net {{ strtolower($title) }}</dt><dd>{{ number_format($chart['net'], 2) }} {{ $currency }}</dd></div>
        </dl>
      @endif

      @if ($showAllMonths)
        <details class="finance-chart-data">
          <summary>View all months</summary>
          <table aria-label="{{ $title }} by month">
            <thead><tr><th scope="col">Month</th><th scope="col">Amount ({{ $currency }})</th></tr></thead>
            <tbody>
              @foreach (array_reverse($months, true) as $month => $amount)
                <tr><th scope="row">{{ $monthLabel($month) }}</th><td>{{ number_format($amount, 2) }}</td></tr>
              @endforeach
            </tbody>
          </table>
        </details>
      @endif
    </section>
  @endforeach
</div>
