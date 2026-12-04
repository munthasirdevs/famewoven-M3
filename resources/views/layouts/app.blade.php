<!DOCTYPE html>
<html lang="en" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>@yield('title', 'Famewoven — Where Influence Is Woven | Creator Marketing Agency')</title>
  <meta name="description" content="@yield('description', 'Famewoven weaves brands into creator culture, and tracks every dollar of it. Creator marketing, influencer campaigns, UGC production, and paid amplification for high-growth AI and tech companies.')">
  <link rel="canonical" href="@yield('canonical', url()->current())">
  <meta name="robots" content="@yield('robots', 'index, follow, max-snippet:-1, max-image-preview:large, max-video-preview:-1')">
  <link rel="icon" type="image/png" href="{{ asset('images/icon.png') }}">
  <link rel="shortcut icon" href="{{ asset('favicon.ico') }}">
  <link rel="apple-touch-icon" href="{{ asset('images/icon.png') }}">
  @if(config('services.google.site_verification'))
  <meta name="google-site-verification" content="{{ config('services.google.site_verification') }}">
  @endif

  <!-- Open Graph / Facebook -->
  <meta property="og:site_name" content="Famewoven">
  <meta property="og:locale" content="en_US">
  <meta property="og:type" content="@yield('og_type', 'website')">
  <meta property="og:title" content="{!! $__env->hasSection('og_title') ? $__env->yieldContent('og_title') : $__env->yieldContent('title', 'Famewoven — Where Influence Is Woven | Creator Marketing Agency') !!}">
  <meta property="og:description" content="{!! $__env->hasSection('og_description') ? $__env->yieldContent('og_description') : $__env->yieldContent('description', 'Famewoven weaves brands into creator culture, and tracks every dollar of it. Creator marketing, influencer campaigns, UGC production, and paid amplification for high-growth AI and tech companies.') !!}">
  <meta property="og:url" content="@yield('canonical', url()->current())">
  <meta property="og:image" content="@yield('og_image', asset('images/namelogo.png'))">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta property="og:image:alt" content="Famewoven — Where Influence Is Woven">

  <!-- Twitter Cards -->
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:site" content="@Famewoven">
  <meta name="twitter:creator" content="@Famewoven">
  <meta name="twitter:title" content="{!! $__env->hasSection('og_title') ? $__env->yieldContent('og_title') : $__env->yieldContent('title', 'Famewoven — Where Influence Is Woven | Creator Marketing Agency') !!}">
  <meta name="twitter:description" content="{!! $__env->hasSection('og_description') ? $__env->yieldContent('og_description') : $__env->yieldContent('description', 'Famewoven weaves brands into creator culture, and tracks every dollar of it.') !!}">
  <meta name="twitter:image" content="@yield('og_image', asset('images/namelogo.png'))">

  @yield('schema')

  <link rel="stylesheet" href="{{ asset('css/site.css') }}">
  <link rel="preload" href="{{ asset('fonts/space-grotesk-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="{{ asset('css/fonts.css') }}">

  @stack('styles')
</head>

<body class="bg-[#080A07] text-[#F2F5EC] relative overflow-x-hidden selection:bg-[#D4F54F] selection:text-[#101210]">

  <!-- Noise Grain Overlay -->
  <div class="grain-overlay"></div>

  <!-- Custom Cursor -->
  <div id="custom-cursor-dot" aria-hidden="true"></div>
  <div id="custom-cursor-ring" aria-hidden="true"></div>

  <!-- Header Navigation -->
  @include('components.header')

  <!-- Mobile Drawer -->
  @include('components.mobile-drawer')

  <!-- Main Content -->
  <main class="relative z-10">
    @yield('content')
  </main>

  <!-- Global Footer -->
  @include('components.footer')

  <!-- Cookie Consent & Privacy Transparency Modal -->
  @include('components.cookie-banner')

  <!-- Scripts -->
  <script defer src="{{ asset('js/header.js') }}"></script>
  @stack('page-scripts')
  <script defer src="{{ asset('js/scroll.js') }}"></script>
  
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

