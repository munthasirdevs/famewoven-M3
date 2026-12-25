(function () {
  if (typeof gsap === 'undefined' || typeof ScrollTrigger === 'undefined') return;
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  gsap.registerPlugin(ScrollTrigger);

  // Stagger fade-in for cards
  document.querySelectorAll('.stagger-grid').forEach(grid => {
    gsap.fromTo(grid.children,
      { y: 24, opacity: 0 },
      {
        y: 0,
        opacity: 1,
        duration: 0.65,
        stagger: 0.08,
        ease: 'power3.out',
        scrollTrigger: {
          trigger: grid,
          start: 'top 86%',
          once: true
        }
      }
    );
  });

  // Founder Section & Final CTA kinetic scroll reveals
  [
    { section: '#founder-section', selector: '.founder-reveal' },
    { section: '#final-cta', selector: '.cta-reveal' }
  ].forEach(({ section, selector }) => {
    const root = document.querySelector(section);
    if (!root) return;
    const targets = root.querySelectorAll(selector);
    if (!targets.length) return;

    gsap.fromTo(targets,
      { y: 18, scale: 0.985, opacity: 0 },
      {
        y: 0,
        scale: 1,
        opacity: 1,
        duration: 0.6,
        stagger: 0.075,
        ease: 'power3.out',
        clearProps: 'transform',
        scrollTrigger: {
          trigger: root,
          start: 'top 82%',
          once: true
        }
      }
    );
  });

  // Subtle magnetic pull on Founder & Final CTA primary buttons (fine pointer only)
  if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
    document.querySelectorAll('.cta-primary-btn').forEach(btn => {
      btn.addEventListener('pointermove', event => {
        if (event.pointerType !== 'mouse') return;
        const rect = btn.getBoundingClientRect();
        const x = ((event.clientX - rect.left) / rect.width - 0.5) * 10;
        const y = ((event.clientY - rect.top) / rect.height - 0.5) * 6;
        gsap.to(btn, { x, y, duration: 0.25, ease: 'power2.out', overwrite: 'auto' });
      });
      btn.addEventListener('pointerleave', () => {
        gsap.to(btn, { x: 0, y: 0, duration: 0.35, ease: 'power3.out', overwrite: 'auto' });
      });
    });
  }

  // The Weave System Thread Draw (Section 10.4)
  const threadPath = document.getElementById('weave-thread-path');
  const weaveSteps = document.querySelectorAll('.weave-step-card');
  if (threadPath && weaveSteps.length > 0) {
    const pathLength = threadPath.getTotalLength();
    threadPath.style.strokeDasharray = pathLength;
    threadPath.style.strokeDashoffset = pathLength;

    gsap.to(threadPath, {
      strokeDashoffset: 0,
      ease: 'none',
      scrollTrigger: {
        trigger: '#weave-system-section',
        start: 'top 70%',
        end: 'bottom 80%',
        scrub: 0.5,
        onUpdate: (self) => {
          const stepIndex = Math.min(Math.floor(self.progress * weaveSteps.length), weaveSteps.length - 1);
          weaveSteps.forEach((card, idx) => {
            if (idx <= stepIndex) {
              card.classList.add('border-lime/40', 'bg-white/[0.04]');
            } else {
              card.classList.remove('border-lime/40', 'bg-white/[0.04]');
            }
          });
        }
      }
    });
  }

  // Problem Section sequential brighten scrub (Section 10.3)
  const problemCards = document.querySelectorAll('.problem-card');
  if (problemCards.length > 0) {
    problemCards.forEach((card, idx) => {
      gsap.fromTo(card,
        { opacity: 0.35, y: 15 },
        {
          opacity: 1,
          y: 0,
          duration: 0.8,
          ease: 'power2.out',
          scrollTrigger: {
            trigger: card,
            start: 'top 80%',
            end: 'top 50%',
            scrub: true
          }
        }
      );
    });
  }

  // Vetting Score Animated SVG Meter Ring (Section 10.8)
  const vettingRing = document.getElementById('vetting-score-ring');
  const vettingScoreNum = document.getElementById('vetting-score-val');
  if (vettingRing && vettingScoreNum) {
    const circumference = 2 * Math.PI * 54; // r=54
    vettingRing.style.strokeDasharray = circumference;
    vettingRing.style.strokeDashoffset = circumference;

    const targetScore = 94;
    const targetOffset = circumference * (1 - targetScore / 100);
    const scoreObj = { val: 0 };

    ScrollTrigger.create({
      trigger: '#vetting-section',
      start: 'top 80%',
      once: true,
      onEnter: () => {
        gsap.to(vettingRing, {
          strokeDashoffset: targetOffset,
          duration: 2.0,
          ease: 'power2.out'
        });
        gsap.to(scoreObj, {
          val: targetScore,
          duration: 2.0,
          ease: 'power2.out',
          onUpdate: () => {
            vettingScoreNum.textContent = Math.round(scoreObj.val) + '%';
          }
        });
      }
    });
  }
})();
