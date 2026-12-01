@extends('portals.shell')

@php
  $heading = match ($mode) {
      'setup' => 'Confirm your account',
      'register' => 'Set up a passkey',
      'verify' => 'Confirm your sign-in',
  };
@endphp

@section('title', $heading)

@push('head')
  <meta name="referrer" content="strict-origin">
  @if ($mode !== 'setup')
    <script src="{{ asset('js/mfa-passkeys.js') }}" defer></script>
  @endif
@endpush

@section('content')
  <header class="portal-heading">
    <p class="portal-context">{{ $portal->viewData()['label'] }}</p>
    <h1>{{ $heading }}</h1>
    @if ($mode === 'setup')
      <p>Enter the setup code from your email or workspace administrator.</p>
    @elseif ($mode === 'register')
      <p>Create a passkey, then use it to confirm your sign-in.</p>
    @else
      <p>Use your passkey to complete this sign-in.</p>
    @endif
  </header>

  <section class="portal-card" aria-label="Sign-in verification"
    @if ($mode !== 'setup')
      data-mfa-passkey="{{ $mode }}"
      data-options-url="{{ route($mode === 'register' ? 'mfa.passkey.registration' : 'mfa.passkey.assertion') }}"
      data-credential-url="{{ route($mode === 'register' ? 'mfa.passkey.register' : 'mfa.passkey.verify') }}"
      data-csrf="{{ csrf_token() }}"
    @endif>
    @include('portals.notices')

    <div class="portal-form" data-mfa-controls>
      @if ($mode === 'setup')
        <form class="portal-form" method="POST" action="{{ route('mfa.setup.verify') }}">
          @csrf
          <div class="portal-field">
            <label for="setup_code">Setup code</label>
            <input class="portal-input" type="text" id="setup_code" name="setup_code" inputmode="numeric"
              autocomplete="one-time-code" required
              @if ($errors->has('setup_code')) aria-invalid="true" aria-describedby="portal-errors" @endif>
          </div>
          <button class="portal-button" type="submit">Verify code</button>
        </form>

        <form class="portal-meta" method="POST" action="{{ route('mfa.email') }}">
          @csrf
          <button class="portal-button portal-button--secondary" type="submit">
            {{ $setupEmailSent ? 'Send another code' : 'Send setup code' }}
          </button>
        </form>
      @else
        <button class="portal-button" type="button" data-mfa-start aria-describedby="passkey-status" hidden>
          {{ $mode === 'register' ? 'Create a passkey' : 'Use my passkey' }}
        </button>
        <p id="passkey-status" class="portal-meta" role="status" data-mfa-status></p>
        <noscript><p class="portal-notice">Enable JavaScript to use a passkey.</p></noscript>

        @if ($mode === 'verify' && $canUseRecovery)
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
      @endif

      <form class="portal-meta" method="POST" action="{{ route('mfa.cancel') }}">
        @csrf
        <button class="portal-button portal-button--secondary" type="submit">Cancel sign-in</button>
      </form>
    </div>

    @if ($mode !== 'setup')
      <section data-mfa-recovery-result hidden aria-labelledby="recovery-result-heading">
        <h2 id="recovery-result-heading" tabindex="-1" data-mfa-recovery-heading>Save your recovery codes</h2>
        <p>Keep these codes private and somewhere you can access without your passkey. Each code works once. These codes are shown only here.</p>
        <ul data-mfa-recovery-codes></ul>
        <a class="portal-link" data-mfa-continue>Continue to workspace</a>
      </section>
    @endif
  </section>
@endsection
