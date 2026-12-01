@if (auth()->check() && session()->has('portal_session'))
  <style id="portal-session-styles">
    .portal-session-dialog {
      box-sizing: border-box;
      width: min(calc(100% - 2rem), 27rem);
      max-height: calc(100% - 2rem);
      margin: auto;
      padding: clamp(1.25rem, 4vw, 2rem);
      border: 1px solid #6a7763;
      border-radius: 1rem;
      background: #10150e;
      color: #f2f5ec;
      font: 1rem/1.5 system-ui, sans-serif;
      box-shadow: 0 1.25rem 3rem #0008;
    }

    .portal-session-dialog::backdrop { background: #080a07ef; }
    .portal-session-dialog h2 { margin: 0 0 .75rem; font-size: 1.5rem; font-weight: 700; line-height: 1.2; }
    .portal-session-dialog p { margin: 0; color: #aab6a2; }
    .portal-session-dialog [data-session-feedback]:not(:empty) { margin-top: .75rem; color: #ffb4ab; }

    .portal-session-dialog .session-actions {
      display: flex;
      flex-wrap: wrap;
      gap: .5rem;
      margin-top: 1.5rem;
    }

    .portal-session-dialog .session-control {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-height: 2.75rem;
      padding: .5rem .875rem;
      border: 1px solid #6a7763;
      border-radius: .5rem;
      background: #151b13;
      color: #f2f5ec;
      font: 600 .875rem/1.4 system-ui, sans-serif;
      text-align: center;
      text-decoration: none;
      cursor: pointer;
    }

    .portal-session-dialog .session-control[hidden] { display: none; }
    .portal-session-dialog .session-control:hover { border-color: #d4f54f; }
    .portal-session-dialog .session-control:focus-visible { outline: 2px solid #d4f54f; outline-offset: 3px; }
    .portal-session-dialog .session-control:disabled { opacity: .65; cursor: wait; }
    .portal-session-dialog .session-control--primary { border-color: #d4f54f; background: #d4f54f; color: #080a07; }
  </style>

  <dialog class="portal-session-dialog" aria-labelledby="portal-session-title" aria-describedby="portal-session-explanation"
    data-portal-session data-user-id="{{ auth()->id() }}" data-session-version="{{ session('portal_session.epoch') }}"
    data-csrf="{{ csrf_token() }}" data-status-url="{{ route('portal.session.status') }}"
    data-activity-url="{{ route('portal.session.activity') }}" data-sign-in-url="{{ $sessionSignInUrl }}">
    <h2 id="portal-session-title" data-session-title>Your session is about to expire</h2>
    <p id="portal-session-explanation" data-session-explanation>Stay signed in or finish your changes before the session ends.</p>
    <p data-session-feedback role="status"></p>
    <div class="session-actions">
      <button class="session-control session-control--primary" type="button" data-session-stay>Stay signed in</button>
      <button class="session-control" type="button" data-session-dismiss>Continue editing</button>
      <a class="session-control session-control--primary" href="{{ $sessionSignInUrl }}" target="_blank"
        rel="noopener noreferrer" data-session-sign-in hidden>Sign in again (new tab)</a>
      <button class="session-control session-control--primary" type="button" data-session-reload hidden>Reload workspace</button>
    </div>
  </dialog>
  <script src="{{ asset('js/portal-session.js') }}" defer></script>
@endif
