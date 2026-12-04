/**
 * Famewoven Hero Interactive Engine
 * Spec: Section 10.1 of Blueprint
 * Rotates the mechanical split-flap board while the hero is visible.
 */

(function () {
  const heroSection = document.getElementById('hero');
  const board = document.getElementById('flap-board');
  const boardContainer = document.getElementById('flap-container');
  if (!heroSection || !board || !boardContainer || typeof gsap === 'undefined'
    || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  const WORDS = [
    'AI Tools',
    'Automation',
    'SaaS Product',
    'Creators',
    'Conglomerates',
    'Industries',
    'AI Agents',
    'Tech Products',
    'Tech Startups'
  ];
  const CH = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
  let wordIndex = 0;
  let timer = null;
  let inView = !('IntersectionObserver' in window);

  function rollTo(text) {
    const nextCells = document.createDocumentFragment();
    const flaps = [];
    boardContainer.setAttribute('aria-label', 'Built for ' + text);

    const chars = [...text.toUpperCase()];
    chars.forEach((ch, i) => {
      const cell = document.createElement('span');
      cell.className = 'flap-cell' + (ch === ' ' ? ' flap-space' : '');
      cell.setAttribute('aria-hidden', 'true');

      if (ch === ' ') {
        cell.innerHTML = '&nbsp;';
        nextCells.appendChild(cell);
        return;
      }

      const strip = document.createElement('span');
      strip.className = 'flap-strip';

      const n = 4 + (i % 3);
      let html = '';
      for (let k = 0; k < n; k++) {
        html += `<i>${CH[(Math.random() * 26) | 0]}</i>`;
      }
      html += `<i>${ch}</i>`;
      strip.innerHTML = html;
      cell.appendChild(strip);
      nextCells.appendChild(cell);
      flaps.push({ strip, n, i });
    });

    board.replaceChildren(nextCells);
    flaps.forEach(({ strip, n, i }) => {
      gsap.to(strip, {
        yPercent: -100 * n / (n + 1),
        duration: 0.6 + i * 0.025,
        ease: 'power3.out',
        delay: i * 0.02,
      });
    });
  }

  function syncRotation() {
    if (!inView || document.hidden) {
      clearInterval(timer);
      timer = null;
      return;
    }
    if (timer !== null) return;
    timer = setInterval(() => {
      wordIndex = (wordIndex + 1) % WORDS.length;
      rollTo(WORDS[wordIndex]);
    }, 3500);
  }

  if (!inView) {
    new IntersectionObserver(([entry]) => {
      inView = entry.isIntersecting;
      syncRotation();
    }).observe(heroSection);
  }
  document.addEventListener('visibilitychange', syncRotation);
  syncRotation();
})();
