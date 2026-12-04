@php($reportScope = ['currency' => $report['currency'], 'from' => $report['from'], 'to' => $report['to']])

<section class="workspace-panel finance-panel finance-report-cover" aria-labelledby="finance-report-heading">
  <div class="finance-panel-heading">
    <div>
      <h2 id="finance-report-heading">{{ $report['company'] }} financial statements</h2>
      <p class="finance-muted">{{ $report['from'] }} to {{ $report['to'] }} · {{ $report['currency'] }}</p>
    </div>
    <a class="workspace-action workspace-action--primary" href="{{ route('admin.finance.reports.pdf', $reportScope) }}">Download report PDF</a>
  </div>
  <dl class="finance-report-metrics">
    @foreach ($report['metrics'] as [$label, $amount])
      <div>
        <dt>{{ $label }}</dt>
        <dd>{{ $amount }} <span>{{ $report['currency'] }}</span></dd>
      </div>
    @endforeach
  </dl>
</section>

<section class="workspace-panel finance-panel" aria-labelledby="finance-report-filter-heading">
  <h2 id="finance-report-filter-heading">Report period</h2>
  <form class="finance-report-filters" method="GET" action="{{ $sectionUrl('reports') }}">
    <label>
      <span class="workspace-label">Start date</span>
      <input class="workspace-field" type="date" name="from" value="{{ $report['from'] }}" required>
    </label>
    <label>
      <span class="workspace-label">End date</span>
      <input class="workspace-field" type="date" name="to" value="{{ $report['to'] }}" required>
    </label>
    <label>
      <span class="workspace-label">Currency</span>
      <select class="workspace-field" name="currency">
        @foreach ($currencies as $option)
          <option value="{{ $option }}" @selected($option === $currency)>{{ $option }}</option>
        @endforeach
      </select>
    </label>
    <button class="workspace-action" type="submit">Apply filters</button>
  </form>
</section>

<div class="finance-statement-grid">
  @foreach ($report['statements'] as $statement)
    @php($slug = \Illuminate\Support\Str::slug($statement['title']))
    <section class="workspace-panel finance-panel finance-statement" data-statement="{{ $slug }}" aria-labelledby="finance-{{ $slug }}-heading">
      <div class="finance-panel-heading">
        <div>
          <h2 id="finance-{{ $slug }}-heading">{{ $statement['title'] }}</h2>
          <p class="finance-muted">{{ $statement['detail'] }}</p>
        </div>
      </div>
      <div class="finance-table-scroll" tabindex="0" role="region" aria-labelledby="finance-{{ $slug }}-heading">
        <table class="finance-statement-table">
          <thead>
            <tr>
              @foreach ($statement['columns'] as $column)
                <th scope="col">{{ $column }}</th>
              @endforeach
            </tr>
          </thead>
          <tbody>
            @foreach ($statement['rows'] as $row)
              <tr @class(['finance-statement-total' => $row['total']])>
                @foreach ($row['cells'] as $cell)
                  @if ($loop->first)
                    <th scope="row">{{ $cell }}</th>
                  @else
                    <td>{{ $cell }}</td>
                  @endif
                @endforeach
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </section>
  @endforeach
</div>

<section class="workspace-panel finance-panel" aria-labelledby="finance-report-notes-heading">
  <h2 id="finance-report-notes-heading">Reporting basis</h2>
  @foreach ($report['notes'] as $note)
    <p class="finance-muted">{{ $note }}</p>
  @endforeach
  <div class="finance-actions">
    <a class="workspace-action" href="{{ $sectionUrl('journals') }}">Journal register</a>
    <a class="workspace-action" href="{{ $sectionUrl('periods') }}">Accounting periods</a>
    <form method="POST" action="{{ route('admin.finance.exports.create') }}">
      @csrf
      <button class="workspace-action" type="submit">Export ledger summary CSV</button>
    </form>
  </div>
</section>
