@extends('portals.shell')

@php
  $staffInvitation = array_key_exists($onboarding->role, \App\Models\User::roles());
  $heading = $staffInvitation ? 'Accept your invitation' : 'Verify your email';
@endphp

@section('title', $heading)

@push('head')
  <meta name="referrer" content="strict-origin">
@endpush

@section('content')
  <header class="portal-heading">
    <p class="portal-context">{{ \Illuminate\Support\Str::headline($onboarding->role) }}</p>
    <h1>{{ $heading }}</h1>
    @if ($staffInvitation)
      <p>Accept the staff invitation sent to {{ $onboarding->email }}.</p>
    @else
      <p>Confirm {{ $onboarding->email }} before your access request can be reviewed.</p>
    @endif
  </header>

  <section class="portal-card" aria-label="Email verification">
    @include('portals.notices')

    @if ($requiresSignIn)
      <p>Sign in to the existing account for this email, then reopen the link from your email.</p>
      @auth
        <form method="POST" action="{{ route('admin.logout') }}">
          @csrf
          <button class="portal-button portal-button--secondary" type="submit">Sign out of the current account</button>
        </form>
      @endauth
      <nav class="portal-meta" aria-label="Sign-in options">
        @foreach (\App\Enums\Portal::cases() as $entry)
          <a class="portal-link" href="{{ route($entry->routeName('login')) }}" rel="noreferrer">{{ $entry->viewData()['title'] }}</a>
        @endforeach
      </nav>
    @else
      <form class="portal-form" method="POST" action="{{ route('onboarding.claim', ['token' => $token]) }}">
        @csrf

        @if ($requiresPassword)
          <div class="portal-field">
            <label for="name">Full name</label>
            <input class="portal-input" id="name" name="name" type="text" value="{{ is_string(old('name')) ? old('name') : $onboarding->name }}"
              autocomplete="name" maxlength="255" required
              @if ($errors->has('name')) aria-invalid="true" aria-describedby="portal-errors" @endif>
          </div>

          <div class="portal-field">
            <label for="password">Create a password</label>
            <input class="portal-input" id="password" name="password" type="password" autocomplete="new-password"
              minlength="15" required aria-describedby="password-guidance{{ $errors->has('password') ? ' portal-errors' : '' }}"
              @if ($errors->has('password')) aria-invalid="true" @endif>
            <span id="password-guidance" class="portal-meta">Use at least 15 characters.</span>
          </div>

          <div class="portal-field">
            <label for="password_confirmation">Confirm password</label>
            <input class="portal-input" id="password_confirmation" name="password_confirmation" type="password"
              autocomplete="new-password" minlength="15" required>
          </div>
        @elseif ($requiresCurrentPassword)
          <div class="portal-field">
            <label for="current_password">Current password</label>
            <input class="portal-input" id="current_password" name="current_password" type="password"
              autocomplete="current-password" required
              @if ($errors->has('current_password')) aria-invalid="true" aria-describedby="portal-errors" @endif>
          </div>
        @endif

        <button class="portal-button" type="submit">{{ $staffInvitation ? 'Accept invitation' : 'Verify email' }}</button>
      </form>
    @endif
  </section>
@endsection
