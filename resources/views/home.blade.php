@extends('layouts.app')

@push('page-scripts')
  <script defer src="{{ asset('js/home-scroll.js') }}?v={{ filemtime(public_path('js/home-scroll.js')) }}"></script>
@endpush

@section('title', 'Famewoven — Where Influence Is Woven | Creator Marketing Agency')
@section('description', 'Plan an AI or SaaS launch with Famewoven. Explore creator campaigns on X, compare launch budgets and see how we match products with creators.')

@section('content')
@php
  $servicesVisible = \App\Support\PageAccess::visible('services.index');
  $contactVisible = \App\Support\PageAccess::visible('contact');
  $workVisible = \App\Support\PageAccess::visible('work.index');
  $creatorVisible = \App\Support\PageAccess::visible('creators');
  $founder = collect(config('site.leadership'))->firstWhere('role', 'Founder');
@endphp
<section id="hero" class="home-hero" aria-labelledby="hero-heading" data-enter>
  <picture class="home-hero__art" aria-hidden="true">
    <source srcset="{{ asset('images/Neon_Lime_Planetary_Horizon-768.webp') }} 768w, {{ asset('images/Neon_Lime_Planetary_Horizon.webp') }} 1672w" sizes="(max-width: 640px) 155vw, 100vw" type="image/webp">
    <img id="hero-bg-img" src="{{ asset('images/Neon_Lime_Planetary_Horizon.png') }}" width="1672" height="941" alt="A lime-green glow over a dark planetary horizon" fetchpriority="high">
  </picture>
  <div class="home-hero__copy wrap">
    <h1 id="hero-heading">Where influence <em>is woven.</em></h1>
    <p id="hero-sub">We help AI and SaaS teams launch on X with creators who show buyers how the product works.</p>
    <div id="hero-ctas">
      @if ($servicesVisible || $contactVisible)
        <a href="{{ $servicesVisible ? '#pricing' : route('contact') }}" class="hero-action hero-action--primary">
          Plan your AI launch <span aria-hidden="true">↓</span>
        </a>
      @endif
      @if ($workVisible)
        <a href="{{ route('work.index') }}" class="hero-action">See our work <span aria-hidden="true">↗</span></a>
      @endif
    </div>
  </div>
</section>

