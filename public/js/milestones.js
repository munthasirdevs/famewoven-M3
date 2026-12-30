(() => {
  const rail = document.getElementById('story-timeline');
  if (!rail) return;
  const [prev, next] = document.querySelectorAll('[data-timeline-step]');
  const reduce = matchMedia('(prefers-reduced-motion: reduce)');
  const desktop = matchMedia('(min-width:768px)');
  let drag;

  const end = () => rail.scrollWidth - rail.clientWidth;
  const update = () => {
    prev.disabled = rail.scrollLeft <= 1;
    next.disabled = rail.scrollLeft >= end() - 1;
  };
  const setLayout = () => {
    if (desktop.matches) rail.tabIndex = 0;
    else rail.removeAttribute('tabindex');
    update();
  };
  function move(direction) {
    const step = rail.querySelector('li').getBoundingClientRect().width;
    const left = direction === 'Home' ? 0 : direction === 'End' ? end() : rail.scrollLeft + step * direction;
    rail.scrollTo({left, behavior:reduce.matches ? 'instant' : 'smooth'});
  }
  prev.addEventListener('click', () => move(-1));
  next.addEventListener('click', () => move(1));
  rail.addEventListener('keydown', event => {
    if (!desktop.matches || event.altKey || event.ctrlKey || event.metaKey) return;
    if (!['Home','End','ArrowRight','ArrowLeft'].includes(event.key)) return;
    event.preventDefault();
    move(({ArrowRight:1,ArrowLeft:-1})[event.key] ?? event.key);
  });
  // Touch and trackpads use native momentum scrolling. Mouse users can grab the fabric.
  rail.addEventListener('pointerdown', event => {
    if (!desktop.matches || event.pointerType !== 'mouse' || event.button !== 0) return;
    drag = {x:event.clientX, offset:rail.scrollLeft};
    rail.setPointerCapture(event.pointerId);
    rail.classList.add('dragging');
  });
  rail.addEventListener('pointermove', event => {
    if (drag) rail.scrollLeft = drag.offset + drag.x - event.clientX;
  });
  rail.addEventListener('lostpointercapture', () => {
    drag = null;
    rail.classList.remove('dragging');
  });
  rail.addEventListener('scroll', update, {passive:true});
  new ResizeObserver(update).observe(rail);
  desktop.addEventListener('change', setLayout);
  setLayout();
})();
