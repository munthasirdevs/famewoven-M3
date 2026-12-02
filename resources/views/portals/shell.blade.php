<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>@yield('title') — Famewoven</title>
  <link rel="icon" type="image/png" href="{{ asset('images/icon.png') }}">
  <link rel="stylesheet" href="{{ asset('css/fonts.css') }}">
  <link rel="stylesheet" href="{{ asset('css/portal.css') }}">
  @stack('head')
</head>
<body>
  <div class="portal-shell">
    <header class="portal-brand">
      <a href="{{ route('home') }}">
        <img src="{{ asset('images/namelogo.webp') }}" width="195" height="28" alt="Famewoven home">
      </a>
    </header>

    <main>
      @yield('content')
    </main>

    <footer class="portal-footer">
      <a class="portal-link" href="{{ route('home') }}">Return to the public website</a>
    </footer>
  </div>
  @stack('portal-dialogs')
</body>
</html>
