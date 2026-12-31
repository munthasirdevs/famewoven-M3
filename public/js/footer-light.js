(() => {
  const banner = document.querySelector('.fw-foot-banner');
  const toggle = banner?.querySelector('.fw-wave-toggle');
  if (!toggle) return;
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  let visible = false;
  let paused = false;
  function update() {
    toggle.hidden = reduced.matches;
    toggle.setAttribute('aria-label', paused ? 'Play footer animation' : 'Pause footer animation');
    banner.classList.toggle('wave-paused', paused);
    banner.classList.toggle('wave-running', visible && !document.hidden && !paused && !reduced.matches);
  }
  toggle.addEventListener('click', () => { paused = !paused; update(); });
  document.addEventListener('visibilitychange', update);
  reduced.addEventListener('change', update);
  new IntersectionObserver(entries => {
    visible = entries[entries.length - 1].isIntersecting;
    update();
  }).observe(banner);
  update();
})();
