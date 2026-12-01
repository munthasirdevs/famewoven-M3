@php
  $preferenceFocus = session('dashboardPreferenceFocus', []);
  $focusOperation = $preferenceFocus['operation'] ?? null;
  $movedKey = $preferenceFocus['key'] ?? null;
  $movedDirection = $preferenceFocus['direction'] ?? null;
  $focusSummary = ($focusOperation && $dashboardPreferenceState !== 'ready')
    || $focusOperation === 'clear-filter'
    || ($focusOperation === 'save-filter' && ! $dashboardDateRange)
    || ($focusOperation === 'move' && (count($cards) < 2 || ! $cardsByKey->has($movedKey)));
  $savedPreset = $savedDashboardFilter['dashboard_date_range'] ?? null;
  $preferencesAction = $dashboardPreferenceState === 'ready'
    ? route('admin.dashboard.preferences', $dashboardPreferenceParameters)
    : null;
@endphp

<details class="workspace-panel dashboard-preferences" data-dashboard-preferences data-dashboard-protected
  data-dashboard-preference-state="{{ $dashboardPreferenceState }}"
  @if ($focusOperation) open @endif>
  <summary @if ($focusSummary) autofocus @endif>Dashboard preferences</summary>

  @if ($dashboardPreferenceState === 'ready')
    <div class="dashboard-preference-body">
      <section aria-labelledby="dashboard-widget-order-heading">
        <h3 id="dashboard-widget-order-heading">Widget order</h3>
        <ol class="dashboard-widget-order">
          @foreach ($cards as $card)
            @php
              $focusDirection = $focusOperation === 'move' && $movedKey === $card['key'] && count($cards) > 1
                ? ($loop->first ? 'down' : ($loop->last ? 'up' : $movedDirection))
                : null;
            @endphp
            <li data-dashboard-widget="{{ $card['key'] }}">
              <div class="dashboard-widget-row">
                <span>{{ $card['label'] }}</span>
                @if ($focusDirection)
                  <span id="dashboard-moved-widget-position" hidden>Position {{ $loop->iteration }} of {{ $loop->count }}</span>
                @endif
                <form class="dashboard-date-actions" method="POST" action="{{ $preferencesAction }}">
                  @csrf
                  <input type="hidden" name="operation" value="move">
                  <input type="hidden" name="key" value="{{ $card['key'] }}">
                  <button class="workspace-action" type="submit" name="direction" value="up"
                    aria-label="Move up {{ $card['label'] }}" @disabled($loop->first)
                    @if ($focusDirection === 'up') autofocus aria-describedby="dashboard-moved-widget-position" @endif>Move up</button>
                  <button class="workspace-action" type="submit" name="direction" value="down"
                    aria-label="Move down {{ $card['label'] }}" @disabled($loop->last)
                    @if ($focusDirection === 'down') autofocus aria-describedby="dashboard-moved-widget-position" @endif>Move down</button>
                </form>
              </div>
            </li>
          @endforeach
        </ol>
      </section>

      <section class="dashboard-filter-preferences" aria-labelledby="dashboard-saved-filter-heading">
        <h3 id="dashboard-saved-filter-heading">Saved date filter</h3>
        @if ($savedPreset === 'custom')
          <p>
            <time datetime="{{ $savedDashboardFilter['dashboard_from'] }}">{{ $savedDashboardFilter['dashboard_from'] }}</time>
            through <time datetime="{{ $savedDashboardFilter['dashboard_to'] }}">{{ $savedDashboardFilter['dashboard_to'] }}</time>
          </p>
        @elseif ($savedPreset)
          <p>{{ \App\Support\DashboardDateRange::PRESETS[$savedPreset] }}</p>
        @else
          <p class="dashboard-date-copy">No date filter saved.</p>
        @endif

        <div class="dashboard-date-actions">
          @if ($dashboardDateRange)
            <form method="POST" action="{{ $preferencesAction }}">
              @csrf
              <input type="hidden" name="operation" value="save-filter">
              <button class="workspace-action" type="submit" data-dashboard-save-filter
                @if ($focusOperation === 'save-filter') autofocus @endif>Save current date filter</button>
            </form>
          @else
            <a class="dashboard-preview-action" href="#dashboard-date-preset">Choose report dates</a>
          @endif
          @if ($savedPreset)
            <form method="POST" action="{{ $preferencesAction }}">
              @csrf
              <input type="hidden" name="operation" value="clear-filter">
              <button class="workspace-action" type="submit" data-dashboard-clear-filter>Remove saved date filter</button>
            </form>
          @endif
        </div>
      </section>
    </div>
  @elseif ($dashboardPreferenceState === 'setup')
    <p class="dashboard-date-copy">Dashboard preferences require an update to the workspace database.</p>
  @else
    <p class="dashboard-date-copy">Dashboard preferences are temporarily unavailable.</p>
    <a class="dashboard-preview-action" href="{{ $dashboardReload }}">Reload dashboard</a>
  @endif
</details>
