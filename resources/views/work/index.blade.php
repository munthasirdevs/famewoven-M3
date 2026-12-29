@extends('layouts.app')
@section('title', 'Creator campaigns and case studies | Famewoven')
@section('description', 'Explore seven AI and SaaS campaigns on X, from creator demos for HeyGen to tracked signups for Flot.ai.')

@section('content')
@php
  $studies = config('case_studies');
  $categories = ['heygen'=>'video', 'higgsfield'=>'video', 'omneky'=>'adtech', 'imagineart'=>'creative', 'flot-ai'=>'productivity', 'skywork'=>'productivity', 'sintra-ai'=>'adtech'];
  $features = [
    'imagineart'=>['2.4M','organic views','Creators took a design from prompt to finished image, showing how they used ImagineArt along the way.'],
    'heygen'=>['24','creators','AI educators showed how to translate a video while keeping the speaker’s voice.'],
    'flot-ai'=>['68k','desktop signups','Creators demonstrated how they use an AI assistant to write and edit inside everyday apps.'],
  ];
@endphp
<div class="fw-home fw-inside">
  <header class="fw-block work-cover" data-enter>
    <div class="work-caption">
      <div>
        <p class="fw-eyebrow">Our work / Selected campaigns</p>
        <h1>Campaign <em>results</em></h1>
      </div>
      <div class="work-controls" hidden>
        <button type="button" aria-label="Previous campaign" data-step="-1">←</button>
        <span data-position>01 / 03</span>
        <button type="button" aria-label="Next campaign" data-step="1">→</button>
      </div>
    </div>
    <div class="work-features" aria-live="polite">
      @foreach ($features as $slug=>[$metric,$label,$story])
        <article class="work-feature work-{{ $slug }}" @if (!$loop->first) hidden @endif>
          <div class="work-print" aria-hidden="true">
            <svg viewBox="0 0 620 430" preserveAspectRatio="xMidYMid slice">
              @for ($i=0; $i<49; $i++)
                @if ($slug === 'imagineart')
                  <path d="M-80 {{ 170 + 6*$i }} Q160 {{ -175 + 13*$i }} 305 {{ 188 + 4*$i }} T710 {{ 52 + 11*$i }}"/>
                @elseif ($slug === 'heygen')
                  <path d="M {{ $i*16-50 }} 480 L{{ $i*9+50 }} 232 L{{ $i*15+65 }} -30"/>
                @else
                  <circle cx="{{ 310 + 2*$i }}" cy="220" r="{{ 45+$i*6 }}"/>
                @endif
              @endfor
            </svg>
            <span>{{ $studies[$slug]['company'] }}</span>
          </div>
          <div class="work-summary">
            <h2>{{ $studies[$slug]['company'] }}</h2>
            <p><strong>{{ $metric }}</strong> {{ $label }}</p>
            <p>{{ $story }}</p>
            <a class="fw-link" href="{{ route('work.show', $slug) }}">Read the case study <span aria-hidden="true">↗</span></a>
          </div>
        </article>
      @endforeach
    </div>
  </header>
  <section class="fw-block studio-index" data-catalog>
    <h2>Explore the campaigns</h2>
    @include('components.catalog-filters', ['section'=>'work','filters'=>['all'=>'All work','video'=>'Video','adtech'=>'Ads & automation','creative'=>'Creative AI','productivity'=>'Productivity']])
    <div id="case-studies-grid" class="studio-list">
      @foreach ($studies as $slug=>$study)
        <a href="{{ route('work.show', $slug) }}" class="case-study-card studio-line" data-category="{{ $categories[$slug] }}">
          <small>{{ sprintf('%02d', $loop->iteration) }}</small><h3>{{ $study['company'] }}</h3>
          <p>{{ $study['headline'] }}</p><span aria-hidden="true">↗</span>
        </a>
      @endforeach
    </div>
  </section>
  @include('components.studio-contact')
</div>
@endsection
