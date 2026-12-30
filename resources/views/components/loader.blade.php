<div id="site-loader" class="site-loader" hidden>
  <svg data-woven-ribbon="intro" fill="none" aria-hidden="true" focusable="false"></svg>
  <div class="site-loader__mark">
    <img src="{{ asset('images/namelogo.webp') }}" width="167" height="24" alt="FameWoven" class="site-loader__logo" fetchpriority="high">
  </div>
  <span class="site-loader__percent" role="progressbar" aria-label="Loading page" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">0%</span>
</div>
<script>
  (() => {
    const loader = document.getElementById('site-loader');
    const root = document.documentElement;
    const percent = loader.querySelector('.site-loader__percent');
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const start = performance.now();
    const duration = 2000;
    let ready = document.readyState === 'complete';
    let finishAt = start + duration;
    let last = 0;
    let from = 0;
    let finalStart = start;
    let frame;
    let exiting = false;
    const intro = @js(request()->routeIs('home'));
    root.classList.add('site-loading');
    loader.hidden = false;

    function release(animate) {
      if (loader.hidden) return;
      cancelAnimationFrame(frame);
      loader.hidden = true;
      root.classList.remove('site-loading');
      document.dispatchEvent(new Event('famewoven:ready'));
      if (animate && intro && !reduced.matches) {
        root.classList.add('site-enter');
        setTimeout(() => root.classList.remove('site-enter'), 1100);
      }
    }
    function tick(now) {
      if (exiting || loader.hidden) return;
      const elapsed = Math.max(0, now - start);
      let value;
      if (!ready) {
        // Approach 95% while waiting for the browser's load event.
        const t = Math.min(1, elapsed / duration);
        value = 88 * (t * t * (3 - 2 * t)) + 7 * (1 - Math.exp(-Math.max(0, elapsed - duration) / 3000));
      } else {
        const t = Math.max(0, Math.min(1, (now - finalStart) / (finishAt - finalStart)));
        value = from + (100 - from) * (t * t * (3 - 2 * t));
      }
      last = Math.max(last, value);
      const complete = ready && now >= finishAt;
      const number = complete ? 100 : Math.min(99, Math.floor(last));
      if (percent.textContent !== number + '%') {
        percent.textContent = number + '%';
        percent.setAttribute('aria-valuenow', number);
      }
      if (!complete) {
        frame = requestAnimationFrame(tick);
        return;
      }
      exiting = true;
      loader.classList.add('site-loader--leaving');
      loader.addEventListener('animationend', event => {
        if (event.animationName === 'fw-lift') release(true);
      });
      setTimeout(() => release(true), reduced.matches ? 30 : 780);
    }
    window.addEventListener('load', () => {
      ready = true;
      from = last;
      finalStart = performance.now();
      finishAt = Math.max(start + duration, finalStart + 200);
    }, {once:true});
    window.addEventListener('pagehide', () => release(false), {once:true});
    frame = requestAnimationFrame(tick);
  })();
</script>
