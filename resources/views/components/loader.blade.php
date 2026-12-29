<div id="site-loader" class="site-loader" role="status" aria-label="Loading Famewoven" hidden>
  <img src="{{ asset('images/namelogo.webp') }}" width="167" height="24" alt="Famewoven" class="site-loader__logo" fetchpriority="high">
  <span class="site-loader__percent" aria-hidden="true">0%</span>
  <button class="site-loader__skip" type="button" aria-label="Skip loading animation">
    <span class="site-loader__track" aria-hidden="true"><span class="site-loader__bar"></span></span>
    Skip intro
  </button>
</div>
<script>
  (() => {
    const loader = document.getElementById('site-loader');
    const root = document.documentElement;
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    if (reduced.matches) return;
    try {
      if (sessionStorage.getItem('fw:intro')) return;
    } catch { /* Storage is optional. */ }

    const bar = loader.querySelector('.site-loader__bar');
    const percent = loader.querySelector('.site-loader__percent');
    const skipButton = loader.querySelector('.site-loader__skip');
    const duration = 2000;
    const start = performance.now();
    root.classList.add('site-loading');
    loader.hidden = false;

    function finish(animate) {
      if (loader.hidden) return;
      loader.hidden = true;
      root.classList.remove('site-loading');
      document.dispatchEvent(new Event('famewoven:ready'));
      if (animate) {
        root.classList.add('site-enter');
        setTimeout(() => root.classList.remove('site-enter'), 1100);
      }
      try { sessionStorage.setItem('fw:intro', '1'); } catch {}
      window.removeEventListener('keydown', skip);
    }
    function skip() { finish(false); }
    function tick(now) {
      if (loader.hidden) return;
      if (reduced.matches) return skip();
      const t = Math.max(0, Math.min(1, (now - start) / duration));
      const progress = t * t * (3 - 2 * t);
      bar.style.width = progress * 100 + '%';
      percent.textContent = Math.round(progress * 100) + '%';
      if (t < 1) requestAnimationFrame(tick);
      else requestAnimationFrame(() => finish(true));
    }
    skipButton.addEventListener('click', skip, { once: true });
    window.addEventListener('keydown', skip);
    window.addEventListener('pagehide', skip, { once: true });
    requestAnimationFrame(tick);
  })();
</script>
