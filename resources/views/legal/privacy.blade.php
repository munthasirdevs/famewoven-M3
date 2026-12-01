@extends('legal.base')

@section('title', 'Privacy Policy — Famewoven')
@section('description', 'How Famewoven handles security data, optional analytics, staff presence, retention, and privacy requests.')
@section('legal_heading', 'Privacy Policy')
@section('legal_summary', 'How we handle site analytics, account security, and the information you share with Famewoven.')

@section('legal_body')
  <section class="legal-section">
    <span class="legal-section__number">01 / Security and analytics</span>
    <h2>Separate purposes, separate choices.</h2>
    <p>Essential authentication, CSRF protection, rate limiting, and audit trails run to protect accounts and legal records. Optional analytics telemetry respects explicit visitor consent and cannot be enabled silently through security preferences.</p>
    <p>You can review or change your analytics choice on the <a href="{{ route('legal.cookies') }}">Cookie Preferences page</a>.</p>
  </section>

  <section class="legal-section">
    <span class="legal-section__number">02 / Staff presence</span>
    <h2>Monitoring transparency.</h2>
    <p>Staff availability reflects ordinary session activity for workload coordination. Famewoven does not perform covert keystroke logging, screen recording, webcam access, or precise geolocation tracking.</p>
  </section>

  <section class="legal-section">
    <span class="legal-section__number">03 / Retention and requests</span>
    <h2>Your data and your rights.</h2>
    <p>Analytics detail records purge after 30 days; financial records follow statutory accounting retention schedules. Request access or erasure through the self-service controls on the <a href="{{ route('legal.cookies') }}">Cookie Preferences page</a>, or email <a href="mailto:privacy@famewoven.com">privacy@famewoven.com</a>.</p>
  </section>
@endsection
