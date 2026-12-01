@php
  $workspaceIsAdmin = $workspacePortal === \App\Enums\Portal::Admin;
  $workspaceUser = auth()->user();
  $workspaceLabel = $workspacePortal->viewData()['label'];
  $staffRole = $workspaceIsAdmin ? $workspaceUser->staffRole() : null;
  $canManageWorkspace = in_array($staffRole, [\App\Models\User::ROLE_SUPER_ADMIN, \App\Models\User::ROLE_ADMIN], true);
  $workspaceRole = $workspaceIsAdmin ? (\App\Models\User::roles()[$staffRole] ?? 'Staff') : $workspaceLabel;
  $workspaceTitle = $workspaceIsAdmin ? 'Command Center' : $workspaceLabel.' workspace';
  $showNavigationCounts = !request()->routeIs('admin.dashboard', 'admin.dashboard.search');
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
       'count' => $showNavigationCounts ? \App\Models\StrategyCall::where('status', 'pending')->count() : null],
      ['title' => 'Creators Vetting', 'route' => 'admin.creators.index', 'match' => 'admin.creators.*',
       'count' => $showNavigationCounts ? \App\Models\CreatorApplication::where('status', 'pending')->count() : null],
      ['title' => 'Subscribers', 'route' => 'admin.subscribers.index', 'match' => 'admin.subscribers.*'],
    ]],
    ['title' => 'Logs & Intelligence', 'links' => [
      ['title' => 'Traffic & Visitors', 'route' => 'admin.traffic.index', 'match' => 'admin.traffic.*',
       'count' => $showNavigationCounts ? \App\Models\VisitorTraffic::whereDate('created_at', today())->count() : null],
      ['title' => 'Activity Audit Trail', 'route' => 'admin.logs.activity'],
      ...($canManageWorkspace ? [['title' => 'System & Error Logs', 'route' => 'admin.logs.system']] : []),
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
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
      tailwind.config = {
        theme: {
          extend: {
            colors: {
              bg: '#080A07', bg2: '#0E120C', ink: '#101210', text: '#F2F5EC',
              muted: '#9AA391', lime: '#D4F54F', limepale: '#F0FFB0', green: '#7CB83A'
            },
            fontFamily: {
              head: ['Space Grotesk', 'sans-serif'], body: ['Inter', 'sans-serif'], mono: ['JetBrains Mono', 'monospace']
            }
          }
        }
      };
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/glass.css') }}">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
  @endif
  <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
  @stack('styles')
</head>

<body class="workspace-body bg-[#080A07] text-[#F2F5EC] min-h-screen selection:bg-[#D4F54F] selection:text-[#101210]">
  <div class="workspace-shell" data-workspace-shell>
    <a class="workspace-skip-link" href="#workspace-main">Skip to main content</a>
    <div class="workspace-backdrop" data-workspace-backdrop aria-hidden="true"></div>
    <aside class="workspace-sidebar" id="workspace-navigation" data-workspace-sidebar aria-label="Workspace sidebar">
      <div class="workspace-sidebar-header">
        <button class="workspace-drawer-button" type="button" data-workspace-dismiss aria-label="Close workspace navigation">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-width="2" d="m6 6 12 12M18 6 6 18"/>
          </svg>
        </button>
        <a class="workspace-brand" href="{{ route($workspacePortal->homeRoute()) }}" aria-label="Famewoven workspace home">
          <img src="{{ asset('images/namelogo.webp') }}" width="167" height="24" alt="Famewoven">
        </a>
      </div>

      <div class="workspace-profile">
        <span class="workspace-profile-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($workspaceUser->name, 0, 1)) }}</span>
        <div class="workspace-profile-details min-w-0">
          <div class="workspace-profile-name">{{ $workspaceUser->name }}</div>
          <div class="workspace-profile-role">{{ $workspaceRole }}</div>
        </div>
      </div>

      <nav class="workspace-navigation" aria-label="{{ $workspaceTitle }} navigation">
        @foreach ($navGroups as $group)
          <div class="workspace-nav-group">
            @isset ($group['title'])
              <p class="workspace-nav-heading" id="workspace-nav-group-{{ $loop->index }}">{{ $group['title'] }}</p>
            @endisset
            <ul class="workspace-nav-links" role="list" @isset ($group['title']) aria-labelledby="workspace-nav-group-{{ $loop->index }}" @endisset>
              @foreach ($group['links'] as $link)
                <li>
                  <a class="workspace-nav-link" href="{{ route($link['route']) }}"
                    @if (request()->routeIs($link['match'] ?? $link['route']))
                      aria-current="{{ request()->routeIs($link['route']) ? 'page' : 'location' }}"
                    @endif>
                    <span>{{ $link['title'] }}</span>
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
        @if ($workspaceIsAdmin)
          <a class="workspace-nav-link" href="{{ route('home') }}" target="_blank" rel="noopener">
            <span>Public Website</span><span aria-hidden="true">↗</span>
          </a>
        @endif
        <form action="{{ route($workspacePortal->routeName('logout')) }}" method="POST">
          @csrf
          <button class="workspace-nav-link workspace-sign-out" type="submit">Sign out</button>
        </form>
      </div>
    </aside>

    <div class="workspace-main" data-workspace-main>
      <header class="workspace-topbar">
        <button class="workspace-drawer-button" type="button" data-workspace-toggle aria-expanded="false"
          aria-controls="workspace-navigation" aria-label="Open workspace navigation">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
          </svg>
        </button>
        <h1 class="workspace-page-title" id="workspace-page-title">@yield('header_title', $workspaceTitle)</h1>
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
