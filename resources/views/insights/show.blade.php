@extends('layouts.app')

@section('title', $article['title'] . ' — Famewoven Insights')
@section('description', $article['summary'])

@section('content')
<div class="pt-36 pb-24 px-6 sm:px-10 lg:px-16 max-w-[920px] mx-auto">
  <div class="mb-6 font-mono text-xs text-[#9AA391] flex items-center gap-2">
    <a href="{{ route('insights') }}" class="inline-flex items-center min-h-[44px] py-1 hover:text-[#F2F5EC]">Insights</a>
    <span aria-hidden="true">/</span>
    <span class="text-[#D4F54F]">{{ $article['category'] }}</span>
  </div>

  <header class="mb-12">
    <div class="flex flex-wrap items-center gap-4 text-xs font-mono text-[#9AA391] mb-4">
      <span class="text-[#D4F54F] uppercase tracking-wider">{{ $article['category'] }}</span>
      <span>&middot;</span>
      <span>{{ $article['read_time'] }}</span>
      <span>&middot;</span>
      <span>{{ $article['published'] }}</span>
    </div>
    <h1 class="font-head text-3xl sm:text-5xl font-bold tracking-tight text-[#F2F5EC] mb-4 leading-tight">
      {{ $article['title'] }}
    </h1>
    <p class="text-lg text-[#9AA391] leading-relaxed">
      {{ $article['summary'] }}
    </p>
  </header>

  <div class="space-y-8 mb-16">
    @foreach ($article['sections'] as $section)
      <section class="glass p-7 sm:p-9 rounded-2xl border border-white/10">
        <h2 class="font-head text-xl sm:text-2xl font-bold text-[#F2F5EC] mb-3">{{ $section['heading'] }}</h2>
        <p class="text-sm sm:text-base text-[#9AA391] leading-relaxed">{{ $section['body'] }}</p>
      </section>
    @endforeach
  </div>

  <div class="glass glass--lime p-7 sm:p-12 rounded-3xl text-center">
    <h2 class="font-head text-2xl sm:text-4xl font-bold text-[#101210] mb-3">Turn insights into execution.</h2>
    <p class="text-xs sm:text-sm text-[#101210]/80 mb-6 max-w-lg mx-auto">Let's build a measured creator acquisition campaign for your brand.</p>
    <div class="flex flex-wrap items-center justify-center gap-3">
      <a href="{{ route('contact') }}" class="btn-swap inline-flex px-8 py-3.5 bg-[#101210] text-[#F2F5EC] rounded-full text-xs font-mono font-bold uppercase tracking-wider">
        <span class="btn-text-wrap"><span class="btn-text-primary">Book a strategy call</span><span class="btn-text-clone">Book a strategy call</span></span>
      </a>
      <a href="{{ route('insights') }}" class="inline-flex px-6 py-3.5 rounded-full border border-[#101210]/30 text-[#101210] text-xs font-mono font-bold uppercase tracking-wider hover:bg-[#101210]/10">
        All Insights
      </a>
    </div>
  </div>
</div>
@endsection
