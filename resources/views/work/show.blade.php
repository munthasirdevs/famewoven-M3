@extends('layouts.app')

@section('title', $study['company'] . ' Case Study — ' . $study['headline'] . ' | Famewoven')
@section('description', $study['subtitle'])

@section('content')
<div class="pt-36 pb-24 px-6 sm:px-10 lg:px-16 max-w-[1000px] mx-auto">
  <div class="mb-6 font-mono text-xs text-[#9AA391] flex items-center gap-2">
    @if (\App\Support\PageAccess::visible('work.index'))<a href="{{ route('work.index') }}" class="inline-flex items-center min-h-[44px] py-1 hover:text-[#F2F5EC]">Case Studies</a>@endif
    <span aria-hidden="true">/</span>
    <span class="text-[#D4F54F]">{{ $study['company'] }}</span>
  </div>

  <div class="mb-12">
    <div class="label-caps text-[#D4F54F] mb-3">Case Study &middot; {{ $study['sector'] }} &middot; {{ $study['timeframe'] }}</div>
    <h1 class="font-head text-4xl sm:text-6xl font-bold tracking-tight text-[#F2F5EC] mb-4">
      {{ $study['headline'] }}
    </h1>
    <p class="text-lg sm:text-xl text-[#9AA391] leading-relaxed">
      {{ $study['subtitle'] }}
    </p>
  </div>

  <div class="story-metrics grid grid-cols-2 sm:grid-cols-4 gap-4 mb-12">
    @foreach ($study['metrics'] as $metric)
      <div class="glass p-5 rounded-2xl border border-white/10">
        <div class="font-head text-2xl sm:text-3xl font-bold text-[#D4F54F]">{{ $metric['value'] }}</div>
        <div class="text-xs font-mono text-[#9AA391] mt-1">{{ $metric['label'] }}</div>
      </div>
    @endforeach
  </div>

  <div class="story-body mb-16">
    <section class="glass p-7 rounded-2xl border border-white/10">
      <h2 class="font-head text-xl font-bold text-[#F2F5EC] mb-2">The challenge</h2>
      <p class="text-sm sm:text-base text-[#9AA391] leading-relaxed">{{ $study['challenge'] }}</p>
    </section>
    <section class="glass p-7 rounded-2xl border border-white/10">
      <h2 class="font-head text-xl font-bold text-[#F2F5EC] mb-2">What we did</h2>
      <p class="text-sm sm:text-base text-[#9AA391] leading-relaxed">{{ $study['execution'] }}</p>
    </section>
    <section class="glass p-7 rounded-2xl border border-white/10">
      <h2 class="font-head text-xl font-bold text-[#F2F5EC] mb-2">Campaign outcome</h2>
      <p class="text-sm sm:text-base text-[#9AA391] leading-relaxed">{{ $study['outcome'] }}</p>
    </section>
  </div>

</div>
<div class="fw-home">
  @include('components.studio-contact')
</div>
@endsection
