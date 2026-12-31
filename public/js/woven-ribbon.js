(() => {
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const ns = 'http://www.w3.org/2000/svg';
  const tau = Math.PI * 2;
  let uid = 0;

  const el = (tag, attrs = {}) => {
    const node = document.createElementNS(ns, tag);
    for (const [key, value] of Object.entries(attrs)) node.setAttribute(key, String(value));
    return node;
  };

  // Convert sampled points into a continuous quadratic Bezier curve so silk
  // filaments stay organic with zero polygonal kinks.
  function smoothCurve(points) {
    if (points.length < 2) return '';
    let d = `M${points[0][0].toFixed(1)} ${points[0][1].toFixed(1)}`;
    for (let i = 1; i < points.length - 1; i++) {
      const mx = ((points[i][0] + points[i + 1][0]) * 0.5).toFixed(1);
      const my = ((points[i][1] + points[i + 1][1]) * 0.5).toFixed(1);
      d += `Q${points[i][0].toFixed(1)} ${points[i][1].toFixed(1)} ${mx} ${my}`;
    }
    const end = points[points.length - 1];
    return `${d}L${end[0].toFixed(1)} ${end[1].toFixed(1)}`;
  }

  for (const svg of document.querySelectorAll('[data-woven-ribbon]')) {
    const timeline = svg.dataset.wovenRibbon === 'timeline';
    const toggle = svg.closest('section')?.querySelector('[data-weave-toggle]');
    const id = `fw-silk-${++uid}`;

    // Layered luxury silk gradients + soft luminous sheen
    const defs = el('defs');
    const sheenGrad = el('linearGradient', { id: `${id}-sheen`, x1: '0%', y1: '0%', x2: '100%', y2: '0%' });
    const sheenStops = [
      el('stop', { offset: '0%', 'stop-color': '#9bb848', 'stop-opacity': '0.18' }),
      el('stop', { offset: '28%', 'stop-color': '#d4f54f', 'stop-opacity': '0.68' }),
      el('stop', { offset: '50%', 'stop-color': '#f5ffcb', 'stop-opacity': '0.96' }),
      el('stop', { offset: '72%', 'stop-color': '#d4f54f', 'stop-opacity': '0.62' }),
      el('stop', { offset: '100%', 'stop-color': '#7e9938', 'stop-opacity': '0.2' }),
    ];
    sheenGrad.append(...sheenStops);

    const auraGrad = el('linearGradient', { id: `${id}-aura`, x1: '0%', y1: '0%', x2: '0%', y2: '100%' });
    auraGrad.append(
      el('stop', { offset: '0%', 'stop-color': '#d4f54f', 'stop-opacity': '0.11' }),
      el('stop', { offset: '50%', 'stop-color': '#f2f5ec', 'stop-opacity': '0.045' }),
      el('stop', { offset: '100%', 'stop-color': '#d4f54f', 'stop-opacity': '0.09' }),
    );

    const secondaryGrad = el('linearGradient', { id: `${id}-sec`, x1: '0%', y1: '0%', x2: '100%', y2: '0%' });
    secondaryGrad.append(
      el('stop', { offset: '0%', 'stop-color': '#f2f5ec', 'stop-opacity': '0.08' }),
      el('stop', { offset: '50%', 'stop-color': '#d9e8c8', 'stop-opacity': '0.32' }),
      el('stop', { offset: '100%', 'stop-color': '#f2f5ec', 'stop-opacity': '0.08' }),
    );

    const glowFilter = el('filter', { id: `${id}-glow`, x: '-5%', y: '-35%', width: '110%', height: '170%' });
    glowFilter.append(el('feGaussianBlur', { stdDeviation: timeline ? '6' : '5' }));

    defs.append(sheenGrad, auraGrad, secondaryGrad, glowFilter);

    const auraLayer = el('path', { fill: `url(#${id}-aura)`, filter: `url(#${id}-glow)` });
    const bodyLayer = el('path', { fill: `url(#${id}-aura)` });
    const backGroup = el('g');
    const frontGroup = el('g');

    // Primary silk filaments + counter-phased gossamer depth filaments
    const primaryCount = timeline ? 16 : 22;
    const secondaryCount = timeline ? 8 : 10;
    const primaryThreads = [];
    const secondaryThreads = [];

    for (let i = 0; i <= secondaryCount; i++) {
      const t = i / secondaryCount;
      const edgeWeight = 1 - Math.abs(2 * t - 1);
      const thread = el('path', {
        stroke: `url(#${id}-sec)`,
        'stroke-opacity': (0.14 + 0.24 * edgeWeight).toFixed(3),
        'stroke-width': (0.55 + 0.35 * edgeWeight).toFixed(2),
        'stroke-linecap': 'round',
        'vector-effect': 'non-scaling-stroke',
      });
      secondaryThreads.push(thread);
      backGroup.append(thread);
    }

    for (let i = 0; i <= primaryCount; i++) {
      const edge = i === 0 || i === primaryCount;
      const accent = i === 1 || i === primaryCount - 1 || i === Math.round(primaryCount / 2);
      const t = i / primaryCount;
      const bell = Math.sin(Math.PI * t);
      const thread = el('path', {
        stroke: edge || accent ? `url(#${id}-sheen)` : (i % 3 === 0 ? '#eef6d8' : '#c6ea48'),
        'stroke-opacity': (edge ? 0.92 : accent ? 0.58 : 0.16 + 0.26 * bell).toFixed(3),
        'stroke-width': (edge ? 1.35 : accent ? 0.95 : 0.6).toFixed(2),
        'stroke-linecap': 'round',
        'vector-effect': 'non-scaling-stroke',
      });
      primaryThreads.push(thread);
      frontGroup.append(thread);
    }

    svg.append(defs, auraLayer, bodyLayer, backGroup, frontGroup);

    const cycles = timeline ? Math.max(2.2, svg.parentElement.querySelectorAll('li').length * 0.32) : 1.05;
    let elapsed = 0, last = 0, frame = 0, paused = false, visible = false;
    let length = 0, breadth = 0, upright = false;

    function draw() {
      if (!breadth || !length) return;
      const phase = elapsed * (timeline ? 0.00052 : 0.00125);
      const drift = elapsed * (timeline ? 0.00034 : 0.00085);

      // Gentle specular shimmer travelling along the silk ribbon
      const shimmer = 50 + Math.sin(elapsed * 0.00042) * 26;
      sheenStops[1].setAttribute('offset', `${Math.max(8, shimmer - 22).toFixed(1)}%`);
      sheenStops[2].setAttribute('offset', `${shimmer.toFixed(1)}%`);
      sheenStops[3].setAttribute('offset', `${Math.min(92, shimmer + 22).toFixed(1)}%`);

      const steps = Math.max(36, Math.min(timeline ? 120 : 84, Math.ceil(length / 26)));

      // 1. Primary undulating silk ribbon
      const primaryRows = Array.from({ length: primaryCount + 1 }, () => []);
      for (let s = -2; s <= steps + 2; s++) {
        const u = s / steps;
        const angle = tau * u * cycles - phase;
        const harmonic = tau * u * (cycles * 0.55) + drift;
        const spine = Math.sin(angle) * 0.19 + Math.sin(harmonic) * 0.075;
        const twist = Math.cos(angle * 0.85 + 1.15);
        const halfWidth = 0.13 + 0.095 * twist;

        for (let r = 0; r <= primaryCount; r++) {
          const v = (2 * r) / primaryCount - 1;
          const along = u * length + v * Math.min(breadth * 0.05, length * 0.035) * Math.sin(angle);
          const across = breadth * (0.5 + spine + v * halfWidth + 0.022 * Math.sin(angle * 1.5 + v * 1.9));
          primaryRows[r].push(upright ? [across, along] : [along, across]);
        }
      }

      for (let r = 0; r <= primaryCount; r++) {
        primaryThreads[r].setAttribute('d', smoothCurve(primaryRows[r]));
      }

      // Soft translucent ribbon volume between the outer edges
      const topEdge = primaryRows[0];
      const bottomEdge = primaryRows[primaryCount].slice().reverse();
      const bodyPath = `${smoothCurve(topEdge)}${smoothCurve(bottomEdge).replace(/^M/, 'L')}Z`;
      auraLayer.setAttribute('d', bodyPath);
      bodyLayer.setAttribute('d', bodyPath);

      // 2. Counter-phased gossamer depth ribbon
      const secRows = Array.from({ length: secondaryCount + 1 }, () => []);
      for (let s = -2; s <= steps + 2; s++) {
        const u = s / steps;
        const angle = tau * u * (cycles * 0.78) + phase * 0.72 + 1.4;
        const spine = Math.cos(angle) * 0.165 - Math.sin(angle * 1.35 - drift) * 0.055;
        const halfWidth = 0.095 + 0.065 * Math.sin(angle + 0.8);

        for (let r = 0; r <= secondaryCount; r++) {
          const v = (2 * r) / secondaryCount - 1;
          const along = u * length;
          const across = breadth * (0.5 + spine + v * halfWidth);
          secRows[r].push(upright ? [across, along] : [along, across]);
        }
      }

      for (let r = 0; r <= secondaryCount; r++) {
        secondaryThreads[r].setAttribute('d', smoothCurve(secRows[r]));
      }
    }

    function tick(now) {
      if (last) elapsed += Math.min(48, now - last);
      last = now;
      draw();
      frame = requestAnimationFrame(tick);
    }

    function update() {
      cancelAnimationFrame(frame);
      frame = 0;
      last = 0;
      if (toggle) {
        toggle.hidden = reduced.matches;
        toggle.textContent = paused ? 'Play motion' : 'Pause motion';
      }
      if (visible && !paused && !document.hidden && !reduced.matches) {
        frame = requestAnimationFrame(tick);
      }
    }

    new ResizeObserver(([entry]) => {
      const { width, height } = entry.contentRect;
      upright = timeline && height > width;
      length = upright ? height : width;
      breadth = upright ? width : height;
      draw();
    }).observe(svg);

    new IntersectionObserver(entries => {
      visible = entries[entries.length - 1].isIntersecting;
      update();
    }).observe(svg);

    toggle?.addEventListener('click', () => { paused = !paused; update(); });
    document.addEventListener('visibilitychange', update);
    reduced.addEventListener('change', update);
  }
})();
