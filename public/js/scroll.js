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



  // 5. Accordion Mechanics (Section 10.11)
  document.querySelectorAll('.faq-accordion-item').forEach((item, index) => {
    const trigger = item.querySelector('.faq-trigger');
    const body = item.querySelector('.faq-answer-inner');
    const icon = item.querySelector('.faq-icon');

    if (trigger && body) {
      trigger.id = `faq-question-${index + 1}`;
      body.id = `faq-answer-${index + 1}`;
      trigger.setAttribute('aria-controls', body.id);
      body.setAttribute('role', 'region');
      body.setAttribute('aria-labelledby', trigger.id);
      body.setAttribute('aria-hidden', 'true');

      trigger.addEventListener('click', () => {
        const isOpen = item.classList.contains('is-open');

        // Close all other open items for cleaner UX
        document.querySelectorAll('.faq-accordion-item.is-open').forEach(other => {
          if (other !== item) {
            other.classList.remove('is-open');
            const otherBody = other.querySelector('.faq-answer-inner');
            const otherIcon = other.querySelector('.faq-icon');
            if (otherBody) {
              otherBody.style.height = '0px';
              otherBody.setAttribute('aria-hidden', 'true');
            }
            if (otherIcon) otherIcon.style.transform = 'rotate(0deg)';
            other.querySelector('.faq-trigger')?.setAttribute('aria-expanded', 'false');
          }
        });

        if (isOpen) {
          item.classList.remove('is-open');
          body.style.height = '0px';
          body.setAttribute('aria-hidden', 'true');
          if (icon) icon.style.transform = 'rotate(0deg)';
          trigger.setAttribute('aria-expanded', 'false');
        } else {
          item.classList.add('is-open');
          body.style.height = body.scrollHeight + 'px';
          body.setAttribute('aria-hidden', 'false');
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

  // 7. Creators Dual Audience Switch handled cleanly in creators.blade.php (Creators 1st, Brands 2nd)

  // 8. Contact Strategy Call AJAX handler lives in contact.blade.php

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



