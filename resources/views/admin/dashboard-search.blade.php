@extends('admin.layouts.app')

@section('title', 'Dashboard search')
@section('header_title', 'Dashboard search')

@section('content')
  <div class="grid gap-4">
    @if ($dashboardDateRange)
      @include('admin.partials.dashboard-record-range', ['dateRange' => $dashboardDateRange])
    @else
      <div><a class="workspace-action" href="{{ route('admin.dashboard', $dashboardSearchReturnParameters) }}">Back to dashboard</a></div>
    @endif

    @include('admin.partials.dashboard-search-form', ['heading' => 'Search again'])

    <div class="grid gap-4" data-portal-session-private>
      @foreach ($dashboardSearchResults as $group)
        <section class="workspace-panel" aria-labelledby="dashboard-search-group-{{ $loop->index }}">
          <h2 id="dashboard-search-group-{{ $loop->index }}" class="text-lg font-bold">{{ $group['label'] }}</h2>
          @if (! $group['available'])
            <p class="workspace-empty mt-3">This source is temporarily unavailable. Try searching again.</p>
          @elseif ($group['records'] === [])
            <p class="workspace-empty mt-3">No matching records.</p>
          @else
            <ul class="mt-3 divide-y divide-white/10" role="list">
              @foreach ($group['records'] as $record)
                <li>
                  <a class="block py-3 break-words hover:underline" href="{{ $record['href'] }}">
                    <span class="block font-semibold">{{ $record['title'] }}</span>
                    @if ($record['context'] !== '')
                      <span class="block text-sm text-[#AAB6A2]">{{ $record['context'] }}</span>
                    @endif
                  </a>
                </li>
              @endforeach
            </ul>
          @endif
        </section>
      @endforeach
    </div>
  </div>
@endsection
