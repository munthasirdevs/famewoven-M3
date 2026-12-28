@extends('admin.layouts.app')

@section('title', 'God Mode')
@section('header_title', 'God Mode')
@section('content')
@php($enabled = $policy['enabled'] ?? false)
<div class="gm-panel">
  <section class="gm-master" id="control-master">
    <div>
      <h2>God Mode is {{ $enabled ? 'on' : 'off' }}</h2>
      <p>{{ $enabled ? 'Your page settings are active. Turn off God Mode to pause them without losing your choices.' : 'All pages follow their usual access rules. Turn on God Mode to apply the choices below.' }}</p>
    </div>
    <form method="POST" action="{{ route('admin.god-mode.update') }}">
      @csrf @method('PATCH')
      <input type="hidden" name="page" value="master">
      <button class="gm-switch" type="submit" role="switch" aria-label="God Mode" aria-checked="{{ $enabled ? 'true' : 'false' }}" name="state" value="{{ $enabled ? 'off' : 'on' }}"><span></span></button>
    </form>
  </section>
  <nav class="gm-links" aria-label="Admin tools">
    @if (\App\Support\PageAccess::visible('admin.staff.index'))
      <a href="{{ route('admin.staff.index') }}">Manage staff access</a>
    @endif
    <a href="{{ route('admin.god-settings.index') }}">Advanced settings</a>
  </nav>
  @php($googleOn = ($policy['google_sign_in'] ?? false) === true)
  <section id="control-google" class="gm-master">
    <div>
      <h2>Google sign-in is {{ $googleOn ? 'on' : 'off' }}</h2>
      <p>This applies to every portal, even when page overrides are paused. Password sign-in stays available.</p>
      @if (!\App\Services\GoogleIdentity::configured())
        <p>Google sign-in requires a configured client and callback before it can be used.</p>
      @endif
    </div>
    <form method="POST" action="{{ route('admin.god-mode.update') }}">
      @csrf @method('PATCH')
      <input type="hidden" name="page" value="google">
      <button class="gm-switch" type="submit" role="switch" aria-label="Google sign-in" aria-checked="{{ $googleOn ? 'true' : 'false' }}" name="state" value="{{ $googleOn ? 'off' : 'on' }}"><span></span></button>
    </form>
  </section>
  <h2>Page availability</h2>
  <nav class="gm-jumps" aria-label="Page groups">
    @foreach ($groups as $name => $group)
      <a href="#group-{{ $loop->index }}">{{ $name }}</a>
    @endforeach
  </nav>
  <p>Hidden pages disappear from navigation and return a 404. Disabled pages stay listed but block access. Maintenance and coming soon show a notice and stop submissions.</p>
  @foreach ($groups as $name => $group)
    <section class="gm-list" id="group-{{ $loop->index }}">
      <h3>{{ $name }}</h3>
      @foreach ($group as $key => $item)
        @php($current = $policy['pages'][$key] ?? 'live')
        <form id="control-{{ $key }}" method="POST" action="{{ route('admin.god-mode.update') }}" class="gm-row">
          @csrf @method('PATCH')
          <input type="hidden" name="page" value="{{ $key }}">
          <label for="state-{{ $key }}">{{ $item[0] }}</label>
          <select id="state-{{ $key }}" name="state" @class(['gm-changed' => $current !== 'live'])>
            @foreach ($states as $value => $label)
              <option value="{{ $value }}" @selected($value === $current)>{{ $label }}</option>
            @endforeach
          </select>
          <button type="submit" aria-label="Save {{ $item[0] }}">Save</button>
          <button class="gm-switch" type="submit" role="switch" aria-label="Show {{ $item[0] }}" aria-checked="{{ $current === 'hidden' ? 'false' : 'true' }}"
            name="state" value="{{ $current === 'hidden' ? 'live' : 'hidden' }}" title="{{ $current === 'hidden' ? 'Make live' : 'Hide page' }}"><span></span></button>
        </form>
      @endforeach
    </section>
  @endforeach
  <p>Sign-in, sign-out, recovery, privacy, account security and God Mode stay available. A section setting takes priority over its individual pages. Staff permissions apply even when God Mode is off.</p>
</div>
@endsection
