@unless (request()->routeIs('legal.cookies') || \App\Support\AnalyticsConsent::choice(request()) !== null || \App\Support\AnalyticsConsent::signalsBlock(request()))
  <a id="cookie-open-details" class="cookie-shortcut" href="{{ route('legal.cookies') }}"
     aria-label="Cookie preferences" title="Cookie preferences">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M21.6 12.2A9.6 9.6 0 1 1 11.8 2.4a4.7 4.7 0 0 0 5.1 5.1 4.6 4.6 0 0 0 4.7 4.7Z"/>
      <path d="M7.6 10.1h.1m4.6 2.3h.1m-3 4h.1m6.2.2h.1" stroke-width="2.7"/>
    </svg>
    <span>Cookie preferences</span>
  </a>
  <script>
    // Dock the same link beside the menu on narrow screens so it cannot cover page text.
    (() => {
      const shortcut = document.getElementById('cookie-open-details');
      const menu = document.getElementById('mobile-menu-toggle');
      const marker = document.currentScript;
      const narrow = matchMedia('(max-width: 1023px)');
      if (!menu) return;
      const dock = () => (narrow.matches ? menu : marker).before(shortcut);
      dock();
      narrow.addEventListener('change', dock);
    })();
    // A page restored from browser history can predate a saved preference.
    window.addEventListener('pageshow', async (event) => {
      if (!event.persisted) return;
      try {
        const response = await fetch(@js(request()->getBaseUrl().route('privacy.analytics-status', absolute: false)), {cache: 'no-store'});
        if (!response.ok) return;
        const { choice, blocked } = await response.json();
        document.getElementById('cookie-open-details').hidden = Boolean(choice || blocked);
      } catch { /* Keep the link available offline. */ }
    });
  </script>
@endunless
