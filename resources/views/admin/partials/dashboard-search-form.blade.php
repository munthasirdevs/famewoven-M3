@php
  $searchDates = $dashboardSearchReturnParameters
    ?? $dashboardDateRange?->destinationParameters()
    ?? (!empty($savedDashboardFilter) ? $dashboardPreferenceParameters : []);
@endphp

<form method="POST" action="{{ route('admin.dashboard.search', $searchDates) }}" role="search"
  aria-labelledby="dashboard-search-heading" class="workspace-panel grid gap-4" data-dashboard-search
  @if ($protectedOnDashboard ?? false) data-dashboard-protected @endif>
  @csrf
  <div>
    <h2 id="dashboard-search-heading" class="text-lg font-bold">{{ $heading }}</h2>
    <p id="dashboard-search-scope" class="mt-1 text-sm text-[#AAB6A2]">
      {{ $dashboardMode === 'editor' ? 'Search pending strategy inquiries and creator applications.' : 'Search strategy inquiries and creator applications.' }}
      @if ($dashboardDateRange) Results use the selected report dates. @endif
    </p>
  </div>
  <div>
    <label class="workspace-label" for="dashboard-search-query">Name, company, or creator handle</label>
    <input class="workspace-field" id="dashboard-search-query" name="dashboard_query" type="search" required
      minlength="2" maxlength="100" autocomplete="off" aria-describedby="dashboard-search-scope{{ $errors->has('dashboard_query') ? ' dashboard-search-error' : '' }}"
      @if ($errors->has('dashboard_query')) aria-invalid="true" @endif>
    @error('dashboard_query')
      <p id="dashboard-search-error" class="mt-1 text-sm text-[#FFB4AB]" role="alert">{{ $message }}</p>
    @enderror
  </div>
  <div class="flex flex-wrap items-center gap-3">
    <button class="workspace-action workspace-action--primary" type="submit">Search</button>
    @if ($inviteStaff ?? false)
      <a class="workspace-action" href="{{ route('admin.users.index', ['action' => 'invite', ...$searchDates]) }}">Invite staff</a>
    @endif
  </div>
  <div data-dashboard-search-preview data-portal-session-private aria-busy="false" hidden>
    <p class="sr-only" role="status" data-dashboard-search-status></p>
    <div data-dashboard-search-skeleton class="space-y-3 motion-safe:animate-pulse" aria-hidden="true" hidden>
      @for ($row = 0; $row < 2; $row++)
        <div class="space-y-2 rounded-lg border border-white/10 p-3">
          <div class="h-4 w-2/5 rounded bg-white/10"></div>
          <div class="h-3 w-1/4 rounded bg-white/10"></div>
        </div>
      @endfor
    </div>
    <div data-dashboard-search-results></div>
  </div>
</form>

@once
  @push('scripts')
    <script src="{{ asset('js/dashboard-search.js') }}" defer></script>
  @endpush
@endonce
