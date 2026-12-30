<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>@yield('title') — {{ config('site.brand_name', 'Famewoven') }}</title>
  <link rel="icon" type="image/png" href="{{ asset('images/icon.png') }}">
  <link rel="stylesheet" href="{{ asset('css/fonts.css') }}">
  @hasSection('shell_styles')
    @yield('shell_styles')
  @else
    <link rel="stylesheet" href="{{ asset('css/portal.css') }}">
  @endif
  @stack('head')
  <link rel="stylesheet" href="{{ asset('css/transitions.css') }}?v={{ filemtime(public_path('css/transitions.css')) }}">
  <script src="{{ asset('js/page-transitions.js') }}?v={{ filemtime(public_path('js/page-transitions.js')) }}" defer></script>
</head>
@hasSection('custom_body')
  @yield('custom_body')
@else
<body>
  <div class="portal-shell">
    <header class="portal-brand">
      @if (\App\Support\PageAccess::visible('home'))<a href="{{ route('home') }}">
        <img src="{{ asset('images/namelogo.webp') }}" width="195" height="28" alt="{{ config('site.brand_name', 'Famewoven') }} home">
      </a>@endif
    </header>

    <main>
      @yield('content')
    </main>

    <footer class="portal-footer">
      @if (\App\Support\PageAccess::visible('home'))<a class="portal-link" href="{{ route('home') }}">Return to the public website</a>@endif
    </footer>
  </div>
  @stack('portal-dialogs')
</body>
@endif
</html>
