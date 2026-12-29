@extends('portals.shell')

@php
  $audience = match ($portal->value) {
    'client' => 'Brand', 'influencer' => 'Creator', default => 'Partner',
  };
  $name = old('name', $identity['name'] ?? '');
  $email = old('email', $identity['email'] ?? '');
@endphp
@section('title', $audience.' signup')

@section('content')
  <header class="portal-heading">
    @if ($identity)
      <p class="portal-context" role="status">{{ $portal->value === 'client' ? 'Brand brief received' : 'Creator application received' }}</p>
    @endif
    <h1>{{ $audience }} signup</h1>
    <p>Confirm your details to get a verification link. Follow the link to finish setup. Our team reviews access before you can sign in.</p>
  </header>

  <section class="portal-card" aria-label="Access request">
    @include('portals.notices')

    <form class="portal-form" method="POST" action="{{ route($portal->routeName('signup.submit')) }}">
      @csrf

      <div class="portal-field">
        <label for="name">Full name</label>
        <input class="portal-input" id="name" name="name" type="text" value="{{ is_string($name) ? $name : '' }}"
          autocomplete="name" maxlength="255" required
          @if ($errors->has('name')) aria-invalid="true" aria-describedby="portal-errors" @endif>
      </div>

      <div class="portal-field">
        <label for="email">Email address</label>
        <input class="portal-input" id="email" name="email" type="email" value="{{ is_string($email) ? $email : '' }}"
          autocomplete="email" autocapitalize="none" spellcheck="false" maxlength="255" required
          @if ($errors->has('email')) aria-invalid="true" aria-describedby="portal-errors" @endif>
      </div>

      <button class="portal-button" type="submit">Send verification email</button>
    </form>

    <div class="portal-meta">
      <a class="portal-link" href="{{ route($portal->routeName('login')) }}">Already have access? Sign in</a>
    </div>
  </section>
@endsection
