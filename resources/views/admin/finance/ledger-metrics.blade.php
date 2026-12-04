<dl class="finance-metrics">
  @foreach (['receivables' => 'Receivables', 'earned_revenue' => 'Earned revenue', 'deferred_revenue' => 'Deferred revenue', 'expenses' => 'Expenses'] as $key => $label)
    <div>
      <dt>{{ $label }}</dt>
      <dd>{{ number_format($metrics[$key], 2) }}</dd>
    </div>
  @endforeach
</dl>
