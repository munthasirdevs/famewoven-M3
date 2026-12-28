<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $message }} | Famewoven</title>
  <link rel="stylesheet" href="{{ asset('css/fonts.css') }}">
  <link rel="stylesheet" href="{{ asset('css/god-mode.css') }}">
</head>
<body class="gm-notice">
  <main>
    <img src="{{ asset('images/namelogo.webp') }}" alt="Famewoven" width="148" height="21">
    <h1>{{ $message }}</h1>
    <p>{{ match ($state) {
      'maintenance' => 'We are updating this page. Please try again in a few minutes.',
      'upcoming' => 'We are preparing this page for launch. Please check back soon.',
      default => 'This part of the site is currently unavailable.',
    } }}</p>
    @if(request()->is('admin/*') && auth()->user()?->isAdmin())
      <a href="{{ route('admin.god-mode.index') }}">Open God Mode</a>
    @elseif(request()->routeIs('admin.dashboard'))
      <a href="{{ route('admin.security') }}">Account security</a>
    @elseif(request()->is('admin/*'))
      <a href="{{ route('admin.dashboard') }}">Return to dashboard</a>
    @elseif(\App\Support\PageAccess::state('home') === 'live')
      @if (\App\Support\PageAccess::visible('home'))<a href="{{ route('home') }}">Return home</a>@endif
    @endif
  </main>
</body>
</html>
