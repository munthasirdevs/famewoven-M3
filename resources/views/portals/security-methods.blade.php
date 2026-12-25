@php
  $linked = (bool) auth()->user()->google_subject_hash;
  $factorCount = $passkeys->count() + (int) $hasApp;
  $canEnroll = config('security.passkey_enrollment') || config('security.authenticator_enrollment');
  $canLink = $googleAvailable && ($factorCount || !auth()->user()->requiresMultiFactor());
@endphp
@if ($googleAvailable || $linked || $factorCount || $canEnroll)
  @push('scripts')
    <script src="{{ asset('js/security-methods.js') }}" defer></script>
  @endpush
  @push('styles')
    <style>
      .account-security .method-form { display:grid; gap:1rem; max-width:33rem; margin-top:1rem }
      .method-form :is(input,select) { display:block; width:100%; border:1px solid #586252; background:#121710; border-radius:.5rem; color:#f2f5ec; padding:.75rem; font:inherit; margin-top:.25rem }
      .method-form :is(input,select):focus { outline:2px solid #d4f54f; outline-offset:2px }
      .method-form summary { cursor:pointer; color:#d4f54f }
      .account-security .method-form button[type="submit"] { background:#d4f54f; color:#121710 }
      .account-security .method-form [role="status"]:empty { display:none }
    </style>
  @endpush
  <section class="workspace-panel" aria-labelledby="methods-heading">
    <h2 id="methods-heading">Sign-in methods</h2>
    @if ($linked || $googleAvailable)
      <p>Google sign-in is {{ $linked ? 'linked' : 'not linked' }}.</p>
      @if (!$linked && !$canLink)
        <p>Add a passkey or authenticator app before linking Google to this account.</p>
      @endif
    @endif
    <p>{{ $hasApp ? 'Authenticator app enabled.' : 'No authenticator app connected.' }}
      {{ $passkeys->count() }} {{ Str::plural('passkey', $passkeys->count()) }} registered.</p>
    @foreach ($passkeys as $key)
      <p>Passkey #{{ $key->id }} added {{ $key->verified_at->format('M j, Y') }}</p>
    @endforeach
    <p>Once enrolled, you will need a second factor with either sign-in method. Add a replacement before removing your last factor.</p>
    @if (!$canLink && !$linked && !$canEnroll && !$factorCount)
      <p>Contact your workspace administrator to enable second-factor setup.</p>
    @else
    <form class="method-form" action="{{ route('security.change', $portal->value) }}" method="POST"
      data-proof="{{ route('security.proof', $portal->value) }}">
      @csrf
      <label>Change sign-in settings
        <select name="operation" required>
          <option value="">Choose an action</option>
          @if ($linked)
            <option value="unlink">Disconnect Google</option>
          @elseif ($canLink)
            <option value="link">Link Google</option>
          @endif
          @if (config('security.authenticator_enrollment'))
            <option value="authenticator">{{ $hasApp ? 'Replace' : 'Set up' }} authenticator app</option>
          @endif
          @if (config('security.passkey_enrollment'))
            <option value="passkey">Add a passkey</option>
          @endif
          @if ($factorCount > 1)
            @if ($hasApp)<option value="remove-app">Remove authenticator app</option>@endif
            @foreach ($passkeys as $key)
              <option value="remove-key-{{ $key->id }}">Remove passkey #{{ $key->id }}</option>
            @endforeach
          @endif
          @if ($factorCount)<option value="codes">Replace all recovery codes</option>@endif
        </select>
      </label>
      <label>Current password
        <input type="password" autocomplete="current-password" name="password" required>
      </label>
      @if ($factorCount)
        <p>Confirm this change with a current factor or one recovery code. Saving changes ends your other sessions.</p>
        @if ($hasApp)
          <label>Authenticator code
            <input type="text" name="otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code">
          </label>
        @endif
        @if ($passkeys->isNotEmpty())
          <input type="hidden" name="credential">
          <button type="button" data-passkey-action>Confirm and continue with a passkey</button>
          <p role="status" data-passkey-feedback></p>
        @endif
        <details>
          <summary>Use a recovery code</summary>
          <label>Single-use recovery code<input type="password" name="recovery_code" autocomplete="off"></label>
        </details>
      @endif
      <button type="submit">{{ $factorCount ? 'Continue with a code' : 'Continue' }}</button>
    </form>
    @endif
  </section>
@endif
