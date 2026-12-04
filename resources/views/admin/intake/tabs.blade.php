@php
  $rangeParameters = $dashboardDateRange?->destinationParameters() ?? [];
  $tabs = $intake === 'Creators' ? [
    'admin.creators.index' => 'Creator applications',
    'admin.creators.access' => 'Influencer portal access',
  ] : [
    'admin.strategy-calls.index' => 'Strategy inquiries',
    'admin.strategy-calls.access' => 'Client portal access',
    'admin.strategy-calls.partner-access' => 'Partner portal access',
  ];
@endphp

<nav class="flex flex-wrap gap-2" aria-label="{{ $intake }} intake views">
  @foreach ($tabs as $name => $label)
    @php($current = request()->routeIs($name) || ($name === 'admin.strategy-calls.index' && request()->routeIs('admin.strategy-calls.legacy-index')))
    <a @class(['workspace-action', 'workspace-action--primary' => $current]) href="{{ route($name, $rangeParameters) }}"
      @if ($current) aria-current="page" @endif>{{ $label }}</a>
  @endforeach
</nav>
