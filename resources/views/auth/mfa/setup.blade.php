@extends('portals.shell')

@section('title', 'Verify your new sign-in method')
@push('head')
  <script src="{{ asset('js/security-methods.js') }}" defer></script>
@endpush
@section('content')
  <div class="portal-card portal-form">
    @isset($secret)
      <h1>Set up an authenticator app</h1>
      <p>Scan this QR code with Google Authenticator or another compatible app. You can also enter the setup key manually.</p>
      <img width="240" height="240" style="max-width:100%;height:auto" src="{{ $qr }}" alt="Authenticator setup QR code">
      <code style="overflow-wrap:anywhere">{{ $secret }}</code>
      <form method="POST" class="portal-form" action="{{ route('security.confirm-app', $portal->value) }}">
        @csrf
        <label for="setup-code">Enter the 6-digit code within five minutes</label>
        <input class="portal-input" id="setup-code" name="setup_code" autocomplete="one-time-code"
          inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required>
        <button class="portal-button">Verify authenticator</button>
      </form>
    @else
      <h1>Add a passkey</h1>
      <p>Create your passkey, then use it once to confirm that it works.</p>
      <form method="POST" class="portal-form" action="{{ route('security.confirm-key', $portal->value) }}"
        data-register="{{ route('security.register-key', $portal->value) }}" data-options="{{ $options }}">
        @csrf
        <input type="hidden" name="credential">
        <button type="button" class="portal-button" data-passkey-action>Create and verify passkey</button>
        <p role="status" data-passkey-feedback></p>
        <noscript>Enable JavaScript to create a passkey.</noscript>
      </form>
    @endisset
    <a class="portal-link" href="{{ route($portal->routeName('security')) }}">Back to Account security</a>
  </div>
@endsection
