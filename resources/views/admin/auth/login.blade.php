@extends('portals.shell')

@section('title', $portal['title'])

@push('head')
  <script src="{{ asset('js/portal-login.js') }}" defer></script>
@endpush

@section('content')
  <header class="portal-heading">
    @if ($portal['slug'] === 'admin')
      <p class="portal-context">Command Center</p>
      <h1>Staff & Admin Access</h1>
    @else
      <h1>{{ $portal['title'] }}</h1>
    @endif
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
        @if ($portal['slug'] === 'admin')
          <label class="portal-remember">
            <input type="checkbox" name="remember" value="1">
            <span>Remember session</span>
          </label>
        @endif
        <a class="portal-link" href="{{ route('password.request', ['portal' => $portal['slug']]) }}">Forgot your password?</a>
      </div>

      <button class="portal-button" type="submit" data-submit-button>Sign in</button>
    </form>
    <p class="portal-sr-only" role="status" data-login-status></p>
    @if ($portal['slug'] !== 'admin')
      <div class="portal-meta">
        <a class="portal-link" href="{{ route(\App\Enums\Portal::from($portal['slug'])->routeName('signup')) }}">Request access</a>
      </div>
    @endif
  </div>
@endsection
