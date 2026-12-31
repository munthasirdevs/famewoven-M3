(() => {
  const rail = document.getElementById('story-timeline');
  if (!rail) return;
  const panel = rail.closest('.milestones');
  const path = panel.parentElement;
  const [prev, next] = document.querySelectorAll('[data-timeline-step]');
  const reduce = matchMedia('(prefers-reduced-motion: reduce)');
  const desktop = matchMedia('(min-width:768px)');
  const speed = .8; // Horizontal pixels per vertical pixel in the middle.
  const ramp = 96; // Ease over the first and last 96 pixels of page scroll.
  let pinTop = 0, travel = 0, maxLeft = 0;
  let pendingOffset = 0;
  let frame = 0, lastFrame = 0, syncedLeft = 0, targetLeft = 0;

  const end = () => rail.scrollWidth - rail.clientWidth;
  const update = () => {
    if (prev) prev.disabled = rail.scrollLeft <= 1;
    if (next) next.disabled = rail.scrollLeft >= end() - 1;
  };

  const offset = () => pinTop - path.getBoundingClientRect().top;

  // Mirror the same gentle acceleration at both ends of the sticky section.
  function railPosition(y) {
    const distance = Math.max(0, Math.min(y, travel - y));
    const x = speed * (distance < ramp ? distance ** 2 / (2 * ramp) : distance - ramp / 2);
    return y < travel / 2 ? x : maxLeft - x;
  }

  // Inverse of railPosition so keyboard or touch scrolling hands back cleanly
  // to vertical page scroll, including inside the two eased ends.
  function pagePosition(x) {
    const distance = Math.min(x, maxLeft - x) / speed;
    const y = distance < ramp / 2 ? Math.sqrt(2 * ramp * distance) : distance + ramp / 2;
    return x < maxLeft / 2 ? y : travel - y;
  }

  function stopMotion() {
    cancelAnimationFrame(frame);
    frame = 0;
  }

  function glide(now) {
    const dt = Math.max(0, Math.min(40, now - lastFrame));
    lastFrame = now;
    const remaining = targetLeft - syncedLeft;
    syncedLeft = Math.abs(remaining) < .25 ? targetLeft
      : syncedLeft + remaining * (1 - Math.exp(-dt / 82));
    rail.scrollLeft = syncedLeft;
    frame = syncedLeft === targetLeft ? 0 : requestAnimationFrame(glide);
  }

  // The browser owns vertical scrolling and sticky positioning. Smoothly damp
  // horizontal progress so wheel notches glide continuously with the page.
  function followPage() {
    if (!travel) return;
    let y = offset();
    // Carry any pre-pin keyboard/touch horizontal progress into the sticky range
    // without moving the panel or replaying earlier cards.
    if ((pendingOffset > 0 && y >= 0) || (pendingOffset < 0 && y <= travel)) {
      if (y >= 0 && y <= travel) {
        const progress = Math.max(0, Math.min(travel, y + pendingOffset));
        window.scrollBy({top:progress - y, behavior:'instant'});
        y = offset();
      }
      pendingOffset = 0;
    }
    const left = Math.max(0, Math.min(maxLeft, railPosition(y)));
    if (Math.abs(left - targetLeft) < .1) return;
    targetLeft = left;
    if (!frame) {
      lastFrame = performance.now();
      frame = requestAnimationFrame(glide);
    }
  }

  function onRailScroll() {
    update();
    if (!travel || Math.abs(rail.scrollLeft - syncedLeft) < 1.5) return;
    stopMotion();
    syncedLeft = Math.max(0, Math.min(maxLeft, rail.scrollLeft));
    const y = offset();
    const progress = pagePosition(syncedLeft);
    if (y < -.5 || y > travel + .5) {
      pendingOffset = progress - (y < 0 ? 0 : travel);
      return;
    }
    pendingOffset = 0;
    targetLeft = syncedLeft;
    window.scrollBy({top:progress - y, behavior:'instant'});
  }

  function setLayout() {
    stopMotion();
    pendingOffset = 0;
    if (desktop.matches) rail.tabIndex = 0;
    else rail.removeAttribute('tabindex');
    maxLeft = desktop.matches && !reduce.matches ? end() : 0;
    travel = maxLeft ? maxLeft / speed + ramp : 0;
    path.classList.toggle('is-pinned', travel > 0);
    if (travel) {
      pinTop = Math.max(0, Math.round((innerHeight - panel.offsetHeight) / 2));
      path.style.setProperty('--timeline-top', pinTop + 'px');
      path.style.setProperty('--timeline-travel', travel + 'px');
      syncedLeft = targetLeft = Math.max(0, Math.min(maxLeft, railPosition(offset())));
      rail.scrollLeft = syncedLeft;
    } else {
      path.style.removeProperty('--timeline-top');
      path.style.removeProperty('--timeline-travel');
    }
    update();
  }

  function move(direction) {
    stopMotion();
    const step = rail.querySelector('li').getBoundingClientRect().width;
    const left = direction === 'Home' ? 0 : direction === 'End' ? end() : rail.scrollLeft + step * direction;
    rail.scrollTo({left, behavior:reduce.matches ? 'instant' : 'smooth'});
  }
  prev?.addEventListener('click', () => move(-1));
  next?.addEventListener('click', () => move(1));
  rail.addEventListener('keydown', event => {
    if (!desktop.matches || event.altKey || event.ctrlKey || event.metaKey) return;
    if (!['Home','End','ArrowRight','ArrowLeft'].includes(event.key)) return;
    event.preventDefault();
    move(({ArrowRight:1,ArrowLeft:-1})[event.key] ?? event.key);
  });
  rail.addEventListener('scroll', onRailScroll, {passive:true});
  window.addEventListener('scroll', followPage, {passive:true});
  window.addEventListener('resize', setLayout);
  new ResizeObserver(setLayout).observe(panel);
  reduce.addEventListener('change', setLayout);
  desktop.addEventListener('change', setLayout);
  setLayout();
})();
