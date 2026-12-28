@extends('legal.base')

@section('robots', 'noindex, follow')
@section('title', 'Cookie Preferences — Famewoven')
@section('description', 'Choose whether Famewoven may use optional analytics, and access or erase analytics data stored for this browser.')
@section('legal_heading', 'Cookie Preferences')
@section('legal_summary', 'Choose whether we may use optional analytics. Essential cookies keep the site and account features working.')

@push('page-scripts')
  <script defer src="{{ asset('js/cookie-preferences.js') }}?v={{ filemtime(public_path('js/cookie-preferences.js')) }}"></script>
@endpush

@section('legal_body')
  @php
    $analyticsChoice = \App\Support\AnalyticsConsent::choice(request());
    $analyticsBlocked = \App\Support\AnalyticsConsent::signalsBlock(request());
  @endphp

  <section class="legal-section cookie-settings">
    <form id="cookie-preferences" action="{{ request()->getBaseUrl().route('privacy.analytics-preference', absolute: false) }}"
          method="post" data-erase="{{ request()->getBaseUrl().route('privacy.analytics-delete', absolute: false) }}">
    @csrf
    <h2>Choose your cookies</h2>
    <p class="legal-status">Current setting <strong id="cookie-page-status">
      @if ($analyticsBlocked || $analyticsChoice === 'essential')
        Essential only
      @elseif ($analyticsChoice === 'analytics')
        Optional analytics allowed
      @else
        No choice saved. Analytics is off.
      @endif
    </strong></p>

    <fieldset class="legal-choice-grid" aria-label="Analytics preference">
      <label class="legal-choice">
        <input type="radio" name="cookie-page-choice" value="essential" @checked($analyticsBlocked || $analyticsChoice !== 'analytics')>
        <span><strong>Essential only</strong><small>Keep account sessions, form protection, and your saved choice. Optional analytics stay off.</small></span>
      </label>
      <label class="legal-choice">
        <input type="radio" name="cookie-page-choice" value="analytics" @checked(! $analyticsBlocked && $analyticsChoice === 'analytics') @disabled($analyticsBlocked)>
        <span><strong>Allow analytics</strong><small>Let us measure public page visits and completed strategy inquiries or creator applications.</small></span>
      </label>
    </fieldset>

    <p id="cookie-privacy-signal" class="legal-note" @if (! $analyticsBlocked) hidden @endif>Your browser's Do Not Track or Global Privacy Control setting keeps optional analytics off.</p>
    <button type="submit" id="cookie-page-save" class="legal-button" disabled>Save preferences</button>
    <noscript><p>Enable JavaScript to update your cookie preferences.</p></noscript>
    <p id="cookie-page-feedback" class="legal-feedback" role="status" aria-live="polite"></p>
    </form>
  </section>

  <section class="legal-section">
    <h2>Essential cookies</h2>
    <p>These cookies keep you signed in, protect forms and remember your choice in this browser for up to a year. Clearing site data removes your choice.</p>
    <h2>Optional analytics</h2>
    @if(config('performance.rum_sample_rate') > 0)
      <p>When you opt in, we also sample page speed and connection type without a visitor or account identifier.</p>
    @endif
    <p>With your permission, first-party analytics count successful visits to public pages and saved strategy inquiries or creator applications. Analytics records include event identifiers and times, the public page path, traffic source and referring site, broad device and browser details, masked IP addresses, a site-specific analytics identifier, and the opt-in policy version.</p>
    <p>New analytics records exclude form contents, account IDs, private paths, query strings, full IP addresses, and raw user-agent strings.</p>
  </section>

  <section class="legal-section">
    <h2>Your analytics data</h2>
    <p>View or erase records associated with this browser. Erasing your data also switches your choice to essential only.</p>
    <div class="legal-actions">
      <a href="{{ route('privacy.analytics-data') }}" class="legal-button legal-button--quiet">View my analytics data</a>
      <button type="button" id="cookie-page-erase" class="legal-button legal-button--quiet" disabled>Erase my analytics data</button>
    </div>
    <p id="cookie-erase-feedback" class="legal-feedback" role="status" aria-live="polite"></p>
  </section>
  <section class="legal-section">
    <h2>Privacy questions.</h2>
    <p>Read the <a href="{{ route('legal.privacy') }}">Privacy Policy</a> for retention and data rights details, or contact <a href="mailto:privacy@famewoven.com">privacy@famewoven.com</a>.</p>
  </section>
@endsection
