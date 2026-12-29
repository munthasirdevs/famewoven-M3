@extends('layouts.app')

@section('title', 'Book a Strategy Call | Famewoven')
@section('description', 'Request a creator campaign quote or a strategy call for your AI or software product. Tell us about your audience, goals and budget.')

@section('content')
<div class="fw-home fw-inside">
  <div class="fw-block brief-layout">
    <header class="brief-lead" data-enter>
      <p class="fw-eyebrow">Contact</p>
      <h1>Book a <em>strategy call.</em></h1>
      <p>Send a few details about your product. We’ll review the brief and email you to arrange a call.</p>
      @if ($service)
        <p class="brief-choice">{{ config('service_catalog')[$service] }}</p>
      @endif
      <a class="fw-link" href="mailto:{{ $siteEmail }}">{{ $siteEmail }} <span aria-hidden="true">↗</span></a>
      @if ($sitePhone)
        <a class="fw-link" href="tel:{{ preg_replace('/[^0-9+]/', '', $sitePhone) }}">{{ $sitePhone }} <span aria-hidden="true">↗</span></a>
      @endif
      @if ($siteWhatsapp)
        <a class="fw-link" href="https://wa.me/{{ $siteWhatsapp }}">Message us on WhatsApp <span aria-hidden="true">↗</span></a>
      @endif
      <a class="fw-link" href="{{ route('portal.client.login') }}">Brand sign in <span aria-hidden="true">↗</span></a>
    </header>
    <section class="brief-panel" aria-label="Request a strategy call">
      @if (!session('success'))
        <form action="{{ route('contact.store') }}" id="strategy-call-form" method="POST">
          @include('components.brief-start', ['prefix'=>'strategy-call'])
          @if ($service)<input type="hidden" name="service" value="{{ $service }}">@endif
          @include('components.brand-brief')
          <button type="submit" class="fw-btn fw-lime">{{ $estimate ? 'Request a quote' : 'Request a strategy call' }} <span aria-hidden="true">→</span></button>
          <p class="brief-note">Your details will only be used to follow up on this inquiry. <a href="{{ route('legal.privacy') }}">Privacy policy</a></p>
        </form>
      @endif
      <div role="status" id="strategy-call-success" @class(['brief-sent', 'hidden'=>!session('success')])>
        <h2>Brief received</h2>
        <p>We’ll email you to arrange the next step.</p>
        <p id="strategy-call-ticket"></p>
      </div>
    </section>
  </div>
</div>
@endsection

@push('scripts')
  <script defer src="{{ asset('js/inquiry.js') }}?v={{ filemtime(public_path('js/inquiry.js')) }}"></script>
@endpush
