@php
  $workspaceIsAdmin = $workspacePortal === \App\Enums\Portal::Admin;
  $workspaceUser = auth()->user();
  $workspaceLabel = $workspacePortal->viewData()['label'];
  $staffRole = $workspaceIsAdmin ? $workspaceUser->staffRole() : null;
  $canManageWorkspace = $staffRole === 'admin';
  $godEnabled = $canManageWorkspace && (request()->attributes->get('page_policy')['enabled'] ?? false);
  $godScreen = request()->routeIs('admin.god-mode.*', 'admin.god-settings.*');
  $workspaceRole = $workspaceIsAdmin ? (\App\Models\User::roles()[$staffRole] ?? 'Staff') : $workspaceLabel;
  if ($staffRole === 'staff' && $workspaceUser->staff_title) $workspaceRole = $workspaceUser->staff_title;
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
  $useBillingLayout = $workspaceIsAdmin && $sessionPortalMatches && ($workspaceUser->can('view-staff-invoices') || $workspaceUser->can('access-finance'))
    && request()->routeIs('admin.finance.*', 'admin.invoices.*', 'admin.invoice-drafts.*', 'admin.invoice-templates.*');

  $navGroups = $workspaceIsAdmin ? [
    ['links' => [
      ['title' => 'Dashboard', 'route' => 'admin.dashboard', 'match' => 'admin.dashboard*'],
      ...($sessionPortalMatches && $workspaceUser->can('view-work') ? [
        ['title' => 'Projects & tasks', 'route' => 'admin.work.index', 'match' => 'admin.work.*'],
      ] : []),
    ]],
    ...($sessionPortalMatches && ($workspaceUser->can('view-staff-invoices') || $workspaceUser->can('access-finance')) ? [['title' => 'Billing', 'links' => [
      ['title' => 'Invoices', 'route' => 'admin.invoices.index', 'match' => 'admin.invoices.*'],
      ['title' => 'Finance', 'route' => 'admin.finance.index', 'match' => 'admin.finance.*'],
    ]]] : []),
    ['title' => 'Inquiries & subscribers', 'links' => [
      ['title' => 'Creators', 'route' => 'admin.creators.index', 'match' => 'admin.creators.*',
       'count' => $sidebarCounts['creators']],
      ['title' => 'Clients', 'route' => 'admin.strategy-calls.index', 'match' => 'admin.strategy-calls.*',
       'count' => $sidebarCounts['calls']],
      ['title' => 'Subscribers', 'route' => 'admin.subscribers.index', 'match' => 'admin.subscribers.*'],
    ]],
    ['title' => 'Activity and logs', 'links' => [
      ['title' => 'Traffic & Visitors', 'route' => 'admin.traffic.index', 'match' => 'admin.traffic.*',
       'count' => $sidebarCounts['traffic']],
      ['title' => 'Activity log', 'route' => 'admin.logs.activity'],
      ...($canManageWorkspace ? [
        ['title' => 'Login History & IP Rules', 'route' => 'admin.logs.login-history', 'match' => 'admin.logs.login-history*'],
        ['title' => 'System & Error Logs', 'route' => 'admin.logs.system'],
      ] : []),
    ]],
    ...($canManageWorkspace ? [['title' => 'Administration', 'links' => [
      ['title' => 'User accounts', 'route' => 'admin.users.index', 'match' => 'admin.users.*'],
      ['title' => 'Staff Directory', 'route' => 'admin.staff.index', 'match' => 'admin.staff.*'],
      ['title' => 'Access requests', 'route' => 'admin.onboarding.index', 'match' => 'admin.onboarding.*'],
      ['title' => 'Notifications', 'route' => 'admin.notifications.index', 'match' => 'admin.notifications.*'],
      ['title' => 'General Settings', 'route' => 'admin.settings.index', 'match' => 'admin.settings.*'],
      ['title' => 'Operations and files', 'route' => 'admin.governance.runbook', 'match' => 'admin.governance.*'],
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
  foreach ($navGroups as $index => $group) {
    $navGroups[$index]['links'] = array_filter($group['links'], static fn ($link) =>
        \App\Support\PageAccess::visible($link['route']) && ($staffRole !== 'staff' || \App\Support\PageAccess::staffAllowed($workspaceUser, $link['route'])));
    if (! $navGroups[$index]['links']) unset($navGroups[$index]);
  }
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
    @if (request()->routeIs('admin.dashboard', 'admin.traffic.index', 'admin.finance.*'))
      <link rel="stylesheet" href="{{ asset('css/chart-inspector.css') }}?v={{ filemtime(public_path('css/chart-inspector.css')) }}">
    @endif
  @endif
  @if ($useBillingLayout)
    <link rel="stylesheet" href="{{ asset('css/finance-dashboard.css') }}">
  @endif
  @stack('styles')
  @if ($workspaceIsAdmin)
    <link rel="stylesheet" href="{{ asset('css/god-mode.css') }}">
  @endif
  <link rel="stylesheet" href="{{ asset('css/transitions.css') }}?v={{ filemtime(public_path('css/transitions.css')) }}">
  <script src="{{ asset('js/page-transitions.js') }}?v={{ filemtime(public_path('js/page-transitions.js')) }}" defer></script>
</head>

<body class="workspace-body {{ $godEnabled || $godScreen ? 'gm-active' : '' }} bg-[#080A07] text-[#F2F5EC] min-h-screen selection:bg-[#D4F54F] selection:text-[#101210]">
  <div class="workspace-shell {{ $workspaceIsAdmin ? 'fw-admin-shell' : '' }} {{ $useBillingLayout ? 'billing-shell' : '' }}" data-workspace-shell>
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
            @if ($canManageWorkspace && \App\Support\PageAccess::visible('admin.notifications.index'))
              <a class="fw-topbar-icon-btn" href="{{ route('admin.notifications.index') }}" aria-label="Notifications" title="Notifications">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2a2 2 0 0 1-.6 1.4L4 17h5m6 0a3 3 0 1 1-6 0"/>
                </svg>
              </a>
            @endif
            @if (\App\Support\PageAccess::visible('admin.profile'))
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
            @endif
          </div>
        @endif
      </header>

      <main class="workspace-content flex-1 max-w-7xl w-full mx-auto" id="workspace-main" tabindex="-1">
        @include('layouts.partials.workspace-toasts')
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
  @if ($useBillingLayout)
    <script src="{{ asset('js/finance-dashboard.js') }}" defer></script>
  @endif
  @if ($workspaceIsAdmin && request()->routeIs('admin.dashboard', 'admin.traffic.index', 'admin.finance.*'))
    <script src="{{ asset('js/chart-inspector.js') }}?v={{ filemtime(public_path('js/chart-inspector.js')) }}" defer></script>
  @endif
  @stack('scripts')
</body>
</html>
