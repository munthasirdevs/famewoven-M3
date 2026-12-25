@extends('legal.base')

@section('robots', 'noindex, follow')
@section('title', 'Cookie Preferences — Famewoven')
@section('description', 'Choose whether Famewoven may use optional analytics, and access or erase analytics data stored for this browser.')
@section('legal_heading', 'Cookie Preferences')
@section('legal_summary', 'Choose whether we may use optional analytics. Essential cookies keep the site and account features working.')

@section('legal_body')
  @php
    $analyticsChoice = \App\Support\AnalyticsConsent::choice(request());
    $analyticsBlocked = \App\Support\AnalyticsConsent::signalsBlock(request());
  @endphp

  <section class="legal-section">
    <span class="legal-section__number">01 / Your choice</span>
    <h2>Control optional analytics.</h2>
    <p class="legal-status">Current status: <strong id="cookie-page-status">
      @if ($analyticsBlocked)
        Essential only (browser privacy signal active)
      @elseif ($analyticsChoice === 'analytics')
        Optional analytics allowed
      @elseif ($analyticsChoice === 'essential')
        Essential only
      @else
        Not yet selected (optional analytics disabled)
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

    @if ($analyticsBlocked)
      <p class="legal-note">Your browser's Do Not Track or Global Privacy Control setting keeps optional analytics off.</p>
    @endif

    <div class="legal-actions">
      <button type="button" id="cookie-page-save" class="legal-button">Save preferences</button>
      <a href="{{ request()->getBaseUrl().route('privacy.analytics-data', absolute: false) }}" class="legal-button legal-button--quiet">View my analytics data</a>
      <button type="button" id="cookie-page-erase" class="legal-button legal-button--quiet">Erase my analytics data</button>
    </div>
    <p id="cookie-page-feedback" class="legal-feedback" role="status" aria-live="polite"></p>
  </section>

  <section class="legal-section">
    <span class="legal-section__number">02 / What each category does</span>
    <h2>Cookies and data.</h2>
    <p>Essential cookies support account sessions, form security, and remembering your analytics choice.</p>
    <p>With your permission, first-party analytics count successful visits to public pages and saved strategy inquiries or creator applications. Analytics records include event identifiers and times, the public page path, traffic source and referring site, broad device and browser details, masked IP addresses, a site-specific analytics identifier, and the opt-in policy version.</p>
    <p>New analytics records exclude form contents, account IDs, private paths, query strings, full IP addresses, and raw user-agent strings.</p>
  </section>

  <section class="legal-section">
    <span class="legal-section__number">03 / More information</span>
    <h2>Privacy questions.</h2>
    <p>Read the <a href="{{ route('legal.privacy') }}">Privacy Policy</a> for retention and data rights details, or contact <a href="mailto:privacy@famewoven.com">privacy@famewoven.com</a>.</p>
  </section>
@endsection
