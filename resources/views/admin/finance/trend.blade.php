<section class="workspace-panel finance-panel finance-trend" id="finance-trend" aria-labelledby="finance-trend-heading">
  <div class="finance-panel-heading">
    <div>
      <h2 id="finance-trend-heading">Cash balance trend</h2>
      <p class="finance-muted">Posted cash and bank balances through {{ now()->format('M j, Y') }}.</p>
    </div>
    @if ($currency !== null)
      <div class="finance-chart-controls">
        <nav class="finance-tabs finance-ranges" aria-label="Cash balance date range">
          @foreach (['1d' => '1D', '1w' => '1W', '1m' => '1M', '3m' => '3M', '6m' => '6M', '1y' => '1Y'] as $key => $label)
            <a href="{{ route('admin.finance.index', ['currency' => $currency, 'range' => $key, 'activity' => $activity]) }}#finance-trend"
              @if ($range === $key) aria-current="page" @endif>{{ $label }}</a>
          @endforeach
        </nav>
        @if (count($summary) > 1)
          <details class="finance-currencies" data-finance-disclosure>
            <summary class="workspace-action" aria-label="Chart currency {{ $currency }}">{{ $currency }}</summary>
            <div class="finance-input-menu">
              @foreach (array_keys($summary) as $option)
                <a href="{{ route('admin.finance.index', ['currency' => $option, 'range' => $range, 'activity' => $activity]) }}#finance-trend"
                  @if ($currency === $option) aria-current="true" @endif>{{ $option }}</a>
              @endforeach
            </div>
          </details>
        @else
          <span class="finance-chip">{{ $currency }}</span>
        @endif
      </div>
    @endif
  </div>

  @if ($cashTrend === [])
    <p class="finance-empty finance-chart-empty">No posted cash activity to chart.</p>
  @else
    <figure class="finance-chart" data-finance-chart="{{ $currency }}">
      <p class="sr-only" id="finance-chart-help">Use the left and right arrow keys to compare balances.</p>
      <div class="finance-chart-plot" data-finance-plot role="group" aria-label="Interactive cash balance chart"
        aria-describedby="finance-chart-help" hidden>
        <canvas aria-hidden="true"></canvas>
        <div class="finance-chart-tooltip" data-finance-tooltip aria-hidden="true" hidden>
          <span data-finance-tooltip-date></span>
          <strong data-finance-tooltip-value></strong>
        </div>
      </div>
      <p class="sr-only" data-finance-chart-announcement role="status"></p>
      <details class="finance-chart-data">
        <summary>Balance data</summary>
        <table>
          <thead><tr><th scope="col">Date</th><th scope="col">Balance ({{ $currency }})</th></tr></thead>
          <tbody>
            @foreach ($cashTrend as $point)
              <tr data-finance-point data-month="{{ $point['month'] }}" data-label="{{ $point['label'] }}" data-balance="{{ $point['amount'] }}">
                <th scope="row">{{ $point['label'] }}</th><td>{{ number_format((float) $point['amount'], 2) }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </details>
    </figure>
  @endif
</section>
