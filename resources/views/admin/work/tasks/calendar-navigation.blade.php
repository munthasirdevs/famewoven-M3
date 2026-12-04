@php
  $month = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $calendarMonth, 'UTC');
  $monthFilters = ['view' => 'calendar'] + array_diff_key($taskFilters, ['month' => true]);
@endphp

<section class="workspace-panel work-ui-panel work-ui-calendar-controls" aria-labelledby="work-calendar-month-heading">
  <div>
    <h2 id="work-calendar-month-heading">{{ $month->format('F Y') }}</h2>
    <p class="work-muted">Timed deadlines are shown in UTC.</p>
  </div>
  <form class="work-actions work-calendar-picker-form" method="GET" action="{{ route('admin.work.tasks.index') }}" aria-label="Choose calendar month">
    @foreach ($monthFilters as $name => $value)
      <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <div class="work-calendar-picker">
      <label class="workspace-label" for="work-calendar-month">Month</label>
      <input class="workspace-field" id="work-calendar-month" name="month" type="month" value="{{ $calendarMonth }}" required>
    </div>
    <button class="workspace-action" type="submit">Go to month</button>
  </form>
  <nav class="work-actions" aria-label="Calendar months">
    @if ($previousMonth)
      <a class="workspace-action" href="{{ route('admin.work.tasks.index', $monthFilters + ['month' => $previousMonth]) }}">Previous month</a>
    @endif
    @if ($nextMonth)
      <a class="workspace-action" href="{{ route('admin.work.tasks.index', $monthFilters + ['month' => $nextMonth]) }}">Next month</a>
    @endif
  </nav>
</section>
