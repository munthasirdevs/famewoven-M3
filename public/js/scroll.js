/**
 * Famewoven Scroll & Interactive Components Orchestration
 * Spec: Sections 6, 7, 9, 10, 11 of Blueprint (New Text Document.md)
 */

document.addEventListener('DOMContentLoaded', function () {
  const hasFinePointer = window.matchMedia('(hover: hover) and (any-pointer: fine)').matches;
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // 1. Liquid Glass Specular Sheen Cursor Tracker (Section 6)
  if (hasFinePointer) {
    document.addEventListener('pointermove', e => {
      if (e.pointerType !== 'mouse') return;
      const card = e.target && e.target.closest ? e.target.closest('.glass') : null;
      if (!card) return;
      const r = card.getBoundingClientRect();
      card.style.setProperty('--mx', (e.clientX - r.left) + 'px');
      card.style.setProperty('--my', (e.clientY - r.top) + 'px');
    }, { passive: true });
  }

  // 2. Custom Cursor with "View" state over case studies (Section 9.3)
  const cursorDot = document.getElementById('custom-cursor-dot');
  const cursorRing = document.getElementById('custom-cursor-ring');

  if (cursorDot && cursorRing && hasFinePointer && !reduceMotion) {
    let active = false;
    let pointerX = -100;
    let pointerY = -100;
    let ringX = -100;
    let ringY = -100;
    let rafId = null;

    const nativeCursorSelector = 'input, textarea, select, [contenteditable="true"], iframe, video, [disabled]';
    const viewSelector = '.case-study-card, [data-cursor-view]';
    const interactiveSelector = 'a, button, .interactive-card, [role="button"]';

    const showCursor = (x, y) => {
      pointerX = x;
      pointerY = y;
      if (!active) {
        active = true;
        ringX = x;
        ringY = y;
        document.documentElement.classList.add('has-custom-cursor');
        cursorDot.style.display = 'block';
        cursorRing.style.display = 'flex';
        cursorDot.style.transform = `translate3d(${x}px, ${y}px, 0) translate(-50%, -50%)`;
        cursorRing.style.transform = `translate3d(${x}px, ${y}px, 0) translate(-50%, -50%)`;
        cursorDot.style.opacity = '1';
        cursorRing.style.opacity = '1';
        startLoop();
      }
    };

    const disableCursor = () => {
      active = false;
      document.documentElement.classList.remove('has-custom-cursor');
      cursorRing.classList.remove('cursor-view', 'cursor-hover');
      cursorRing.textContent = '';
      cursorDot.style.opacity = '0';
      cursorRing.style.opacity = '0';
      if (rafId !== null) {
        cancelAnimationFrame(rafId);
        rafId = null;
      }
    };

    const startLoop = () => {
      if (rafId !== null) return;
      const tick = () => {
        if (!active) {
          rafId = null;
          return;
        }
        ringX += (pointerX - ringX) * 0.22;
        ringY += (pointerY - ringY) * 0.22;
        cursorDot.style.transform = `translate3d(${pointerX}px, ${pointerY}px, 0) translate(-50%, -50%)`;
        cursorRing.style.transform = `translate3d(${ringX}px, ${ringY}px, 0) translate(-50%, -50%)`;
        rafId = requestAnimationFrame(tick);
      };
      rafId = requestAnimationFrame(tick);
    };

    window.addEventListener('pointermove', e => {
      if (e.pointerType && e.pointerType !== 'mouse') {
        disableCursor();
        return;
      }
      const target = e.target && e.target.closest ? e.target : null;
      if (target && target.closest(nativeCursorSelector)) {
        cursorDot.style.opacity = '0';
        cursorRing.style.opacity = '0';
        pointerX = e.clientX;
        pointerY = e.clientY;
        return;
      }
      showCursor(e.clientX, e.clientY);
      cursorRing.style.opacity = '1';

      if (target && target.closest(viewSelector)) {
        cursorRing.classList.add('cursor-view');
        cursorRing.classList.remove('cursor-hover');
        if (cursorRing.textContent !== 'View') cursorRing.textContent = 'View';
        cursorDot.style.opacity = '0';
      } else if (target && target.closest(interactiveSelector)) {
        cursorRing.classList.remove('cursor-view');
        cursorRing.classList.add('cursor-hover');
        if (cursorRing.textContent !== '') cursorRing.textContent = '';
        cursorDot.style.opacity = '1';
      } else {
        cursorRing.classList.remove('cursor-view', 'cursor-hover');
        if (cursorRing.textContent !== '') cursorRing.textContent = '';
        cursorDot.style.opacity = '1';
      }
    }, { passive: true });

    document.addEventListener('pointerleave', disableCursor);
    window.addEventListener('blur', disableCursor);
    window.addEventListener('touchstart', disableCursor, { passive: true });
    document.addEventListener('visibilitychange', () => {
      if (document.hidden) disableCursor();
    });
  } else {
    document.documentElement.classList.remove('has-custom-cursor');
    if (cursorDot) cursorDot.style.display = 'none';
    if (cursorRing) cursorRing.style.display = 'none';
  }



  // 4. GSAP ScrollTrigger Animations
  if (typeof gsap !== 'undefined' && typeof ScrollTrigger !== 'undefined' && !reduceMotion) {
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
  }

  // 5. Accordion Mechanics (Section 10.11)
  document.querySelectorAll('.faq-accordion-item').forEach(item => {
    const trigger = item.querySelector('.faq-trigger');
    const body = item.querySelector('.faq-answer-inner');
    const icon = item.querySelector('.faq-icon');

    if (trigger && body) {
      trigger.addEventListener('click', () => {
        const isOpen = item.classList.contains('is-open');

        // Close all other open items for cleaner UX
        document.querySelectorAll('.faq-accordion-item.is-open').forEach(other => {
          if (other !== item) {
            other.classList.remove('is-open');
            const otherBody = other.querySelector('.faq-answer-inner');
            const otherIcon = other.querySelector('.faq-icon');
            if (otherBody) otherBody.style.height = '0px';
            if (otherIcon) otherIcon.style.transform = 'rotate(0deg)';
            other.querySelector('.faq-trigger')?.setAttribute('aria-expanded', 'false');
          }
        });

        if (isOpen) {
          item.classList.remove('is-open');
          body.style.height = '0px';
          if (icon) icon.style.transform = 'rotate(0deg)';
          trigger.setAttribute('aria-expanded', 'false');
        } else {
          item.classList.add('is-open');
          body.style.height = body.scrollHeight + 'px';
          if (icon) icon.style.transform = 'rotate(45deg)';
          trigger.setAttribute('aria-expanded', 'true');
        }
      });
    }
  });

  // 6. Testimonials Auto-Advancing Slider (Section 10.10)
  const slides = document.querySelectorAll('.testimonial-slide');
  if (slides.length > 1) {
    let currentSlide = 0;
    setInterval(() => {
      slides[currentSlide].classList.remove('opacity-100', 'pointer-events-auto');
      slides[currentSlide].classList.add('opacity-0', 'pointer-events-none');

      currentSlide = (currentSlide + 1) % slides.length;

      slides[currentSlide].classList.remove('opacity-0', 'pointer-events-none');
      slides[currentSlide].classList.add('opacity-100', 'pointer-events-auto');
    }, 7000);
  }

  // 7. Creators Dual Audience Switch (Section 11.3)
  const toggleBrands = document.getElementById('toggle-brands');
  const toggleCreators = document.getElementById('toggle-creators');
  const viewBrands = document.getElementById('audience-brands-view');
  const viewCreators = document.getElementById('audience-creators-view');
  const toggleThumb = document.getElementById('audience-toggle-thumb');

  if (toggleBrands && toggleCreators && viewBrands && viewCreators && toggleThumb) {
    toggleBrands.addEventListener('click', () => {
      toggleThumb.style.transform = 'translateX(0%)';
      toggleBrands.classList.add('text-ink');
      toggleBrands.classList.remove('text-muted');
      toggleCreators.classList.remove('text-ink');
      toggleCreators.classList.add('text-muted');

      viewBrands.classList.remove('hidden');
      viewCreators.classList.add('hidden');
    });

    toggleCreators.addEventListener('click', () => {
      toggleThumb.style.transform = 'translateX(100%)';
      toggleCreators.classList.add('text-ink');
      toggleCreators.classList.remove('text-muted');
      toggleBrands.classList.remove('text-ink');
      toggleBrands.classList.add('text-muted');

      viewCreators.classList.remove('hidden');
      viewBrands.classList.add('hidden');
    });
  }

  // 8. Contact Strategy Call Form AJAX Submission Simulator (Section 11.7)
  const contactForm = document.getElementById('strategy-call-form');
  const contactSuccess = document.getElementById('strategy-call-success');

  if (contactForm && contactSuccess) {
    contactForm.addEventListener('submit', e => {
      e.preventDefault();
      const submitBtn = contactForm.querySelector('button[type="submit"]');
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="label-caps">Securing Brief...</span>';
      }

      setTimeout(() => {
        contactForm.classList.add('hidden');
        contactSuccess.classList.remove('hidden');

        // Animate SVG checkmark drawing
        const checkPath = document.getElementById('success-check-path');
        if (checkPath && typeof gsap !== 'undefined') {
          const l = checkPath.getTotalLength();
          checkPath.style.strokeDasharray = l;
          checkPath.style.strokeDashoffset = l;
          gsap.to(checkPath, { strokeDashoffset: 0, duration: 0.8, ease: 'power2.out' });
        }
      }, 700);
    });
  }

  // 10. Trust Strip Infinite Marquee Dynamic Generator (Section 10.2)
  function initTrustMarquee() {
    const trustMarqueeTrack = document.getElementById('trust-marquee-track');
    if (!trustMarqueeTrack) return;
    const TRUST_BRANDS = [
      'HeyGen',
      'higgsfield',
      'omneky',
      'imagineart',
      'flot.ai',
      'skywork',
      'Sintra.ai'
    ];
    window.TRUST_BRANDS = TRUST_BRANDS;

    // Generate seamless dual sequence for infinite translation
    const items = [...TRUST_BRANDS, ...TRUST_BRANDS, ...TRUST_BRANDS, ...TRUST_BRANDS];
    trustMarqueeTrack.innerHTML = items.map(brand => `
      <span class="whitespace-nowrap transition-colors hover:text-[#D4F54F] cursor-default">${brand}</span>
      <span class="text-[#D4F54F]/40 font-mono text-sm select-none" aria-hidden="true">/</span>
    `).join('');
  }

  initTrustMarquee();
});



