@extends('portals.shell')

@section('title', 'Reset your password')

@section('content')
  <div class="portal-heading">
    <h1>Reset your password</h1>
    <p>Enter the email address you use to sign in.</p>
  </div>

  <section class="portal-card" aria-label="Password reset request">
    @include('portals.notices')

    <form class="portal-form" method="POST" action="{{ route('password.email') }}">
      @csrf
      @if ($portal)
        <input type="hidden" name="portal" value="{{ $portal->value }}">
      @endif

      <div class="portal-field">
        <label for="email">Email address</label>
        <input class="portal-input" id="email" name="email" type="email" value="{{ old('email') }}"
          autocomplete="email" maxlength="255" required
          @if ($errors->has('email')) aria-invalid="true" aria-describedby="portal-errors" @endif>
      </div>

      <button class="portal-button" type="submit">Send reset link</button>
    </form>

    <p class="portal-meta">
      @if ($portal)
        <a class="portal-link" href="{{ route($portal->routeName('login')) }}">Return to sign in</a>
      @else
        @foreach (\App\Enums\Portal::cases() as $entry)
          @if ($entry !== \App\Enums\Portal::Admin)
            <a class="portal-link" href="{{ route($entry->routeName('login')) }}">{{ $entry->viewData()['title'] }}</a>
          @endif
        @endforeach
      @endif
    </p>
  </section>
@endsection
