@extends('layouts.app')
@section('title', 'Insights on creator marketing | Famewoven')
@section('description', 'Practical guides to evaluating creators, measuring results and planning paid campaigns for AI and software products.')

@section('content')
<div class="fw-home fw-inside">
  <div class="fw-block studio-index articles" data-catalog>
    <header data-enter>
      <p class="fw-eyebrow">Insights / Field Notes</p>
      <h1>Inside creator <em>marketing.</em></h1>
      <p>How to choose creators, plan a brief and find out which posts led to sales.</p>
    </header>
    @include('components.catalog-filters', ['section'=>'insights','filters'=>['all'=>'All insights','strategy'=>'Creator strategy','attribution'=>'Attribution','whitelisting'=>'Paid campaigns']])
    <div id="insights-grid">
      @foreach (config('insights') as $article)
        <a href="{{ route('insights.show', $article['slug']) }}" class="insight-card" data-category="{{ $article['filter'] }}">
          <span>{{ $article['category'] }} · {{ $article['read_time'] }}</span>
          <h2>{{ $article['title'] }}</h2>
          <p>{{ $article['summary'] }}</p>
          <div>{{ $article['published'] }} <span aria-hidden="true">↗</span></div>
        </a>
      @endforeach
    </div>
  </div>
  @include('components.studio-contact')
</div>
@endsection
