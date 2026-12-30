(() => {
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const ns = 'http://www.w3.org/2000/svg';
  const tau = Math.PI * 2;
  for (const svg of document.querySelectorAll('[data-woven-ribbon]')) {
    const timeline = svg.dataset.wovenRibbon === 'timeline';
    const toggle = svg.closest('section')?.querySelector('[data-weave-toggle]');
    const horizontal = document.createElementNS(ns, 'g');
    const vertical = document.createElementNS(ns, 'path');
    const stripes = [];
    const threadCount = timeline ? 22 : 32;
    for (let i = 0; i <= threadCount; i++) {
      const thread = document.createElementNS(ns, 'path');
      const edge = i === 0 || i === threadCount;
      thread.setAttribute('stroke', edge ? '#e7ff9f' : i % 4 ? '#c1e944' : '#f5ffba');
      thread.setAttribute('stroke-opacity', edge ? .94 : .36 + .25 * Math.cos(i * .35));
      thread.setAttribute('stroke-width', edge ? 1.25 : .9);
      thread.setAttribute('vector-effect','non-scaling-stroke');
      stripes.push(thread);
      horizontal.append(thread);
    }
    vertical.setAttribute('stroke','#dbff81');
    vertical.setAttribute('stroke-opacity','.22');
    vertical.setAttribute('stroke-width','.75');
    vertical.setAttribute('vector-effect','non-scaling-stroke');
    svg.append(horizontal, vertical);
    let elapsed = 0, last = 0, frame = 0, paused = false, visible = false;
    let length, breadth, upright;

    // One continuous sheet. Each row travels with a slight phase difference, while
    // the cross threads join the same samples as the fabric folds and stretches.
    function draw() {
      if (!breadth || !length) return;
      const phase = elapsed * (timeline ? .0007 : .00165);
      const columns = Math.max(50, Math.min(150, Math.ceil(length / 9)));
      const paths = stripes.map(() => '');
      let weft = '';
      for (let column = -4; column <= columns + 4; column++) {
        const u = column / columns;
        const angle = tau * u * (timeline ? 1.6 : 1.18) - phase;
        const center = Math.sin(angle) * .205 + Math.sin(1.75 * angle + phase * .5) * .052;
        const twist = Math.sin(angle + 1.9);
        const fold = .125 + .073 * twist;
        for (let row = 0; row <= threadCount; row++) {
          const v = 2 * row / threadCount - 1;
          const along = u * length + v * Math.min(breadth * .065, length * .045) * Math.cos(angle);
          const across = breadth * (.5 + center + v * fold + .038 * Math.sin(angle * 2 + v * 2.2));
          const point = upright ? across.toFixed(1) + ' ' + along.toFixed(1) : along.toFixed(1) + ' ' + across.toFixed(1);
          paths[row] += (column === -4 ? 'M' : 'L') + point;
          if (row % 2 === 0) weft += (row === 0 ? 'M' : 'L') + point;
        }
      }
      stripes.forEach((thread,i) => thread.setAttribute('d', paths[i]));
      vertical.setAttribute('d',weft);
    }
    function tick(now) {
      if (now - last >= 1000 / 32) {
        elapsed += last ? Math.min(80,now-last) : 0;
        last = now;
        draw();
      }
      frame = requestAnimationFrame(tick);
    }
    function update() {
      cancelAnimationFrame(frame);
      last = 0;
      if (toggle) {
        toggle.hidden = reduced.matches;
        toggle.textContent = paused ? 'Play motion' : 'Pause motion';
      }
      if (visible && !paused && !document.hidden && !reduced.matches) frame = requestAnimationFrame(tick);
    }
    new ResizeObserver(([entry]) => {
      const {width, height} = entry.contentRect;
      upright = timeline && height > width;
      length = upright ? height : width;
      breadth = upright ? width : height;
      draw();
    }).observe(svg);
    new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; update(); }).observe(svg);
    toggle?.addEventListener('click', () => { paused = !paused; update(); });
    document.addEventListener('visibilitychange', update);
    reduced.addEventListener('change', update);
  }
})();
