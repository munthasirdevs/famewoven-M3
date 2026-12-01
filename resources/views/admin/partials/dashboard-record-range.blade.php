@if ($dateRange)
  <p class="workspace-panel mb-4 text-sm" data-dashboard-record-range>
    Showing records from <time datetime="{{ $dateRange->start->toDateString() }}">{{ $dateRange->start->format('M j, Y') }}</time>
    through <time datetime="{{ $dateRange->lastDay()->toDateString() }}">{{ $dateRange->lastDay()->format('M j, Y') }}</time>,
    inclusive, in {{ $dateRange->start->timezoneName }}.
  </p>
@endif
