@extends('layouts.app')

@section('title', 'About Famewoven | Measurable Creator Marketing')
@section('description', 'Learn how Famewoven connects AI, SaaS, and technology brands with credible creators through a structured, measurable campaign process.')

@section('schema')
<script type="application/ld+json">
{
    "@@context": "https://schema.org",
    "@graph": [
      {
        "@type": "Organization",
        "@id": "https://famewoven.com/#organization",
        "name": "Famewoven",
        "url": "https://famewoven.com/",
        "logo": {
          "@type": "ImageObject",
          "@id": "https://famewoven.com/#logo",
          "url": "{{ asset('images/namelogo.png') }}",
          "contentUrl": "{{ asset('images/namelogo.png') }}",
          "caption": "Famewoven Logo"
        },
        "image": "{{ asset('images/namelogo.png') }}",
        "description": "Famewoven helps AI, SaaS, and technology brands build measurable creator marketing campaigns through strategy, creator selection, content, and performance reporting.",
        "founder": {
          "@id": "https://famewoven.com/#founder"
        },
        "address": {
          "@type": "PostalAddress",
          "addressLocality": "Dhaka",
          "addressCountry": "BD"
        },
        "sameAs": [
          "https://x.com/famewoven",
          "https://www.linkedin.com/company/famewoven"
        ]
      },
      {
        "@type": "Person",
        "@id": "https://famewoven.com/#founder",
        "name": "Zayven Knox",
        "jobTitle": "Founder",
        "worksFor": {
          "@id": "https://famewoven.com/#organization"
        },
        "url": "https://x.com/ZayvenKnox",
        "sameAs": [
          "https://x.com/ZayvenKnox"
        ]
      },
      {
        "@type": "Person",
        "@id": "https://famewoven.com/#person",
        "name": "Munthasir Rahman",
        "alternateName": [
          "Munthasir",
          "Muntasir",
          "Muntasir Rahman",
          "Md Munthasir",
          "Md Muntasir",
          "Montasir"
        ],
        "jobTitle": "CTO",
        "worksFor": {
          "@id": "https://famewoven.com/#organization"
        },
        "url": "{{ route('about') }}",
        "disambiguatingDescription": "Chief Technology Officer of Famewoven, leading creator distribution architecture, campaign systems, and attribution engineering.",
        "sameAs": [
          "{{ route('about') }}",
          "https://github.com/munthasirdevs"
        ]
      },
      {
        "@type": "WebSite",
        "@id": "https://famewoven.com/#website",
        "url": "https://famewoven.com/",
        "name": "Famewoven",
        "description": "Creator marketing for AI, SaaS, and technology brands",
        "publisher": {
          "@id": "https://famewoven.com/#organization"
        },
        "inLanguage": "en-US"
      },
      {
        "@type": "BreadcrumbList",
        "itemListElement": [
          {
            "@type": "ListItem",
            "position": 1,
            "name": "Home",
            "item": "https://famewoven.com/"
          },
          {
            "@type": "ListItem",
            "position": 2,
            "name": "About",
            "item": "{{ route('about') }}"
          }
        ]
      },
      {
        "@type": "AboutPage",
        "@id": "{{ route('about') }}#webpage",
        "url": "{{ route('about') }}",
        "name": "About Famewoven | Measurable Creator Marketing",
        "isPartOf": {
          "@id": "https://famewoven.com/#website"
        },
        "about": [
          {
            "@id": "https://famewoven.com/#organization"
          },
          {
            "@id": "https://famewoven.com/#person"
          }
        ],
        "description": "Learn about Famewoven's creator marketing approach, operating principles, and leadership team."
      }
    ]
  }
</script>
@endsection

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/about.css') }}">
@endpush

