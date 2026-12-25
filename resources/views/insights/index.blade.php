@extends('layouts.app')

@section('title', 'Insights & Playbooks — Famewoven | Creator Marketing')
@section('description', 'Data-driven guides, campaign blueprints, and creator economy teardowns for AI and tech brands.')

@section('content')
<div class="pt-28 sm:pt-36 pb-24 px-5 sm:px-10 lg:px-16 max-w-[1280px] mx-auto">
<!-- Title -->
    <div class="max-w-3xl mb-12">
      <div class="label-caps text-[#D4F54F] mb-3">Field Notes & Methodologies</div>
      <h1 class="font-head text-4xl sm:text-6xl lg:text-7xl font-bold tracking-tight text-[#F2F5EC] mb-4">Insights</h1>
      <p class="text-lg sm:text-xl text-[#9AA391]">Tactical breakdowns of creator marketing economics, fraud detection, and customer acquisition.</p>
    </div>

    <!-- Category Chips (Section 11.6) -->
    <div class="flex flex-wrap items-center gap-2 mb-16" id="insights-filters">
      <button type="button" aria-pressed="true" data-filter="all" class="insight-filter-btn min-h-[40px] px-5 py-2 rounded-full text-xs font-mono font-semibold bg-[#D4F54F] text-[#101210] transition-colors">All Insights</button>
      <button type="button" aria-pressed="false" data-filter="strategy" class="insight-filter-btn min-h-[40px] px-5 py-2 rounded-full text-xs font-mono font-semibold glass text-[#9AA391] hover:text-[#F2F5EC] border border-white/10 transition-colors">Creator Strategy</button>
      <button type="button" aria-pressed="false" data-filter="attribution" class="insight-filter-btn min-h-[40px] px-5 py-2 rounded-full text-xs font-mono font-semibold glass text-[#9AA391] hover:text-[#F2F5EC] border border-white/10 transition-colors">Attribution & Data</button>
      <button type="button" aria-pressed="false" data-filter="whitelisting" class="insight-filter-btn min-h-[40px] px-5 py-2 rounded-full text-xs font-mono font-semibold glass text-[#9AA391] hover:text-[#F2F5EC] border border-white/10 transition-colors">Paid Whitelisting</button>
    </div>

    <!-- Typographic Articles Grid (No stock photo placeholders per Section 11.6) -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-24 items-stretch" id="insights-grid">
      @foreach (config('insights', []) as $article)
        <a href="{{ route('insights.show', $article['slug']) }}" data-category="{{ $article['filter'] }}" class="insight-card glass glass--lift p-6 sm:p-7 min-w-0 h-full flex flex-col justify-between group">
          <div>
            <div class="flex flex-wrap items-center justify-between gap-2 text-xs font-mono text-[#9AA391] mb-5">
              <span class="text-[#D4F54F]">{{ $article['category'] }}</span>
              <span>{{ $article['read_time'] }}</span>
            </div>
            <h2 class="font-head text-2xl font-bold text-[#F2F5EC] group-hover:text-[#D4F54F] transition-colors mb-3 leading-snug">
              {{ $article['title'] }}
            </h2>
            <p class="text-xs text-[#9AA391] leading-relaxed">
              {{ $article['summary'] }}
            </p>
          </div>
          <div class="mt-8 pt-4 border-t border-white/10 flex items-center justify-between text-xs font-mono text-[#9AA391]">
            <span>{{ $article['published'] }}</span>
            <span class="text-[#D4F54F] group-hover:translate-x-1 transition-transform">Read article &rarr;</span>
          </div>
        </a>
      @endforeach

      <!-- Article 6: Newsletter Callout -->
      <form action="{{ route('newsletter.store') }}" method="POST" class="glass glass--sub p-6 sm:p-7 min-w-0 h-full flex flex-col justify-between border-dashed border-[#D4F54F]/30 bg-[#D4F54F]/[0.02] newsletter-form">
        @csrf
        <div>
          <div class="label-caps text-[#D4F54F] mb-3">Bi-Weekly Briefing</div>
          <h3 class="font-head text-2xl font-bold text-[#F2F5EC] mb-2">Subscribe to Field Notes</h3>
          <p class="text-xs text-[#9AA391] leading-relaxed mb-6">
            Raw teardowns of creator marketing campaigns, CPM changes, and algorithmic ad strategies delivered every other Tuesday.
          </p>
          <input type="email" name="email" required placeholder="work@brand.com" class="w-full px-4 py-2.5 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-xs text-[#F2F5EC] focus:border-[#D4F54F] outline-none mb-3">
          <div class="newsletter-status text-xs font-mono hidden pb-3"></div>
        </div>
        <button type="submit" class="btn-swap glass glass--lime w-full py-3 rounded-full text-center text-xs font-mono font-bold uppercase tracking-wider text-[#101210]">
          Join 1,200+ Growth Leads
        </button>
      </form>

    </div>

    <script>
      document.addEventListener('DOMContentLoaded', function () {
        const btns = document.querySelectorAll('#insights-filters .insight-filter-btn');
        const cards = document.querySelectorAll('#insights-grid .insight-card');
        function showCategory() {
          const requested = new URL(location.href).searchParams.get('category');
          const active = [...btns].find(btn => btn.dataset.filter === requested) || btns[0];
          btns.forEach(btn => {
            btn.setAttribute('aria-pressed', String(btn === active));
            btn.className = 'insight-filter-btn min-h-[40px] px-5 py-2 rounded-full text-xs font-mono font-semibold transition-colors ' +
              (btn === active ? 'bg-[#D4F54F] text-[#101210]' : 'glass text-[#9AA391] hover:text-[#F2F5EC] border border-white/10');
          });
          cards.forEach(card => {
            card.hidden = active.dataset.filter !== 'all' && card.dataset.category !== active.dataset.filter;
          });
        }
        btns.forEach(btn => btn.addEventListener('click', () => {
          const url = new URL(location.href);
          if (btn.dataset.filter === 'all') url.searchParams.delete('category');
          else url.searchParams.set('category', btn.dataset.filter);
          if (url.href !== location.href) history.pushState(null, '', url);
          showCategory();
        }));
        window.addEventListener('popstate', showCategory);
        showCategory();
      });
    </script>

    <!-- Final CTA -->
    <div class="glass glass--lime p-7 sm:p-14 rounded-3xl text-center">
      <h2 class="font-head text-3xl sm:text-5xl font-bold text-[#101210] mb-3">Turn insights into execution.</h2>
      <p class="text-xs sm:text-sm text-[#101210]/80 mb-6 max-w-lg mx-auto">Let's build a measured creator acquisition campaign for your brand.</p>
      <a href="{{ route('contact') }}" class="btn-swap inline-flex px-8 py-3.5 bg-[#101210] text-[#F2F5EC] rounded-full text-xs font-mono font-bold uppercase tracking-wider">
        <span class="btn-text-wrap"><span class="btn-text-primary">Book a strategy call</span><span class="btn-text-clone">Book a strategy call</span></span>
      </a>
    </div>
</div>
@endsection
