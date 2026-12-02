@php
  $workspaceIsAdmin = $workspacePortal === \App\Enums\Portal::Admin;
  $workspaceUser = auth()->user();
  $workspaceLabel = $workspacePortal->viewData()['label'];
  $staffRole = $workspaceIsAdmin ? $workspaceUser->staffRole() : null;
  $canManageWorkspace = in_array($staffRole, [\App\Models\User::ROLE_SUPER_ADMIN, \App\Models\User::ROLE_ADMIN], true);
  $workspaceRole = $workspaceIsAdmin ? (\App\Models\User::roles()[$staffRole] ?? 'Staff') : $workspaceLabel;
  $workspaceTitle = $workspaceIsAdmin ? 'Command Center' : $workspaceLabel.' workspace';
  $showNavigationCounts = !request()->routeIs('admin.dashboard', 'admin.dashboard.search');
  $sidebarCounts = ($workspaceIsAdmin && $showNavigationCounts)
    ? \App\Support\DashboardCache::remember('sidebar_counts_'.today()->toDateString(), 60, static fn (): array => [
      'calls' => \App\Models\StrategyCall::where('status', 'pending')->count(),
      'creators' => \App\Models\CreatorApplication::where('status', 'pending')->count(),
      'traffic' => \App\Models\VisitorTraffic::whereDate('created_at', today())->count(),
    ])
    : ['calls' => null, 'creators' => null, 'traffic' => null];
  $sessionPortalMatches = app(\App\Services\PortalSession::class)->portal(request()) === $workspacePortal;

  $navGroups = $workspaceIsAdmin ? [
    ['links' => [
      ['title' => 'Dashboard', 'route' => 'admin.dashboard', 'match' => 'admin.dashboard*'],
      ...($sessionPortalMatches && $workspaceUser->can('view-work') ? [
        ['title' => 'Projects & tasks', 'route' => 'admin.work.index', 'match' => 'admin.work.*'],
        ['title' => 'Sheets', 'route' => 'admin.sheets.index', 'match' => 'admin.sheets.*'],
        ['title' => 'Forms', 'route' => 'admin.forms.index', 'match' => 'admin.forms.*'],
        ['title' => 'Documents', 'route' => 'admin.documents.index', 'match' => 'admin.documents.*'],
      ] : []),
    ]],
    ...($sessionPortalMatches && $workspaceUser->can('view-staff-invoices') ? [['title' => 'Billing', 'links' => [
      ['title' => 'Invoices', 'route' => 'admin.invoices.index', 'match' => 'admin.invoices.*'],
      ['title' => 'Finance System', 'route' => 'admin.finance.index', 'match' => 'admin.finance.*'],
    ]]] : []),
    ['title' => 'Forms & Telemetry', 'links' => [
      ['title' => 'Strategy Inquiries', 'route' => 'admin.strategy-calls.index', 'match' => 'admin.strategy-calls.*',
       'count' => $sidebarCounts['calls']],
      ['title' => 'Creators Vetting', 'route' => 'admin.creators.index', 'match' => 'admin.creators.*',
       'count' => $sidebarCounts['creators']],
      ['title' => 'Subscribers', 'route' => 'admin.subscribers.index', 'match' => 'admin.subscribers.*'],
    ]],
    ['title' => 'Logs & Intelligence', 'links' => [
      ['title' => 'Traffic & Visitors', 'route' => 'admin.traffic.index', 'match' => 'admin.traffic.*',
       'count' => $sidebarCounts['traffic']],
      ['title' => 'Activity Audit Trail', 'route' => 'admin.logs.activity'],
      ...($canManageWorkspace ? [
        ['title' => 'Login History & IP Rules', 'route' => 'admin.logs.login-history', 'match' => 'admin.logs.login-history*'],
        ['title' => 'System & Error Logs', 'route' => 'admin.logs.system'],
      ] : []),
    ]],
    ...($canManageWorkspace ? [['title' => 'System Governance', 'links' => [
      ['title' => 'Users & RBAC Roles', 'route' => 'admin.users.index', 'match' => 'admin.users.*'],
      ['title' => 'Staff Directory', 'route' => 'admin.staff.index', 'match' => 'admin.staff.*'],
      ['title' => 'Access requests', 'route' => 'admin.onboarding.index', 'match' => 'admin.onboarding.*'],
      ['title' => 'Notifications', 'route' => 'admin.notifications.index', 'match' => 'admin.notifications.*'],
      ['title' => 'General Settings', 'route' => 'admin.settings.index', 'match' => 'admin.settings.*'],
      ['title' => 'Ops & Quarantine', 'route' => 'admin.governance.runbook', 'match' => 'admin.governance.*'],
      ...($workspaceUser?->isDesignatedOwner() ? [['title' => 'God Settings', 'route' => 'admin.god-settings.index', 'match' => 'admin.god-settings.*']] : []),
    ]]] : []),
    ['title' => 'Account', 'links' => [
      ['title' => 'Account Settings', 'route' => 'admin.profile'],
      ['title' => 'Account security', 'route' => 'admin.security'],
    ]],
  ] : [
    ['links' => [
      ['title' => 'Workspace home', 'route' => $workspacePortal->homeRoute()],
      ...($sessionPortalMatches && $workspacePortal === \App\Enums\Portal::Client ? [
        ['title' => 'Invoices', 'route' => 'portal.client.invoices.index', 'match' => 'portal.client.invoices.*'],
      ] : []),
      ['title' => 'Account security', 'route' => $workspacePortal->routeName('security')],
    ]],
  ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="robots" content="noindex, nofollow">
  <title>@yield('title', $workspaceTitle) — Famewoven{{ $workspaceIsAdmin ? ' Command Center' : '' }}</title>
  <link rel="icon" type="image/png" href="{{ asset('images/icon.png') }}">

  @if ($workspaceIsAdmin)
    <link rel="stylesheet" href="{{ asset('css/tailwind.css') }}">
    <link rel="stylesheet" href="{{ asset('css/glass.css') }}">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
  @endif
  <link rel="stylesheet" href="{{ asset('css/fonts.css') }}">
  <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
  @if ($workspaceIsAdmin)
    <link rel="stylesheet" href="{{ asset('css/admin-dashboard.css') }}">
  @endif
  @stack('styles')
</head>

<body class="workspace-body bg-[#080A07] text-[#F2F5EC] min-h-screen selection:bg-[#D4F54F] selection:text-[#101210]">
  <div class="workspace-shell {{ $workspaceIsAdmin ? 'fw-admin-shell' : '' }}" data-workspace-shell>
    <a class="workspace-skip-link" href="#workspace-main">Skip to main content</a>
    <div class="workspace-backdrop" data-workspace-backdrop aria-hidden="true"></div>
    @include('layouts.partials.workspace-sidebar')

    <div class="workspace-main" data-workspace-main>
      <header class="workspace-topbar">
        <div class="fw-topbar-left">
          <button class="workspace-drawer-button" type="button" data-workspace-toggle aria-expanded="false"
            aria-controls="workspace-navigation" aria-label="Open workspace navigation">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
            </svg>
          </button>
          <h1 class="workspace-page-title" id="workspace-page-title">@yield('header_title', $workspaceTitle)</h1>
        </div>
        @if ($workspaceIsAdmin)
          <div class="fw-topbar-right">
            <a class="fw-topbar-shortcut" href="{{ route('admin.dashboard') }}#dashboard-search-heading">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                <circle cx="11" cy="11" r="7" stroke-width="2"/>
                <path stroke-linecap="round" stroke-width="2" d="m20 20-3.5-3.5"/>
              </svg>
              <span>Search workspace</span>
              <kbd class="fw-topbar-kbd">&#8984;K</kbd>
            </a>
            @if ($canManageWorkspace)
              <a class="fw-topbar-icon-btn" href="{{ route('admin.notifications.index') }}" aria-label="Notifications" title="Notifications">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2a2 2 0 0 1-.6 1.4L4 17h5m6 0a3 3 0 1 1-6 0"/>
                </svg>
              </a>
            @endif
            <a class="fw-topbar-user" href="{{ route('admin.profile') }}" title="Account Settings">
              @if ($workspaceUser->avatarUrl())
                <img src="{{ $workspaceUser->avatarUrl() }}" alt="{{ $workspaceUser->name }}" class="fw-topbar-avatar-img">
              @else
                <span class="fw-topbar-avatar" aria-hidden="true">{{ $workspaceUser->initials() }}</span>
              @endif
              <span class="fw-topbar-user-meta">
                <span class="fw-topbar-user-name">{{ $workspaceUser->name }}</span>
                <span class="fw-topbar-user-role">{{ $workspaceRole }}</span>
              </span>
            </a>
          </div>
        @endif
      </header>

      <main class="workspace-content flex-1 max-w-7xl w-full mx-auto" id="workspace-main" tabindex="-1">
        @foreach (['success' => 'status', 'error' => 'alert'] as $type => $role)
          @if (session($type))
            <div class="workspace-notice {{ $type === 'error' ? 'workspace-notice--error' : '' }}" role="{{ $role }}">
              <span>{{ session($type) }}</span>
              <button class="workspace-notice-dismiss" type="button" aria-label="Dismiss message" onclick="this.parentElement.remove()">×</button>
            </div>
          @endif
        @endforeach
        @if (! $workspaceIsAdmin && $errors->any())
          <div class="workspace-notice workspace-notice--error" role="alert">
            <ul>
              @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
              @endforeach
            </ul>
          </div>
        @endif
        @yield('content')
      </main>
    </div>
  </div>

  @include('portals.session', ['sessionSignInUrl' => route($workspacePortal->routeName('login'))])
  <script src="{{ asset('js/workspace-navigation.js') }}" defer></script>
  @stack('scripts')
</body>
</html>
