@extends('layouts.app')

@section('title', 'Founder/CEO Campaigns — Famewoven')
@section('description', 'Creator campaigns aimed at builders, founders and decision-makers on X. Position your AI or tech brand where founders hang out.')

@section('content')
<div class="pt-36 pb-24 px-6 sm:px-10 lg:px-16 max-w-[1280px] mx-auto">
<div class="mb-6 flex items-center gap-2 text-xs font-mono text-[#9AA391]">
      @if (\App\Support\PageAccess::visible('services.index'))<a href="{{ route('services.index') }}" class="inline-flex items-center min-h-[44px] py-1 hover:text-[#D4F54F] transition-colors">Services</a>@endif
      <span>/</span>
      <span class="text-[#D4F54F]">Campaigns</span>
    </div>

    <!-- 1. Hero -->
    <div class="max-w-3xl mb-16">
      <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full border border-[#D4F54F]/30 bg-[#D4F54F]/10 text-xs font-mono font-semibold text-[#D4F54F] mb-4">
        Campaigns Pillar
      </div>
      <h1 class="font-head text-4xl sm:text-6xl font-bold tracking-tight text-[#F2F5EC] mb-4">Founder/CEO Campaigns</h1>
      <p class="text-xl text-[#9AA391] mb-8 leading-relaxed font-normal">
        Creator campaigns aimed at builders, founders and decision-makers. B2B enterprise software and developer infrastructure marketed through the peers decision-makers already respect.
      </p>
      <div class="flex flex-wrap items-center gap-4">
        @if (\App\Support\PageAccess::visible('contact'))<a href="{{ route('contact', ['service' => $serviceSlug]) }}" class="btn-swap glass glass--lime glass--pill px-8 py-4 text-xs font-mono font-bold uppercase tracking-wider text-[#101210] shadow-xl">
          <span class="btn-text-wrap"><span class="btn-text-primary">Start a brief</span><span class="btn-text-clone">Start a brief</span></span>
        </a>@endif
        @if (\App\Support\PageAccess::visible('services.index'))<a href="{{ route('services.index') }}" class="glass glass--pill px-6 py-4 text-xs font-mono uppercase tracking-wider text-[#F2F5EC] hover:text-[#D4F54F] transition-colors">
          ← All Services
        </a>@endif
      </div>
    </div>

    <!-- 2. Two Columns -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-20">
      <div class="glass p-8 border-l-4 border-l-[#D4F54F]">
        <div class="label-caps text-[#D4F54F] mb-3">Who it's for</div>
        <ul class="space-y-3 text-sm text-[#F2F5EC]">
          <li class="flex items-start gap-2"><span class="text-[#D4F54F] font-bold">✓</span> B2B SaaS, dev tools, cloud platforms, cybersecurity, and enterprise infrastructure.</li>
          <li class="flex items-start gap-2"><span class="text-[#D4F54F] font-bold">✓</span> Brands selling high-ACV contracts where traditional ads bounce off skeptical CTOs.</li>
          <li class="flex items-start gap-2"><span class="text-[#D4F54F] font-bold">✓</span> Establishing executive authority and founder-level category respect.</li>
        </ul>
      </div>

      <div class="glass p-8 border-l-4 border-l-rose-500/60">
        <div class="label-caps text-rose-400 mb-3">Who it's not for</div>
        <ul class="space-y-3 text-sm text-[#9AA391]">
          <li class="flex items-start gap-2"><span class="text-rose-400 font-bold">✕</span> Cheap consumer impulse buys or fast-fashion e-commerce.</li>
          <li class="flex items-start gap-2"><span class="text-rose-400 font-bold">✕</span> Surface-level influencer pitches with no technical understanding.</li>
        </ul>
      </div>
    </div>

    <!-- 3. Deliverables -->
    <div class="glass p-6 sm:p-10 mb-16 sm:mb-20">
      <div class="label-caps text-[#D4F54F] mb-3">Executive Infiltration</div>
      <h2 class="font-head text-3xl font-bold text-[#F2F5EC] mb-8">What Founder/CEO Campaigns Deliver</h2>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <div class="glass glass--sub p-6">
          <span class="font-mono text-xs text-[#D4F54F] block mb-2">01 / Peer Trust</span>
          <h3 class="font-head text-lg font-bold text-[#F2F5EC] mb-1">Peer-to-Peer Endorsement</h3>
          <p class="text-xs text-[#9AA391]">Content produced by real tech operators, angel investors, and experienced engineers who understand the architecture.</p>
        </div>
        <div class="glass glass--sub p-6">
          <span class="font-mono text-xs text-[#D4F54F] block mb-2">02 / High ACV</span>
          <h3 class="font-head text-lg font-bold text-[#F2F5EC] mb-1">Executive Feed Penetration</h3>
          <p class="text-xs text-[#9AA391]">Placed where enterprise software buyers actually spend their idle time: tech discussions on X.</p>
        </div>
        <div class="glass glass--sub p-6">
          <span class="font-mono text-xs text-[#D4F54F] block mb-2">03 / Attribution</span>
          <h3 class="font-head text-lg font-bold text-[#F2F5EC] mb-1">Demo Pipeline Tracking</h3>
          <p class="text-xs text-[#9AA391]">Connecting creator exposure directly to qualified enterprise demo bookings and inbound pipeline.</p>
        </div>
      </div>
    </div>

    <!-- 4. FAQ -->
    <div class="service-faq mb-20">
      @include('components.service-faq-intro')
      <div class="faq-accordion-item glass">
        <button class="faq-trigger w-full p-5 text-left flex justify-between font-semibold text-sm sm:text-base text-[#F2F5EC]" aria-expanded="false">
          <span>Who are the creators in this tier?</span>
          <span class="faq-icon text-[#D4F54F] font-mono">+</span>
        </button>
        <div class="faq-answer-inner px-5 pb-5 text-xs text-[#9AA391]">
          Respected technical founders, VC scouts, engineering directors, open-source contributors, and prominent tech analysts with verified high-income followers.
        </div>
      </div>
      <div class="faq-accordion-item glass">
        <button class="faq-trigger w-full p-5 text-left flex justify-between font-semibold text-sm sm:text-base text-[#F2F5EC]" aria-expanded="false">
          <span>How do you handle technical accuracy?</span>
          <span class="faq-icon text-[#D4F54F] font-mono">+</span>
        </button>
        <div class="faq-answer-inner px-5 pb-5 text-xs text-[#9AA391]">
          Our technical strategists interface directly with your team and review every angle to ensure zero inaccuracies or hand-waving.
        </div>
      </div>
    </div>

    <!-- 5. Bottom CTA -->
    <div class="glass glass--lime p-7 sm:p-14 rounded-3xl text-center">
      <h2 class="font-head text-3xl sm:text-5xl font-bold text-[#101210] mb-3">Reach tech decision-makers</h2>
      <p class="text-sm sm:text-base text-[#101210]/80 mb-6 max-w-lg mx-auto">Put your B2B product on the radar of engineering leaders and founders.</p>
      @if (\App\Support\PageAccess::visible('contact'))<a href="{{ route('contact', ['service' => $serviceSlug]) }}" class="btn-swap inline-flex px-8 py-3.5 bg-[#101210] text-[#F2F5EC] rounded-full text-xs font-mono font-bold uppercase tracking-wider">
        <span class="btn-text-wrap"><span class="btn-text-primary">Start a brief</span><span class="btn-text-clone">Start a brief</span></span>
      </a>@endif
    </div>
</div>
@endsection
