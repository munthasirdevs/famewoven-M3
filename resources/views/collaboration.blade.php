@extends('layouts.app')

@section('title', 'Collaboration for creators and brands on X | Famewoven')
@section('description', 'Apply to create sponsored posts for AI brands or send a brief for a creator campaign on X. Existing collaborators can sign in here.')

@section('content')
@php
  $prefix = $brand ? 'brand-form' : 'creator-form';
  $signup = \App\Support\PageAccess::state($portal->routeName('signup')) === 'live';
@endphp
<div class="fw-home fw-inside">
  <div class="fw-block brief-layout {{ $brand ? '' : 'creator-layout' }}">
    <header class="brief-lead" data-enter>
      <p class="fw-eyebrow">Collaboration</p>
      <nav class="brief-switch" aria-label="Choose how to collaborate">
        <a id="toggle-creators" href="{{ route('creators') }}" @if (!$brand) aria-current="page" @endif>For creators</a>
        <a id="toggle-brands" href="{{ route('creators', ['for' => 'brands']) }}" @if ($brand) aria-current="page" @endif>For brands</a>
      </nav>
      @if ($brand)
        <h1>Find creators for <em>your product.</em></h1>
        <p>Tell us what you’re building, who you want to reach and what a good result looks like. We’ll use your brief to suggest a campaign.</p>
      @else
        <h1>Create for <em>AI brands.</em></h1>
        <p>Tell us what you write about on X and who reads your posts. Set your own prices for posts, threads, quotes and reposts.</p>
      @endif
      <a class="fw-link" href="{{ route($portal->routeName('login')) }}">{{ $brand ? 'Brand sign in' : 'Creator sign in' }} <span aria-hidden="true">↗</span></a>
      @if ($signup)
        <ol class="brief-steps" aria-label="How it works">
          <li>{{ $brand ? 'Send your brief' : 'Send your application' }}</li>
          <li>Sign up and verify your email</li>
          <li>{{ $brand ? 'Wait for our team to approve access' : 'Manage your rates once we approve your profile' }}</li>
        </ol>
      @endif
    </header>
    <section class="brief-panel" aria-label="{{ $brand ? 'Brand brief' : 'Creator application' }}">
      @if (!session('success'))
        <form id="{{ $brand ? 'brand-brief-form' : 'creator-apply-form' }}" action="{{ route($brand ? 'collaboration.brand' : 'creators.store') }}" method="POST" data-collaboration-form="{{ $prefix }}">
          @include('components.brief-start')
          @if ($brand)
            @include('components.brand-brief')
          @else
            @include('components.creator-brief')
          @endif
          <button class="fw-btn fw-lime" type="submit">{{ $signup ? 'Continue to signup' : ($brand ? 'Send brand brief' : 'Send application') }} <span aria-hidden="true">→</span></button>
          <p class="brief-note">We use your details to review your {{ $brand ? 'brief' : 'application' }} and contact you. <a href="{{ route('legal.privacy') }}">Privacy policy</a></p>
        </form>
      @endif
      <div role="status" id="{{ $prefix }}-success" @class(['brief-sent', 'hidden' => !session('success')])>
        <h2>{{ $brand ? 'Brief received' : 'Application received' }}</h2>
        <p>Our team will review your details. We’ll contact you by email about next steps.</p>
      </div>
    </section>
  </div>
</div>
@endsection

@push('scripts')
  <script defer src="{{ asset('js/inquiry.js') }}?v={{ filemtime(public_path('js/inquiry.js')) }}"></script>
@endpush
