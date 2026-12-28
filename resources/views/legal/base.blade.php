@extends('layouts.app')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/legal.css') }}">
@endpush

@section('content')
  <div class="legal-page">
    <div class="legal-page__inner">
      <header id="legal-content" class="legal-hero">
        @if (\App\Support\PageAccess::visible('home'))<a href="{{ route('home') }}" class="legal-back">← Back to home</a>@endif
        <p class="legal-kicker">Famewoven / Policies</p>
        <h1>@yield('legal_heading')</h1>
        <p class="legal-summary">@yield('legal_summary')</p>
      </header>

      <div class="legal-layout">
        <nav class="legal-nav" aria-label="Policy pages">
          <p class="legal-nav__label">On this site</p>
          <a href="{{ route('legal.cookies') }}" @if(request()->routeIs('legal.cookies')) aria-current="page" @endif>Cookie Preferences <span aria-hidden="true">↗</span></a>
          <a href="{{ route('legal.privacy') }}" @if(request()->routeIs('legal.privacy')) aria-current="page" @endif>Privacy Policy <span aria-hidden="true">↗</span></a>
          <a href="{{ route('legal.terms') }}" @if(request()->routeIs('legal.terms')) aria-current="page" @endif>Terms of Service <span aria-hidden="true">↗</span></a>
        </nav>

        <article class="legal-content">
          @yield('legal_body')
        </article>
      </div>
    </div>
  </div>
@endsection
