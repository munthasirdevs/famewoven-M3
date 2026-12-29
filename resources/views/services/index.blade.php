@extends('layouts.app')
@section('title', 'Creator marketing services on X | Famewoven')
@section('description', 'Compare 14 campaign formats for AI and software launches, from a single product demo to ongoing creator partnerships on X.')

@section('content')
@php
  $services = [
    'launch-campaigns'=>['launch','Coordinate creator demos around your release date.'],
    'sponsored-x-posts'=>['content','Show one feature in a post written by a creator.'],
    'creator-seeding'=>['growth','Give selected creators early access to your product.'],
    'x-threads'=>['content','Walk readers through an entire workflow, one step at a time.'],
    'multi-creator-campaigns'=>['launch','Reach different audiences with one coordinated brief.'],
    'influencer-outreach'=>['growth','Find and contact creators whose readers match your customers.'],
    'product-promotion'=>['launch','Give buyers a specific reason to try your product.'],
    'founder-ceo-campaigns'=>['content','Tell your product story to other founders and operators.'],
    'organic-amplification'=>['growth','Extend the reach of a launch through relevant discussions.'],
    'performance-campaigns'=>['growth','Track which posts lead to signups or purchases.'],
    'quote-reposts'=>['content','Add a creator’s perspective to a post you’ve published.'],
    'trend-narrative-campaigns'=>['content','Connect a timely conversation to a useful product example.'],
    'long-term-creator-partnerships'=>['growth','Plan a recurring series with the same creators.'],
    'custom-x-campaigns'=>['launch','Combine formats around your release, budget and audience.'],
  ];
@endphp
<div class="fw-home fw-inside">
  <header class="fw-block studio-hero" data-enter>
    <div>
      <p class="fw-eyebrow">Services / Creator marketing on X</p>
      <h1>What are you <em>launching?</em></h1>
      <p>Choose from 14 ways to introduce your product. Start with one creator or coordinate a launch across several audiences.</p>
      @if (\App\Support\PageAccess::visible('home'))
        <a class="fw-btn fw-lime" href="{{ route('home') }}#pricing">Estimate your budget <span aria-hidden="true">↗</span></a>
      @endif
    </div>
    <div class="service-guide">
      <h2>Start with your goal</h2>
      @foreach (['launch-campaigns'=>'Launch a new product','x-threads'=>'Explain a complex feature','performance-campaigns'=>'Turn interest into signups'] as $slug => $goal)
        <a href="{{ route('services.show', $slug) }}"><span><strong>{{ $goal }}</strong>{{ config('service_catalog.'.$slug) }}</span><span aria-hidden="true">↗</span></a>
      @endforeach
    </div>
  </header>
  <section class="fw-block studio-index" data-catalog>
    <h2>All services</h2>
    @include('components.catalog-filters', ['section'=>'services', 'filters'=>['all'=>'All services','launch'=>'Launches','content'=>'Content','growth'=>'Growth']])
    <div id="services-grid" class="studio-list">
      @foreach ($services as $slug => [$type,$description])
        <a href="{{ route('services.show', $slug) }}" class="service-card studio-line" data-category="{{ $type }}">
          <small>{{ sprintf('%02d', $loop->iteration) }}</small>
          <h3>{{ config('service_catalog.'.$slug) }}</h3>
          <p>{{ $description }}</p><span aria-hidden="true">↗</span>
        </a>
      @endforeach
    </div>
  </section>
  @include('components.studio-contact')
</div>
@endsection
