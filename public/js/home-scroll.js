(function () {
  if (typeof gsap === 'undefined' || typeof ScrollTrigger === 'undefined') return;

  gsap.registerPlugin(ScrollTrigger);

  // Text reveals on headings with .reveal-heading
  document.querySelectorAll('.reveal-heading').forEach(heading => {
    gsap.fromTo(heading.querySelectorAll('.reveal-line'),
      { yPercent: 105, opacity: 0 },
      {
        yPercent: 0,
        opacity: 1,
        duration: 1.0,
        stagger: 0.08,
        ease: 'expo.out',
        scrollTrigger: {
          trigger: heading,
          start: 'top 85%',
          once: true
        }
      }
    );
  });

  // Stagger fade-in for cards
  document.querySelectorAll('.stagger-grid').forEach(grid => {
    gsap.fromTo(grid.children,
      { y: 35, opacity: 0 },
      {
        y: 0,
        opacity: 1,
        duration: 0.75,
        stagger: 0.1,
        ease: 'power3.out',
        scrollTrigger: {
          trigger: grid,
          start: 'top 85%',
          once: true
        }
      }
    );
  });

  // Stat Band Number Counters (Section 10.6)
  document.querySelectorAll('.stat-counter').forEach(stat => {
    const targetVal = parseFloat(stat.getAttribute('data-target') || '0');
    const prefix = stat.getAttribute('data-prefix') || '';
    const suffix = stat.getAttribute('data-suffix') || '';
    const decimals = parseInt(stat.getAttribute('data-decimals') || '0', 10);
    const obj = { val: 0 };

    ScrollTrigger.create({
      trigger: stat,
      start: 'top 88%',
      once: true,
      onEnter: () => {
        gsap.to(obj, {
          val: targetVal,
          duration: 2.0,
          ease: 'power2.out',
          onUpdate: () => {
            stat.textContent = prefix + (decimals > 0 ? obj.val.toFixed(decimals) : Math.round(obj.val).toLocaleString()) + suffix;
          }
        });
      }
    });
  });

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