@section('content')
<div class="about-page">
  <section class="about-hero" aria-labelledby="about-title">
    <img class="about-hero__image" src="{{ asset('images/about-crowd.jpeg') }}" width="2594" height="1632" alt="" aria-hidden="true" fetchpriority="high">
    <div class="about-container about-hero__content">
      <p class="about-eyebrow">About Famewoven</p>
      <h1 id="about-title">Creator partnerships, built for measurable growth.</h1>
      <p class="about-hero__summary">We connect AI, SaaS, and technology brands with credible creators, then measure the business impact of every campaign.</p>
      <div class="about-actions">
        <a class="about-button about-button--lime" href="{{ route('contact') }}">Discuss your goals <span aria-hidden="true">↗</span></a>
        <a class="about-text-link" href="#about-story">Our story <span aria-hidden="true">→</span></a>
      </div>
    </div>
  </section>

  <section id="about-story" class="about-intro about-container" aria-labelledby="about-story-title">
    <div class="about-section-heading">
      <p class="about-eyebrow">Our story</p>
      <h2 id="about-story-title">A clearer way to grow through creators.</h2>
    </div>
    <div class="about-intro__grid">
      <article class="about-feature">
        <svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="24" cy="24" r="16"/><circle cx="24" cy="24" r="8"/><path d="M24 3v9M24 36v9M3 24h9M36 24h9"/></svg>
        <span class="about-feature__number">01 / TRUST</span>
        <h3>Why trust matters.</h3>
        <p>A creator can show a product in context and make its value clear to an audience that already trusts them. That influence is most useful when the partnership fits the brand, the audience, and a defined business objective.</p>
      </article>
      <article class="about-feature">
        <svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M7 36 24 7l17 29H7Z"/><path d="M16 36 24 22l8 14M8 43h32"/></svg>
        <span class="about-feature__number">02 / PRECISION</span>
        <h3>What we built.</h3>
        <p>Famewoven brings strategy, creator vetting, creative direction, paid usage rights, and measurement into one coordinated program. We assess audience quality, develop response-focused content, and use tracking links and promo codes to connect campaign activity with results.</p>
      </article>
      <article class="about-feature">
        <svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M6 39h36M10 32l10-10 8 6 11-16"/><circle cx="10" cy="32" r="2"/><circle cx="20" cy="22" r="2"/><circle cx="28" cy="28" r="2"/><circle cx="39" cy="12" r="2"/></svg>
        <span class="about-feature__number">03 / REACH</span>
        <h3>Where we operate.</h3>
        <p>Based in Dhaka and working to global operating standards, we help growth brands participate in relevant creator communities. Our reporting gives teams a clearer view of spend, engagement, conversion, and return.</p>
      </article>
    </div>
  </section>

  <section id="about-approach" class="about-approach" aria-labelledby="about-approach-title">
    <div class="about-container about-approach__layout">
      <div>
        <div class="about-section-heading">
          <p class="about-eyebrow">Operating Philosophy</p>
          <h2 id="about-approach-title">Built on clear standards.</h2>
        </div>
        <div class="about-principles">
          <article><span>01 / DISCIPLINE</span><h3>A repeatable process.</h3><p>Our four-step Weave System guides each campaign from planning and creator selection through production and measurement, with clear decisions at every stage.</p></article>
          <article><span>02 / PROOF</span><h3>Meaningful measurement.</h3><p>We evaluate performance against the metrics that matter to your business, including acquisition cost, checkout conversion, and verified return on ad spend.</p></article>
          <article><span>03 / FOCUS</span><h3>Considered partnerships.</h3><p>We limit the number of active clients we serve so each campaign receives focused strategy, careful execution, and rigorous creator selection.</p></article>
          <article><span>04 / CANDOR</span><h3>Direct communication.</h3><p>We report results clearly, explain trade-offs, and flag creators or campaign ideas that are unlikely to meet the brief.</p></article>
        </div>
      </div>
      <aside class="about-founder" aria-labelledby="about-contact-title">
        <div class="about-founder__mark" aria-hidden="true">FW<span>.</span></div>
        <p class="about-eyebrow">Work with us</p>
        <h3 id="about-contact-title">Build a stronger creator program.</h3>
        <p>Tell us about your growth goals. We will outline a creator strategy, activation plan, and measurement approach suited to your business.</p>
        <a class="about-button about-button--lime" href="{{ route('contact') }}">Discuss your goals <span aria-hidden="true">↗</span></a>
      </aside>
    </div>
  </section>

  <section class="about-team about-container" aria-labelledby="about-team-title">
    <div class="about-section-heading">
      <p class="about-eyebrow">Core Leadership</p>
      <h2 id="about-team-title">The people behind the work.</h2>
    </div>
    <div class="about-team__list">
      <article>
        <span class="about-team__initials" aria-hidden="true">ZK</span>
        <div>
          <h3>Zayven Knox</h3>
          <p>Founder</p>
          <a class="about-team__link" href="https://x.com/ZayvenKnox" target="_blank" rel="noopener noreferrer">X / @ZayvenKnox <span aria-hidden="true">↗</span></a>
        </div>
        <p>Founder of Famewoven, shaping the agency's creator growth thesis, partner relationships, and strategic direction across AI, SaaS, and technology brands.</p>
      </article>
      <article>
        <span class="about-team__initials" aria-hidden="true">CR</span>
        <div>
          <h3>Cyrus Rex</h3>
          <p>Creative Director</p>
          <a class="about-team__link" href="https://www.instagram.com/soulofcyrus/" target="_blank" rel="noopener noreferrer">Instagram / @soulofcyrus <span aria-hidden="true">↗</span></a>
        </div>
        <p>Creative Director leading campaign storytelling, visual craft, and creator-native creative direction so every brand narrative feels authentic to the feed.</p>
      </article>
      <article>
        <span class="about-team__initials" aria-hidden="true">MR</span>
        <div>
          <h3>Munthasir Rahman</h3>
          <p>CTO</p>
          <a class="about-team__link" href="https://github.com/munthasirdevs" target="_blank" rel="noopener noreferrer">GitHub / @munthasirdevs <span aria-hidden="true">↗</span></a>
        </div>
        <p>Chief Technology Officer architecting Famewoven's internal operations platform, creator intelligence tooling, and multi-touch campaign attribution systems.</p>
      </article>
      <article>
        <span class="about-team__initials" aria-hidden="true">IM</span>
        <div>
          <h3>Irfan S. Mahi</h3>
          <p>COO</p>
          <a class="about-team__link" href="https://www.facebook.com/irfansadiqmahi7" target="_blank" rel="noopener noreferrer">Facebook / @irfansadiqmahi7 <span aria-hidden="true">↗</span></a>
        </div>
        <p>Chief Operating Officer overseeing campaign delivery, creator coordination, quality assurance, and client execution from brief to final reporting.</p>
      </article>
    </div>
  </section>
</div>
@endsection
