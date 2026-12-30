<!DOCTYPE html>
<html lang="en" class="scroll-smooth" @if(request()->routeIs('home')) data-type="service" @endif>

<head>
  <meta charset="UTF-8">
  @if(request()->routeIs('home'))
  <meta name="page-type" content="service">
  <meta name="site-kind" content="other">
  @endif
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  @php
    $pageTitle = html_entity_decode($__env->yieldContent('title', 'Famewoven'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $description = html_entity_decode($__env->yieldContent('description'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $canonical = \App\Support\PublicSeo::canonical(request());
  @endphp
  <title>{{ $pageTitle }}</title>
  <meta name="description" content="{{ $description }}">
  <meta name="robots" content="@yield('robots', 'index, follow, max-snippet:-1, max-image-preview:large, max-video-preview:-1')">
  <link rel="icon" type="image/png" href="{{ asset('images/icon.png') }}">
  <link rel="apple-touch-icon" href="{{ asset('images/icon.png') }}">
  @if(config('services.google.site_verification'))
  <meta name="google-site-verification" content="{{ config('services.google.site_verification') }}">
  @endif

  @if ($canonical)
  <link rel="canonical" href="{{ $canonical }}">
  <meta property="og:site_name" content="Famewoven">
  <meta property="og:locale" content="en_US">
  <meta property="og:type" content="{{ request()->routeIs('work.show', 'work.case-study', 'insights.show') ? 'article' : 'website' }}">
  <meta property="og:title" content="{{ $pageTitle }}">
  <meta property="og:description" content="{{ $description }}">
  <meta property="og:url" content="{{ $canonical }}">
  <meta property="og:image" content="{{ \App\Support\PublicSeo::IMAGE }}">
  <meta property="og:image:type" content="image/png">
  <meta property="og:image:width" content="3000">
  <meta property="og:image:height" content="431">
  <meta property="og:image:alt" content="Famewoven wordmark">

  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:site" content="@Famewoven">
  <meta name="twitter:creator" content="@Famewoven">
  <meta name="twitter:title" content="{{ $pageTitle }}">
  <meta name="twitter:description" content="{{ $description }}">
  <meta name="twitter:image" content="{{ \App\Support\PublicSeo::IMAGE }}">
  <meta name="twitter:image:alt" content="Famewoven wordmark">

  @include('components.organization-schema', [
      'pageNodes' => \App\Support\PublicSeo::pageNodes(request(), $canonical, $pageTitle, $description),
  ])
  @endif

  <link rel="stylesheet" href="{{ asset('css/site.css') }}?v={{ filemtime(public_path('css/site.css')) }}">
  <link rel="preload" href="{{ asset('fonts/space-grotesk-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="{{ asset('css/fonts.css') }}">

  @if (request()->routeIs('home', 'about', 'contact'))
    <script defer src="{{ asset('js/woven-ribbon.js') }}?v={{ filemtime(public_path('js/woven-ribbon.js')) }}"></script>
  @endif
  @stack('styles')
  <link rel="stylesheet" href="{{ asset('css/transitions.css') }}?v={{ filemtime(public_path('css/transitions.css')) }}">
  <script src="{{ asset('js/page-transitions.js') }}?v={{ filemtime(public_path('js/page-transitions.js')) }}" defer></script>
</head>

<body class="bg-[#080A07] text-[#F2F5EC] relative overflow-x-hidden selection:bg-[#D4F54F] selection:text-[#101210]">

  <!-- Branded Loading Screen -->
  @if (request()->routeIs('home', 'contact'))
    @include('components.loader')
  @endif

  <!-- Noise Grain Overlay -->
  <div class="grain-overlay"></div>

  <!-- Custom Cursor -->
  <div id="custom-cursor-dot" aria-hidden="true"></div>
  <div id="custom-cursor-ring" aria-hidden="true"></div>

  <a class="site-skip" href="#main-content">Skip to content</a>
  <!-- Header Navigation -->
  @include('components.header')

  <!-- Mobile Drawer -->
  @include('components.mobile-drawer')

  <!-- Main Content -->
  <main id="main-content" tabindex="-1" @class(['relative z-10','fw-detail' => request()->routeIs('services.show', 'insights.show', 'work.show', 'work.case-study')])>
    @yield('content')
  </main>

  <!-- Global Footer -->
  @include('components.footer')

  <!-- First-visit link to cookie preferences -->
  @include('components.cookie-banner')

  <!-- Scripts -->
  <script defer src="{{ asset('js/header.js') }}?v={{ filemtime(public_path('js/header.js')) }}"></script>
  @stack('page-scripts')
  <script defer src="{{ asset('js/scroll.js') }}?v={{ filemtime(public_path('js/scroll.js')) }}"></script>
  
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      document.querySelectorAll('.newsletter-form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
          e.preventDefault();
          const emailInput = form.querySelector('input[type="email"]');
          const submitBtn = form.querySelector('button[type="submit"]');
          const statusDiv = form.querySelector('.newsletter-status');
          const email = emailInput ? emailInput.value.trim() : '';

          if (!email) return;

          if (submitBtn) submitBtn.disabled = true;
          if (statusDiv) {
            statusDiv.className = 'newsletter-status text-xs font-mono text-[#D4F54F] pt-1 block';
            statusDiv.textContent = 'Subscribing...';
          }

          fetch(form.action, {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'Accept': 'application/json',
              'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').content : (form.querySelector('input[name="_token"]') ? form.querySelector('input[name="_token"]').value : '')
            },
            body: JSON.stringify({ email: email })
          })
          .then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
              return { ok: res.ok, status: res.status, data: data };
            });
          })
          .then(function (result) {
            if (!result.ok) {
              const firstError = result.data && result.data.errors
                ? Object.values(result.data.errors).flat()[0]
                : null;
              if (statusDiv) {
                statusDiv.textContent = result.status === 429
                  ? 'Too many attempts. Please wait a minute and try again.'
                  : (firstError || result.data.message || 'Please enter a valid email address.');
                statusDiv.className = 'newsletter-status text-xs font-mono text-red-400 pt-1 block';
              }
              return;
            }
            if (statusDiv) {
              statusDiv.textContent = result.data.message || 'Subscribed to Famewoven Insights.';
              statusDiv.className = 'newsletter-status text-xs font-mono text-[#D4F54F] pt-1 block';
            }
            if (emailInput) emailInput.value = '';
          })
          .catch(function () {
            if (statusDiv) {
              statusDiv.textContent = 'Unable to subscribe right now. Please try again.';
              statusDiv.className = 'newsletter-status text-xs font-mono text-red-400 pt-1 block';
            }
          })
          .finally(function () {
            if (submitBtn) submitBtn.disabled = false;
          });
        });
      });
    });
  </script>
  @stack('scripts')
  @php
    $vitalsPage = \App\Support\PublicTrafficEvents::forRequest(request())['path'] ?? null;
    $vitalsSampleRate = config('performance.rum_sample_rate');
  @endphp
  @if($vitalsPage && $vitalsSampleRate > 0 && !\App\Support\AnalyticsConsent::signalsBlock(request()) && \App\Support\AnalyticsConsent::choice(request()) === \App\Support\AnalyticsConsent::ANALYTICS)
    <script>
      if (Math.random() < @js($vitalsSampleRate)) {
        window.addEventListener('load', () => {
          import(@js(\Illuminate\Support\Facades\Vite::asset('resources/js/public-vitals.js')))
            .then(({ collectVitals }) => collectVitals({
              endpoint: @js(request()->getBaseUrl().route('telemetry.web-vitals', absolute: false)),
              page: @js($vitalsPage),
              token: @js(csrf_token()),
            }))
            .catch(() => {});
        }, { once: true });
      }
    </script>
  @endif
</body>

</html>

