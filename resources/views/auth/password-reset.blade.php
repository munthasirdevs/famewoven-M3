@extends('portals.shell')

@section('title', 'Set a new password')

@push('head')
  <meta name="referrer" content="strict-origin">
@endpush

@section('content')
  <div class="portal-heading">
    <h1>Set a new password</h1>
    <p>Use at least 15 characters.</p>
  </div>

  <section class="portal-card" aria-label="New password">
    @include('portals.notices')

    <form class="portal-form" method="POST" action="{{ route('password.update') }}">
      @csrf
      <input type="hidden" name="token" value="{{ $token }}">
      @if ($portal)
        <input type="hidden" name="portal" value="{{ $portal->value }}">
      @endif

      <div class="portal-field">
        <label for="email">Email address</label>
        <input class="portal-input" id="email" name="email" type="email" value="{{ $email }}"
          autocomplete="email" maxlength="255" required
          @if ($errors->has('email')) aria-invalid="true" aria-describedby="portal-errors" @endif>
      </div>

      <div class="portal-field">
        <label for="password">New password</label>
        <input class="portal-input" id="password" name="password" type="password" autocomplete="new-password"
          minlength="15" required
          @if ($errors->has('password')) aria-invalid="true" aria-describedby="portal-errors" @endif>
      </div>

      <div class="portal-field">
        <label for="password_confirmation">Confirm new password</label>
        <input class="portal-input" id="password_confirmation" name="password_confirmation" type="password"
          autocomplete="new-password" minlength="15" required>
      </div>

      <button class="portal-button" type="submit">Update password</button>
    </form>

    <p class="portal-meta">
      <a class="portal-link" href="{{ route('password.request', $portal ? ['portal' => $portal->value] : []) }}">Request another reset link</a>
    </p>
  </section>
@endsection
