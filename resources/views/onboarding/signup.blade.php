@extends('portals.shell')

@section('title', 'Request access')

@section('content')
  <header class="portal-heading">
    <p class="portal-context">{{ $portal->viewData()['label'] }}</p>
    <h1>Request access</h1>
    <p>Verify your email so the workspace team can review your request.</p>
  </header>

  <section class="portal-card" aria-label="Access request">
    @include('portals.notices')

    <form class="portal-form" method="POST" action="{{ route($portal->routeName('signup.submit')) }}">
      @csrf

      <div class="portal-field">
        <label for="name">Full name</label>
        <input class="portal-input" id="name" name="name" type="text" value="{{ is_string(old('name')) ? old('name') : '' }}"
          autocomplete="name" maxlength="255" required
          @if ($errors->has('name')) aria-invalid="true" aria-describedby="portal-errors" @endif>
      </div>

      <div class="portal-field">
        <label for="email">Email address</label>
        <input class="portal-input" id="email" name="email" type="email" value="{{ is_string(old('email')) ? old('email') : '' }}"
          autocomplete="email" autocapitalize="none" spellcheck="false" maxlength="255" required
          @if ($errors->has('email')) aria-invalid="true" aria-describedby="portal-errors" @endif>
      </div>

      <button class="portal-button" type="submit">Send access request</button>
    </form>

    <div class="portal-meta">
      <a class="portal-link" href="{{ route($portal->routeName('login')) }}">Already have access? Sign in</a>
    </div>
  </section>
@endsection
