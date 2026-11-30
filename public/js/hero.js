/**
 * Famewoven Hero Interactive Engine
 * Spec: Section 10.1 of Blueprint
 * Includes: Mechanical Split-Flap departure board,
 * smooth entrance sequencing, and continuous rotation.
 */

window.initHero = function () {
  const heroSection = document.getElementById('hero');
  if (!heroSection) return;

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
  const board = document.getElementById('flap-board');
  const boardContainer = document.getElementById('flap-container');

  let wordIndex = 0;
  if (window._fwFlapTimer) {
    clearInterval(window._fwFlapTimer);
    window._fwFlapTimer = null;
  }

  function rollTo(text) {
    if (!board) return;
    board.innerHTML = '';
    if (boardContainer) {
      boardContainer.setAttribute('aria-label', 'Built for ' + text);
    }

    const chars = [...text.toUpperCase()];
    chars.forEach((ch, i) => {
      const cell = document.createElement('span');
      cell.className = 'flap-cell' + (ch === ' ' ? ' flap-space' : '');
      cell.setAttribute('aria-hidden', 'true');

      if (ch === ' ') {
        cell.innerHTML = '&nbsp;';
        board.appendChild(cell);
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
      board.appendChild(cell);

      if (typeof gsap !== 'undefined') {
        gsap.fromTo(strip,
          { yPercent: 0 },
          {
            yPercent: -100 * n / (n + 1),
            duration: 0.6 + i * 0.025,
            ease: 'power3.out',
            delay: i * 0.02
          }
        );
      }
    });
  }

  function startRotation() {
    if (window._fwFlapTimer) clearInterval(window._fwFlapTimer);
    window._fwFlapTimer = setInterval(() => {
      wordIndex = (wordIndex + 1) % WORDS.length;
      rollTo(WORDS[wordIndex]);
    }, 3500);
  }

  // Hero Entrance Sequence
  if (typeof gsap !== 'undefined') {
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduce) {
      rollTo(WORDS[0]);
      return;
    }

    const heroTl = gsap.timeline({
      onComplete: () => {
        startRotation();
      }
    });

    // 1. Planetary Horizon backdrop entrance
    const heroBgImg = document.getElementById('hero-bg-img');
    if (heroBgImg) {
      heroTl.fromTo(heroBgImg,
        { scale: 1.05, opacity: 0 },
        { scale: 1.0, opacity: 0.85, duration: 1.0, ease: 'power2.out' },
        0
      );
    }

    // 2. Main H1 lines rise from mask promptly
    heroTl.fromTo('.hero-h1-line',
      { yPercent: 110, opacity: 0 },
      { yPercent: 0, opacity: 1, duration: 0.85, stagger: 0.1, ease: 'power3.out' },
      0.08
    );

    // 3. Flap board roll starts as audience line appears
    heroTl.add(() => {
      rollTo(WORDS[0]);
    }, 0.3);

    // 4. Subtitle & audiences line rise
    heroTl.fromTo(['#hero-audience-line', '#hero-sub'],
      { y: 20, opacity: 0 },
      { y: 0, opacity: 1, duration: 0.65, stagger: 0.08, ease: 'power3.out' },
      0.35
    );

    // 5. CTAs rise
    heroTl.fromTo('#hero-ctas > *',
      { y: 16, opacity: 0 },
      { y: 0, opacity: 1, duration: 0.55, stagger: 0.08, ease: 'power2.out' },
      0.55
    );

  } else {
    rollTo(WORDS[0]);
  }
};
