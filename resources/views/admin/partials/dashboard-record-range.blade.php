@if ($dateRange)
  <div class="workspace-panel mb-4 flex flex-wrap items-center justify-between gap-3 text-sm" data-dashboard-record-range>
    <p>
      {{ ($dateRangeAppliesToRecords ?? true) ? 'Showing records from' : 'Dashboard date range' }}
      <time datetime="{{ $dateRange->start->toDateString() }}">{{ $dateRange->start->format('M j, Y') }}</time>
      through <time datetime="{{ $dateRange->lastDay()->toDateString() }}">{{ $dateRange->lastDay()->format('M j, Y') }}</time>,
      inclusive, in {{ $dateRange->start->timezoneName }}.
    </p>
    <a class="workspace-action" href="{{ route('admin.dashboard', $dateRange->destinationParameters()) }}" data-dashboard-return>Back to dashboard</a>
  </div>
@endif
