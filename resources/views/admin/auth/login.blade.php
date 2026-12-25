@extends('portals.shell')

@section('title', $portal['title'])

@push('head')
@if (\App\Services\GoogleIdentity::enabled())
  <link rel="stylesheet" href="{{ asset('css/google-login.css') }}">
@endif
<script src="{{ asset('js/portal-login.js') }}" defer></script>
@endpush

@if ($portal['slug'] === 'admin')
@section('shell_styles')
<link rel="stylesheet" href="{{ asset('css/admin-login.css') }}">
@endsection

@section('custom_body')

<body class="fw-admin-login-body">
  <div class="fw-login-backdrop" aria-hidden="true">
    <span class="fw-pill-wave fw-pill-wave--one"></span>
    <span class="fw-pill-wave fw-pill-wave--two"></span>
    <span class="fw-pill-wave fw-pill-wave--three"></span>
    <span class="fw-geo-circle"></span>
    <span class="fw-geo-dot fw-geo-dot--a"></span>
    <span class="fw-geo-dot fw-geo-dot--b"></span>
    <span class="fw-geo-plus fw-geo-plus--a"></span>
    <span class="fw-geo-plus fw-geo-plus--b"></span>
    <span class="fw-geo-plus fw-geo-plus--c"></span>
  </div>

  <main class="fw-login-stage">
    <header class="fw-login-brand">
      <a class="fw-login-logo" href="{{ route('home') }}" aria-label="{{ config('site.brand_name', 'Famewoven') }} home">
        <img src="{{ asset('images/namelogo.webp') }}" width="195" height="28" alt="{{ config('site.brand_name', 'Famewoven') }}">
      </a>
      <p class="fw-login-eyebrow">Command Center</p>
      <h1 class="fw-login-title">Staff & Admin Access</h1>
      <p class="fw-login-subtitle">{{ $portal['description'] }}</p>
    </header>

    <div class="fw-login-card">
      @include('portals.notices')
      @if (isset($signInNotice))
      <p class="portal-notice portal-notice--error" role="alert">{{ $signInNotice }}</p>
      @endif

      <form class="fw-login-form" action="{{ route($portal['submit']) }}" method="POST" data-portal-login>
        @csrf

        <div class="fw-field-box @if ($errors->has('email')) fw-field-box--invalid @endif">
          <label class="fw-field-label" for="email">Email Address</label>
          <div class="fw-field-control">
            <input
              class="fw-field-input"
              type="email"
              id="email"
              name="email"
              value="{{ old('email') }}"
              placeholder="{{ config('site.contact_email', 'connect@famewoven.com') }}"
              autocomplete="username"
              autocapitalize="none"
              spellcheck="false"
              required
              @if ($errors->has('email')) aria-invalid="true" aria-describedby="portal-errors" @endif
            >
          </div>
        </div>

        <div class="fw-field-box @if ($errors->has('password')) fw-field-box--invalid @endif">
          <label class="fw-field-label" for="password">Password</label>
          <div class="fw-field-control">
            <input
              class="fw-field-input"
              type="password"
              id="password"
              name="password"
              placeholder="Enter your password"
              autocomplete="current-password"
              required
              @if ($errors->has('password')) aria-invalid="true" aria-describedby="portal-errors" @endif
            >
            <button class="fw-password-toggle" type="button" aria-controls="password" data-password-toggle hidden>Show</button>
          </div>
        </div>

        <label class="fw-login-remember">
          <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
          Remember me for 30 days
        </label>

        <div class="fw-submit-wrap">
          <button class="fw-pill-submit" type="submit" data-submit-button>
            <span data-submit-label>Log in</span>
            <span class="fw-pill-submit__icon" aria-hidden="true">
              <svg viewBox="0 0 16 16" fill="none">
                <path d="M6 3.5L10.5 8L6 12.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
            </span>
          </button>
        </div>
      </form>
      @include('auth.google-button')
      <p class="portal-sr-only" role="status" data-login-status></p>
    </div>

    <div class="fw-login-below">
      <footer class="fw-login-footer">
        <a href="{{ route('home') }}">{{ config('site.brand_name', 'Famewoven') }}</a>
        <span class="fw-login-sep" aria-hidden="true">&bull;</span>
        <a href="mailto:{{ config('site.contact_email', 'connect@famewoven.com') }}">{{ config('site.contact_email', 'connect@famewoven.com') }}</a>
      </footer>
    </div>
  </main>
  @stack('portal-dialogs')
</body>
@endsection
@else
@section('content')
<header class="portal-heading">
  <h1>{{ $portal['title'] }}</h1>
  <p>{{ $portal['description'] }}</p>
</header>

<div class="portal-card">
  @include('portals.notices')
  @if (isset($signInNotice))
  <p class="portal-notice portal-notice--error" role="alert">{{ $signInNotice }}</p>
  @endif

  <form class="portal-form" action="{{ route($portal['submit']) }}" method="POST" data-portal-login>
    @csrf

    <div class="portal-field">
      <label for="email">Email address</label>
      <input class="portal-input" type="email" id="email" name="email" value="{{ old('email') }}"
        autocomplete="username" autocapitalize="none" spellcheck="false" required
        @if ($errors->has('email')) aria-invalid="true" aria-describedby="portal-errors" @endif>
    </div>

    <div class="portal-field">
      <label for="password">Password</label>
      <div class="portal-password">
        <input class="portal-input" type="password" id="password" name="password" autocomplete="current-password" required
          @if ($errors->has('password')) aria-invalid="true" aria-describedby="portal-errors" @endif>
        <button class="portal-password-toggle" type="button" aria-controls="password" data-password-toggle hidden>Show password</button>
      </div>
    </div>

    <div class="portal-meta">
      <label class="portal-remember">
        <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
        Remember me for 30 days
      </label>
      <a class="portal-link" href="{{ route('password.request', ['portal' => $portal['slug']]) }}">Forgot your password?</a>
    </div>

    <button class="portal-button" type="submit" data-submit-button>Sign in</button>
  </form>
  @include('auth.google-button')
      <p class="portal-sr-only" role="status" data-login-status></p>
  <div class="portal-meta">
    <a class="portal-link" href="{{ route(\App\Enums\Portal::from($portal['slug'])->routeName('signup')) }}">Request access</a>
  </div>
</div>
@endsection
@endif
