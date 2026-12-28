@php
  $sidebarIcons = [
    'admin.dashboard' => 'M3 10.5L12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1v-9.5z',
    'admin.work.index' => 'M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7z',
    'admin.invoices.index' => 'M6 3h12v18l-3-2-3 2-3-2-3 2V3zm3 5h6M9 12h6',
    'admin.finance.index' => 'M12 2v20M17 6H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6',
    'admin.strategy-calls.index' => 'M22 16.92v3a2 2 0 0 1-2.18 2A19.8 19.8 0 0 1 3.09 5.18 2 2 0 0 1 5.07 3h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L9.09 10.9a16 16 0 0 0 4 4l1.26-1.23a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z',
    'admin.creators.index' => 'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2m8-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm13 10v-2a4 4 0 0 0-3-3.87m-4-12a4 4 0 0 1 0 7.75',
    'admin.subscribers.index' => 'M4 6h16a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2zm18 2-10 6L2 8',
    'admin.traffic.index' => 'M4 19V9m6 10V5m6 14v-7m6 7v-4',
    'admin.logs.activity' => 'M12 8v4l3 3m6-3a9 9 0 1 1-18 0 9 9 0 0 1 18 0z',
    'admin.logs.login-history' => 'M12 3l7 4v5c0 5-3.5 8.5-7 9-3.5-.5-7-4-7-9V7l7-4z',
    'admin.logs.system' => 'M4 6h16v12H4V6zm4 4l2 2-2 2m5 0h3',
    'admin.users.index' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m7-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm11 2l-2 2-2-2',
    'admin.staff.index' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm-7 9a7 7 0 0 1 14 0',
    'admin.onboarding.index' => 'M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3',
    'admin.notifications.index' => 'M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2a2 2 0 0 1-.6 1.4L4 17h5m6 0a3 3 0 1 1-6 0',
    'admin.settings.index' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm7.4-3a7.6 7.6 0 0 0-.1-1l2-1.5-2-3.4-2.3.9a7.7 7.7 0 0 0-1.7-1L15 3h-6l-.3 2.5a7.7 7.7 0 0 0-1.7 1l-2.3-.9-2 3.4 2 1.5a7.6 7.6 0 0 0 0 2l-2 1.5 2 3.4 2.3-.9a7.7 7.7 0 0 0 1.7 1L9 21h6l.3-2.5a7.7 7.7 0 0 0 1.7-1l2.3.9 2-3.4-2-1.5c.1-.3.1-.7.1-1z',
    'admin.governance.runbook' => 'M9 12l2 2 4-4m6 2a9 9 0 1 1-18 0 9 9 0 0 1 18 0z',
    'admin.profile' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm-7 9a7 7 0 0 1 14 0',
    'admin.security' => 'M12 15v2m-6 4h12a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2zm10-10V7a4 4 0 0 0-8 0v4h8z',
  ];
@endphp

<aside class="workspace-sidebar" id="workspace-navigation" data-workspace-sidebar aria-label="Workspace sidebar">
  <div class="workspace-sidebar-header">
    <button class="workspace-drawer-button" type="button" data-workspace-dismiss aria-label="Close workspace navigation">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
        <path stroke-linecap="round" stroke-width="2" d="m6 6 12 12M18 6 6 18"/>
      </svg>
    </button>
    <a class="workspace-brand" @if (\App\Support\PageAccess::visible($workspacePortal->homeRoute())) href="{{ route($workspacePortal->homeRoute()) }}" @endif aria-label="{{ config('site.brand_name', 'Famewoven') }} workspace home">
      <img src="{{ asset('images/namelogo.webp') }}" width="148" height="21" alt="{{ config('site.brand_name', 'Famewoven') }}">
    </a>
  </div>

  @if ($canManageWorkspace)
    <a class="gm-entry" href="{{ route('admin.god-mode.index') }}" @if ($godScreen) aria-current="page" @endif>
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 2v10M6 5a9 9 0 1 0 12 0"/></svg>
      God Mode <span>{{ $godEnabled ? 'On' : 'Off' }}</span>
    </a>
  @endif
  @if (! $workspaceIsAdmin)
    <div class="workspace-profile">
      <span class="workspace-profile-initial" aria-hidden="true">{{ $workspaceUser->initials() }}</span>
      <div class="workspace-profile-details min-w-0">
        <div class="workspace-profile-name">{{ $workspaceUser->name }}</div>
        <div class="workspace-profile-role">{{ $workspaceRole }}</div>
      </div>
    </div>
  @endif

  <nav class="workspace-navigation" aria-label="{{ $workspaceTitle }} navigation">
    @foreach ($navGroups as $group)
      <div class="workspace-nav-group">
        @isset ($group['title'])
          <p class="workspace-nav-heading" id="workspace-nav-group-{{ $loop->index }}">{{ $group['title'] }}</p>
        @endisset
        <ul class="workspace-nav-links" role="list" @isset ($group['title']) aria-labelledby="workspace-nav-group-{{ $loop->index }}" @endisset>
          @foreach ($group['links'] as $link)
            @php($iconPath = $sidebarIcons[$link['route']] ?? 'M4 12h16M12 4v16')
            <li>
              <a class="workspace-nav-link" href="{{ route($link['route']) }}"
                @if (request()->routeIs($link['match'] ?? $link['route']))
                  aria-current="{{ request()->routeIs($link['route']) ? 'page' : 'location' }}"
                @endif>
                @if ($workspaceIsAdmin)
                  <svg class="fw-nav-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="{{ $iconPath }}"/>
                  </svg>
                @endif
                <span class="fw-nav-label">{{ $link['title'] }}</span>
                @if (($link['count'] ?? 0) > 0)
                  <span class="workspace-nav-count">{{ $link['count'] }}</span>
                @endif
              </a>
            </li>
          @endforeach
        </ul>
      </div>
    @endforeach
  </nav>

  <div class="workspace-sidebar-footer">
    @if ($workspaceIsAdmin && \App\Support\PageAccess::visible('home'))
      <div class="fw-sidebar-brand-card">
        <div class="fw-sidebar-brand-card__head">
          <img src="{{ asset('images/icon.png') }}" width="22" height="22" alt="" class="rounded-md">
          <div>
            <span class="fw-sidebar-brand-card__title">{{ config('site.brand_name', 'Famewoven') }}</span>
            <span class="fw-sidebar-brand-card__meta">Command Center</span>
          </div>
        </div>
        <a class="fw-sidebar-brand-card__link" href="{{ route('home') }}" target="_blank" rel="noopener">
          <span>Visit Public Site</span>
          <span aria-hidden="true">&nearr;</span>
        </a>
      </div>
    @endif
    <form action="{{ route($workspacePortal->routeName('logout')) }}" method="POST">
      @csrf
      <button class="workspace-nav-link workspace-sign-out" type="submit">
        @if ($workspaceIsAdmin)
          <svg class="fw-nav-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>
          </svg>
        @endif
        <span>Sign out</span>
      </button>
    </form>
  </div>
</aside>
