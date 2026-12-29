@extends('layouts.app')

@section('title', $article['title'] . ' — Famewoven Insights')
@section('description', $article['summary'])

@section('content')
<div class="pt-36 pb-24 px-6 sm:px-10 lg:px-16 max-w-[920px] mx-auto">
  <div class="mb-6 font-mono text-xs text-[#9AA391] flex items-center gap-2">
    @if (\App\Support\PageAccess::visible('insights'))<a href="{{ route('insights') }}" class="inline-flex items-center min-h-[44px] py-1 hover:text-[#F2F5EC]">Insights</a>@endif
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

  <div class="story-body mb-16">
    @foreach ($article['sections'] as $section)
      <section class="glass p-7 sm:p-9 rounded-2xl border border-white/10">
        <h2 class="font-head text-xl sm:text-2xl font-bold text-[#F2F5EC] mb-3">{{ $section['heading'] }}</h2>
        <p class="text-sm sm:text-base text-[#9AA391] leading-relaxed">{{ $section['body'] }}</p>
      </section>
    @endforeach
  </div>

  @if (\App\Support\PageAccess::visible('insights'))<a class="fw-link" href="{{ route('insights') }}">Read more insights</a>@endif
</div>
<div class="fw-home">
  @include('components.studio-contact')
</div>
@endsection
