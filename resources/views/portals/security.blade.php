@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Account security')
@section('header_title', 'Account security')

@php
  $isAdmin = $portal === \App\Enums\Portal::Admin;
@endphp

@push('styles')
  <style>
    .account-security {
      display: grid;
      gap: 1.5rem;
      width: min(100%, 56rem);
      margin-inline: auto;
      color: #f2f5ec;
      font: 1rem/1.5 system-ui, sans-serif;
    }

    .account-security h2,
    .account-security h3,
    .account-security p,
    .account-security dl,
    .account-security dd,
    .account-security form { margin: 0; }

    .account-security h2 { font-size: 1.125rem; font-weight: 700; }
    .account-security h3 { font-size: 1rem; font-weight: 600; overflow-wrap: anywhere; }
    .account-security p,
    .account-security dt { color: #aab6a2; }
    .account-security header > p { margin-top: .5rem; }
    .account-security a { display: inline-flex; align-items: center; min-height: 2.75rem; color: #d4f54f; text-decoration: underline; text-underline-offset: .2em; }

    .account-session-list { margin: .875rem 0 0; padding: 0; list-style: none; }

    .account-session-row {
      display: grid;
      gap: .75rem;
      padding-block: 1rem;
      border-top: 1px solid #303b2b;
    }

    .account-session-row:last-child { padding-bottom: 0; }
    .account-session-row dt,
    .account-session-row dd,
    .account-session-row p { font-size: .875rem; }

    .account-session-current {
      display: inline-block;
      margin: .375rem 0 0;
      padding: .125rem .5rem;
      border: 1px solid #495733;
      border-radius: .375rem;
      color: #d4f54f;
      font-size: .8125rem;
      font-weight: 600;
    }

    .account-security button {
      min-height: 2.75rem;
      padding: .5rem .875rem;
      border: 1px solid #6a7763;
      border-radius: .5rem;
      background: #151b13;
      color: #f2f5ec;
      font: 600 .875rem/1.4 system-ui, sans-serif;
      cursor: pointer;
    }

    .account-security button:hover { border-color: #d4f54f; }
    .account-security :is(a, button):focus-visible { outline: 2px solid #d4f54f; outline-offset: 3px; }
    .account-security #sign-out-everywhere-action { border-color: #a37068; color: #ffb4ab; }
    .account-security .workspace-empty { margin-top: .875rem; }
    .account-security .account-session-revoke-all { display: grid; gap: .875rem; align-items: center; }

    @media (min-width: 44rem) {
      .account-session-row { grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr) auto; align-items: center; }
      .account-security .account-session-revoke-all { grid-template-columns: minmax(0, 1fr) auto; }
    }
  </style>
@endpush

@section('content')
  <div class="account-security">
    <header>
      <a href="{{ route($isAdmin ? 'admin.profile' : $portal->homeRoute()) }}">{{ $isAdmin ? 'Back to profile' : 'Back to workspace' }}</a>
      <p>Review the devices signed in to your account. Device descriptions are approximate.</p>
    </header>

    @include('portals.security-methods')

    <section class="workspace-panel" aria-labelledby="active-sessions-title">
      <h2 id="active-sessions-title">Active sessions</h2>

      @if ($records->isEmpty())
        <p class="workspace-empty">No active sessions to show.</p>
      @else
        <ul class="account-session-list" role="list">
          @foreach ($records as $record)
            @php
              $isCurrentDevice = (string) $record->id === (string) $currentSessionId;
              $sessionPortal = \App\Enums\Portal::tryFrom($record->portal);
              $tz = config('app.timezone');
              $lastActive = \Illuminate\Support\Carbon::createFromTimestamp($record->last_activity_at, $tz);
              $loginAt = \Illuminate\Support\Carbon::createFromTimestamp($record->created_at ?? $record->last_activity_at, $tz);
              $meta = $sessionDetails[$record->id] ?? null;
              $deviceName = $record->device_name ?: ($meta['device_name'] ?? 'Desktop');
              $networkLabel = $isAdmin
                  ? ($record->ip_address ?: 'Unavailable')
                  : \App\Services\IpSecurityService::maskIp($record->ip_address);
            @endphp
            <li class="account-session-row" @if ($isCurrentDevice) data-current-session @endif>
              <div>
                <h3>{{ $record->device_description }}</h3>
                <p>
                  {{ $sessionPortal?->viewData()['label'] ?? 'Workspace' }} portal · {{ $deviceName }}
                  · IP: {{ $networkLabel }}
                  @if (!empty($record->country))
                    · {{ $record->country }}
                  @endif
                </p>
                @if ($isCurrentDevice)
                  <span class="account-session-current">This device</span>
                @endif
              </div>
              <dl>
                <dt>Signed in</dt>
                <dd>
                  <time datetime="{{ $loginAt->toIso8601String() }}">{{ $loginAt->format('M j, Y \a\t H:i T') }}</time>
                </dd>
                <dt>Last active</dt>
                <dd id="account-session-activity-{{ $loop->index }}">
                  <time datetime="{{ $lastActive->toIso8601String() }}">{{ $lastActive->format('M j, Y \a\t H:i T') }}</time>
                </dd>
              </dl>

              @unless ($isCurrentDevice)
                <form action="{{ route($portal->routeName('security.revoke'), ['sessionRecord' => $record->id]) }}" method="POST">
                  @csrf
                  <button type="submit" aria-label="End session for {{ $record->device_description }}"
                    aria-describedby="account-session-activity-{{ $loop->index }}">End session</button>
                </form>
              @endunless
            </li>
          @endforeach
        </ul>
      @endif
    </section>

    <section class="workspace-panel account-session-revoke-all" aria-labelledby="sign-out-everywhere-title">
      <header>
        <h2 id="sign-out-everywhere-title">Sign out on every device</h2>
        <p id="sign-out-everywhere-description">Ends every session for this account, including this device. You’ll need to sign in again.</p>
      </header>
      <form action="{{ route($portal->routeName('security.revoke-all')) }}" method="POST">
        @csrf
        <button id="sign-out-everywhere-action" type="submit" aria-describedby="sign-out-everywhere-description">Sign out everywhere</button>
      </form>
    </section>
  </div>
@endsection
