@extends('portals.shell')

@section('title', 'Confirm your sign-in')

@push('head')
  <meta name="referrer" content="strict-origin">
  <script src="{{ asset('js/mfa-passkeys.js') }}" defer></script>
@endpush

@section('content')
  <header class="portal-heading">
    <p class="portal-context">{{ $portal->viewData()['label'] }}</p>
    <h1>Confirm your sign-in</h1>
    <p>Choose a verification method to finish signing in.</p>
  </header>

  <section class="portal-card" aria-label="Sign-in verification"
    @if ($canUsePasskey)
    data-mfa-passkey="verify"
    data-options-url="{{ route('mfa.passkey.assertion') }}"
    data-credential-url="{{ route('mfa.passkey.verify') }}"
    data-csrf="{{ csrf_token() }}"
    @endif
  >
    @include('portals.notices')

    <div class="portal-form" data-mfa-controls>
      @if ($canUsePasskey)
      <button class="portal-button" type="button" data-mfa-start aria-describedby="passkey-status" hidden>
        Use my passkey
      </button>
      <p id="passkey-status" class="portal-meta" role="status" data-mfa-status></p>
      <noscript><p class="portal-notice">Enable JavaScript to use a passkey.</p></noscript>

      @endif
      @if ($canUseAuthenticator)
        <form class="portal-form" method="POST" action="{{ route('mfa.authenticator') }}">
          @csrf
          <label class="portal-field" for="otp">Authenticator code</label>
          <input class="portal-input" id="otp" name="otp" type="text" autocomplete="one-time-code"
            inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="6-digit code" required>
          <button class="portal-button" type="submit">Verify code</button>
        </form>
      @endif
      @if ($canUseRecovery)
        <details @if ($errors->has('recovery_code')) open @endif>
          <summary class="portal-link">Use a recovery code</summary>
          <form class="portal-form" method="POST" action="{{ route('mfa.recovery') }}">
            @csrf
            <div class="portal-field">
              <label for="recovery_code">Recovery code</label>
              <input class="portal-input" type="password" id="recovery_code" name="recovery_code"
                autocomplete="off" required
                @if ($errors->has('recovery_code')) aria-invalid="true" aria-describedby="portal-errors" @endif>
            </div>
            <button class="portal-button portal-button--secondary" type="submit">Verify recovery code</button>
          </form>
        </details>
      @endif

      <form class="portal-meta" method="POST" action="{{ route('mfa.cancel') }}">
        @csrf
        <button class="portal-button portal-button--secondary" type="submit">Cancel sign-in</button>
      </form>
    </div>
  </section>
@endsection
