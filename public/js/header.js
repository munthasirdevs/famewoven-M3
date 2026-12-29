/**
 * Famewoven Global Floating Glass Navigation & Mega-Menu
 * Spec: Section 9.1 of Blueprint (New Text Document.md)
 */

document.addEventListener('DOMContentLoaded', function () {
  const header = document.getElementById('main-header');
  if (!header) return;

  const headerPill = document.getElementById('header-pill');
  const servicesTrigger = document.getElementById('nav-services-trigger');
  const servicesMegaMenu = document.getElementById('services-mega-menu');
  const mobileToggle = document.getElementById('mobile-menu-toggle');
  const mobileDrawer = document.getElementById('mobile-drawer');
  const mobileClose = document.getElementById('mobile-menu-close');
  const navTrack = document.getElementById('nav-items-track');
  const navDot = document.getElementById('nav-active-dot');

  let lastScrollY = window.scrollY;
  let isMegaOpen = false;

  // 1. Scroll-Direction Hide / Reveal & Glass Density
  function handleScroll() {
    const currentY = Math.max(0, window.scrollY);

    // Glass density enhancement after 80px
    if (headerPill) {
      if (currentY > 80) {
        headerPill.classList.add('glass--dense');
      } else {
        headerPill.classList.remove('glass--dense');
      }
    }

    // Hide on scroll down, show on scroll up
    if (Math.abs(currentY - lastScrollY) < 3 && currentY > 140) return;
    const hide = currentY > 140 && currentY > lastScrollY && !isMegaOpen
      && !header.querySelector(':focus-visible') && mobileToggle?.getAttribute('aria-expanded') !== 'true';
    header.classList.toggle('is-away', hide);
    lastScrollY = Math.max(0, currentY);
  }

  window.addEventListener('scroll', handleScroll, { passive: true });
  handleScroll();
  header.addEventListener('focusin', () => header.classList.remove('is-away'));

  // 2. Sliding Active Lime Dot on Nav Hover
  if (navTrack && navDot) {
    const links = navTrack.querySelectorAll('.nav-link');
    const activeLink = navTrack.querySelector('.nav-link.is-current');

    function moveDot(target) {
      if (!target) return;
      const trackRect = navTrack.getBoundingClientRect();
      const targetRect = target.getBoundingClientRect();
      const x = targetRect.left - trackRect.left + (targetRect.width / 2) - 3;
      navDot.style.transform = `translateX(${x}px)`;
      navDot.style.opacity = '1';
    }

    if (activeLink) {
      navDot.style.transition = 'none';
      moveDot(activeLink);
      requestAnimationFrame(() => { navDot.style.transition = ''; });
      document.fonts?.ready.then(() => moveDot(activeLink));
      window.addEventListener('resize', () => moveDot(activeLink), { passive: true });
    }

    links.forEach(link => {
      link.addEventListener('mouseenter', () => moveDot(link));
    });

    navTrack.addEventListener('mouseleave', () => {
      if (activeLink) moveDot(activeLink);
      else navDot.style.opacity = '0';
    });
  }

  // 3. Services Mega-Menu (clipPath reveal & light-dismiss)
  if (servicesTrigger && servicesMegaMenu) {
    let closeTimeout;
    let pinned = false;
    const desktop = matchMedia('(min-width: 1024px)');

    function setOpen(open, pin = false) {
      clearTimeout(closeTimeout);
      isMegaOpen = open && desktop.matches;
      pinned = pin && isMegaOpen;
      servicesMegaMenu.inert = !isMegaOpen;
      servicesMegaMenu.classList.toggle('is-active', isMegaOpen);
      servicesTrigger.setAttribute('aria-expanded', String(isMegaOpen));
    }

    function leave() {
      if (!pinned && !servicesMegaMenu.contains(document.activeElement)) {
        closeTimeout = setTimeout(() => setOpen(false), 180);
      }
    }

    setOpen(false);
    for (const el of [servicesTrigger, servicesMegaMenu]) {
      el.addEventListener('pointerenter', event => {
        if (event.pointerType === 'mouse') setOpen(true, pinned);
      });
      el.addEventListener('pointerleave', leave);
    }
    servicesTrigger.addEventListener('click', () => setOpen(!pinned, true));
    servicesTrigger.addEventListener('keydown', event => {
      if (event.key === 'ArrowDown' || (isMegaOpen && event.key === 'Tab' && !event.shiftKey)) {
        event.preventDefault();
        setOpen(true, true);
        servicesMegaMenu.querySelector('a')?.focus();
      }
    });
    servicesMegaMenu.addEventListener('keydown', event => {
      if (event.key === 'Tab' && event.shiftKey && event.target === servicesMegaMenu.querySelector('a')) {
        event.preventDefault();
        servicesTrigger.focus();
      }
    });
    document.addEventListener('keydown', event => {
      if (event.key === 'Escape' && isMegaOpen) {
        setOpen(false);
        servicesTrigger.focus();
      }
    });
    function dismiss(event) {
      if (isMegaOpen && !servicesTrigger.contains(event.target) && !servicesMegaMenu.contains(event.target)) {
        setOpen(false);
      }
    }
    document.addEventListener('click', dismiss);
    document.addEventListener('focusin', dismiss);
    desktop.addEventListener('change', () => setOpen(false));
  }

  // 4. Mobile Full-Screen Glass Sheet Navigation
  if (mobileToggle && mobileDrawer) {
    function openMobileMenu() {
      if (!mobileDrawer.classList.contains('hidden')) return;
      mobileDrawer.classList.remove('hidden');
      mobileDrawer.classList.add('flex');
      mobileDrawer.setAttribute('aria-hidden', 'false');
      mobileToggle.setAttribute('aria-expanded', 'true');
      document.body.style.overflow = 'hidden';
      requestAnimationFrame(() => mobileClose?.focus());

      if (typeof gsap !== 'undefined' && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        gsap.fromTo(mobileDrawer, { opacity: 0 }, { opacity: 1, duration: 0.35, ease: 'power2.out' });
        const items = mobileDrawer.querySelectorAll('.mobile-nav-item');
        gsap.fromTo(items, 
          { y: 35, opacity: 0 }, 
          { y: 0, opacity: 1, duration: 0.5, stagger: 0.08, ease: 'expo.out', delay: 0.1 }
        );
      } else {
        mobileDrawer.style.opacity = '1';
      }
    }

    function closeMobileMenu(restoreFocus = true) {
      if (mobileDrawer.classList.contains('hidden')) return;
      mobileToggle.setAttribute('aria-expanded', 'false');
      function finishClose() {
        mobileDrawer.classList.remove('flex');
        mobileDrawer.classList.add('hidden');
        mobileDrawer.setAttribute('aria-hidden', 'true');
        mobileDrawer.style.opacity = '';
        document.body.style.overflow = '';
        if (restoreFocus) mobileToggle.focus();
      }
      if (typeof gsap !== 'undefined' && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        gsap.to(mobileDrawer, {
          opacity: 0,
          duration: 0.3,
          ease: 'power2.in',
          onComplete: finishClose
        });
      } else {
        finishClose();
      }
    }

    mobileToggle.addEventListener('click', openMobileMenu);
    if (mobileClose) mobileClose.addEventListener('click', () => closeMobileMenu());

    mobileDrawer.querySelectorAll('a').forEach(link => {
      link.addEventListener('click', () => closeMobileMenu(false));
    });

    mobileDrawer.addEventListener('keydown', function (e) {
      if (e.key !== 'Tab') return;
      const items = [...mobileDrawer.querySelectorAll('a[href], button:not(:disabled)')];
      if (!items.length) return;
      if (e.shiftKey && document.activeElement === items[0]) {
        e.preventDefault();
        items[items.length - 1].focus();
      } else if (!e.shiftKey && document.activeElement === items[items.length - 1]) {
        e.preventDefault();
        items[0].focus();
      }
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !mobileDrawer.classList.contains('hidden')) closeMobileMenu();
    });
  }
});