<div class="fw-home">
  <section class="fw-results fw-block" aria-labelledby="fw-brand-heading">
    <h2 class="fw-eyebrow" id="fw-brand-heading">Brands we’ve worked with</h2>
    <div class="marquee-mask">
      <div id="trust-marquee-track">
        @foreach ([false, true] as $repeat)
          <div @if ($repeat) aria-hidden="true" @endif>
            @foreach (['HeyGen', 'Higgsfield', 'Omneky', 'ImagineArt', 'Flot.ai', 'Skywork', 'Sintra.ai'] as $brand)
              <span>{{ $brand }}</span>
            @endforeach
          </div>
        @endforeach
      </div>
    </div>
    <dl class="fw-counts">
      @foreach ([['18.4', 'M+', 'Organic impressions'], ['30', '+', 'Campaigns executed'], ['500', '+', 'Vetted creators']] as [$value, $unit, $label])
        <div>
          <dt>{{ $label }}</dt>
          <dd><span aria-hidden="true" data-count="{{ $value }}">{{ $value }}</span><span aria-hidden="true">{{ $unit }}</span><span class="sr-only">{{ $value }}{{ $unit }}</span></dd>
        </div>
      @endforeach
    </dl>
  </section>

  @if ($workVisible)
    <section id="featured-work" class="fw-block" aria-labelledby="launch-stories">
      <div class="fw-row" data-reveal>
        <div>
          <p class="fw-eyebrow">Case studies</p>
          <h2 id="launch-stories">Inside the launches</h2>
        </div>
        <a class="fw-link" href="{{ route('work.index') }}">All case studies <span aria-hidden="true">↗</span></a>
      </div>
      <div class="fw-studies">
        @foreach ([
          ['heygen', 'HeyGen', '24 creators showed how to translate a video while keeping the speaker’s voice.'],
          ['imagineart', 'ImagineArt', 'A feature rollout reached 2.4 million organic views through creator demos.'],
          ['flot-ai', 'Flot.ai', 'Creators put an AI writing assistant to work in everyday desktop apps.'],
        ] as [$slug, $company, $detail])
          <a class="fw-study case-study-card" href="{{ route('work.show', $slug) }}" data-reveal>
            <div class="fw-art fw-art-{{ $slug }}">
              <svg viewBox="0 0 360 212" aria-hidden="true" preserveAspectRatio="xMidYMid slice">
                @for ($n = 0; $n < 28; $n++)
                  <ellipse cx="180" cy="106" rx="{{ 65 + $n * 3.5 }}" ry="{{ 12 + $n }}" transform="rotate({{ $loop->iteration * 32 + $n * ($loop->iteration + 1.5) }} 180 106)"/>
                @endfor
              </svg>
              <h3>{{ $company }}</h3>
            </div>
            <p>{{ $detail }}</p>
            <span class="fw-link">Read the case study <span aria-hidden="true">↗</span></span>
          </a>
        @endforeach
      </div>
    </section>
  @endif

  @if ($servicesVisible)
    @include('components.launch-planner')
  @endif

  <section class="fw-block fw-weave" id="weave-system-section" aria-labelledby="fw-system">
    <div data-reveal>
      <p class="fw-eyebrow">How we work</p>
      <h2 id="fw-system">The Weave System</h2>
    </div>
    <ol>
      @foreach ([
        'Map' => 'We start with your buyer. Where do they look for advice, and which product feature would give them a reason to try it?',
        'Match' => 'We shortlist creators whose audiences fit that brief. You review their previous work and the conversations it started.',
        'Make' => 'Each creator tries your product and builds a post around a real task. You review the draft before it goes live.',
        'Measure' => 'We compare clicks, signups and sales from each post. You see which demonstrations brought buyers to the product.',
      ] as $step => $description)
        <li class="weave-step-card" data-reveal>
          <span aria-hidden="true">0{{ $loop->iteration }}</span>
          <h3>{{ $step }}</h3>
          <p>{{ $description }}</p>
        </li>
      @endforeach
    </ol>
  </section>

  <section id="stage" class="fw-block fw-stage" aria-labelledby="stage-heading">
    <h2 id="stage-heading" data-reveal>What’s your stage?</h2>
    <div>
      @foreach ([
        ['contact', 'I’m just getting started', 'Talk through your audience and first launch.'],
        ['services.show', 'I’ve just launched', 'Find creators to introduce your product.', 'launch-campaigns'],
        ['work.index', 'I’m growing an existing product', 'Compare campaigns for products like yours.'],
        ['services.index', 'I know what I need', 'Choose a format and estimate your budget.'],
      ] as $item)
        @if (\App\Support\PageAccess::visible($item[0]))
          <a href="{{ $item[0] === 'services.index' ? '#pricing' : route($item[0], $item[3] ?? []) }}" data-reveal>
            <h3>{{ $item[1] }}</h3>
            <p>{{ $item[2] }}</p>
            <span aria-hidden="true">↗</span>
          </a>
        @endif
      @endforeach
    </div>
    @if (\App\Support\PageAccess::visible('portal.influencer.signup'))
      <a href="{{ route('portal.influencer.login') }}" class="fw-btn">Are you an influencer? <span aria-hidden="true">↗</span></a>
    @endif
  </section>

  <section id="testimonials" class="fw-block" aria-labelledby="fw-testimonials">
    <h2 id="fw-testimonials" data-reveal>From our clients</h2>
    <div class="fw-quotes">
      @foreach ([
        ['Tanvir Rahman', 'Head of Growth', 'HeyGen', "Famewoven is the first agency that didn't hand us screenshot PDFs. They gave us an attribution link that tied every sale directly to creator posts."],
        ['Samira Ahmed', 'Growth Lead', 'Sintra.ai', 'Their creator vetting process filtered out 80% of accounts we thought were good. The remaining 20% drove 4x the orders of our previous campaigns.'],
      ] as [$name, $role, $company, $quote])
        <figure data-reveal>
          <blockquote>“{{ $quote }}”</blockquote>
          <figcaption><strong>{{ $name }}</strong>{{ $role }} at {{ $company }}</figcaption>
        </figure>
      @endforeach
    </div>
  </section>

  @if ($founder)
    <section id="founder-section" class="fw-block fw-founder" aria-labelledby="founder-name">
      <div data-reveal>
        <div class="fw-monogram" aria-hidden="true">{{ $founder['initials'] }}</div>
        <div>
          <p class="fw-eyebrow">Founder of Famewoven</p>
          <h2 id="founder-name">{{ $founder['name'] }}</h2>
          <p>{{ $founder['name'] }} leads campaign strategy and creator partnerships at Famewoven. He works with AI and SaaS teams to decide who should introduce a product and what buyers need to see in a demo.</p>
          <a class="fw-link" href="{{ $founder['url'] }}">{{ $founder['link_label'] }} <span aria-hidden="true">↗</span></a>
        </div>
      </div>
    </section>
  @endif

  <section class="fw-block fw-questions" id="faq-section" aria-labelledby="faq-heading">
    <h2 data-reveal id="faq-heading">Launch questions</h2>
    <div>
      @foreach ([
        'Can we use our own demo?' => 'Yes. Choose the ready-to-share option if you already have a video or a post. We can also brief creators to demonstrate the product themselves.',
        'How do we choose creators?' => 'Tell us who buys your product. We look at each creator’s audience, recent work and replies, then send a shortlist for your review.',
        'Will we see the posts before launch?' => 'Yes. You can review the draft, product claims and publishing date with each creator.',
        'How do you measure results?' => 'We agree on a goal before launch, then use campaign links or promo codes to connect creator posts to visits, signups or purchases.',
        'Does requesting a quote start a subscription?' => 'No. The monthly plan shows a recurring budget estimate. You review the scope and final price before committing.',
      ] as $question => $answer)
        <details name="launch-questions"><summary>{{ $question }}</summary><p>{{ $answer }}</p></details>
      @endforeach
    </div>
  </section>

  <section class="fw-block fw-world" aria-labelledby="world-title">
    <div data-reveal>
      <p class="fw-eyebrow">Dhaka, Bangladesh</p>
      <h2 id="world-title">From Dhaka<br>to the world.</h2>
      <p>Our team works from Dhaka with brands and creators across North America, Europe, Asia and beyond.</p>
    </div>
    <svg viewBox="0 0 500 320" aria-hidden="true">
      <defs>
        <clipPath id="globe-clip"><circle cx="250" cy="218" r="188"/></clipPath>
        <radialGradient id="globe-light" cx=".68" cy=".27" r=".7"><stop stop-color="#d4f54f" stop-opacity=".28"/><stop offset="1" stop-color="#080a07" stop-opacity=".1"/></radialGradient>
      </defs>
      <g clip-path="url(#globe-clip)" stroke="#d4f54f" stroke-opacity=".36" stroke-width=".75" fill="none" transform="rotate(-21 250 218)">
        <circle cx="250" cy="218" r="188" fill="url(#globe-light)"/>
        @for ($i = 1; $i < 14; $i++)
          <ellipse cx="250" cy="218" rx="{{ 188*sin($i*M_PI/28) }}" ry="188"/>
          <ellipse cx="250" cy="{{ 218+187*cos($i*M_PI/14) }}" rx="{{ 188*sin($i*M_PI/14) }}" ry="{{ 14*sin($i*M_PI/14) }}"/>
        @endfor
      </g>
      <g fill="none" stroke="currentColor">
        <path d="M340 164Q225 -50 105 137M340 164Q348 22 235 74M340 164Q402 101 422 203"/>
        <circle cx="340" cy="164" r="12"/>
      </g>
      <g fill="currentColor">
        <circle cx="340" cy="164" r="5"/><circle cx="105" cy="137" r="3"/><circle cx="235" cy="74" r="3"/><circle cx="422" cy="203" r="3"/>
      </g>
    </svg>
  </section>

  @if ($contactVisible || $creatorVisible)
    <section id="final-cta" class="fw-block fw-audience" aria-label="Work with Famewoven">
      @if ($creatorVisible || $contactVisible)
        <article data-reveal>
          <span>Product teams</span>
          <h2>For brands</h2>
          <p>Show us what you’re building. We’ll find creators who can put it to work in front of your buyers.</p>
          <a class="fw-btn fw-lime" href="{{ $creatorVisible ? route('creators', ['for' => 'brands']) : route('contact') }}">Start a campaign <span aria-hidden="true">↗</span></a>
        </article>
      @endif
      @if ($creatorVisible)
        <article data-reveal>
          <span>Creator network</span>
          <h2>For creators</h2>
          <p>Share your work and the topics your audience cares about. Apply for campaigns that fit your voice.</p>
          <a class="fw-btn" href="{{ route('creators') }}">Apply to join <span aria-hidden="true">↗</span></a>
        </article>
      @endif
    </section>
  @endif
  @if (\App\Support\PageAccess::state('contact.store') === 'live')
    @include('components.launch-inquiry')
  @endif
</div>
@endsection
