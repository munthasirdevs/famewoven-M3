@php
  $analyticsChoice = \App\Support\AnalyticsConsent::choice(request());
  $analyticsBlocked = \App\Support\AnalyticsConsent::signalsBlock(request());
  $analyticsPreferenceUrl = request()->getBaseUrl().route('privacy.analytics-preference', absolute: false);
@endphp

<style>
  #cookie-consent-modal {
    width: min(calc(100% - 2rem), 42rem);
    max-height: calc(100% - 2rem);
    margin: auto;
    overflow: auto;
    color-scheme: dark;
  }

  #cookie-consent-modal::backdrop { background: #080a07d9; }
  #cookie-consent-banner .glass { background: rgba(14, 18, 12, .96); }
  html { scroll-padding-bottom: var(--consent-clearance, 0px); }
  body { padding-bottom: var(--consent-clearance, 0px); }
  #cookie-consent-banner { bottom: max(1rem, env(safe-area-inset-bottom)); }
  #cookie-consent-system[data-inline] #cookie-consent-banner {
    position: static;
    max-width: 36rem;
    margin-inline: auto;
    padding: 6rem 1rem 1rem;
  }
  #cookie-consent-system[data-inline]:has(#cookie-consent-banner:not([hidden])) + main #hero {
    padding-top: 1rem;
    min-height: auto;
  }
  @media (max-height: 500px) {
    #cookie-consent-banner .glass { padding: .75rem; }
    #cookie-consent-banner p { margin: .25rem 0 .5rem; font-size: .75rem; line-height: 1.4; }
  }
  .cookie-feedback:not(:empty) { margin-top: .75rem; }
  #cookie-consent-system :is(button, input):focus-visible { outline: 2px solid #d4f54f; outline-offset: 3px; }
  #cookie-consent-system button:disabled { opacity: .6; cursor: default; }
</style>

<div id="cookie-consent-system">
  <section id="cookie-consent-banner" hidden aria-labelledby="cookie-banner-title"
    class="fixed bottom-4 left-4 right-4 sm:left-auto sm:right-6 sm:bottom-6 max-w-md z-50">
    <div class="glass p-5 rounded-2xl border border-white/10 shadow-2xl bg-[#0E120C]">
      <h2 id="cookie-banner-title" class="font-head text-base font-bold text-white">Optional analytics</h2>
      <p class="text-sm text-[#AAB6A2] leading-relaxed mt-2 mb-4">
        Essential cookies support site security. With your permission, we measure public page visits and saved strategy inquiries and creator applications.
      </p>
      <div class="flex flex-wrap items-center gap-2">
        <button type="button" id="cookie-essential-only" data-analytics-choice="essential"
          class="min-h-[44px] px-3 py-2 rounded-lg bg-white/[0.04] text-[#F2F5EC] border border-white/20 text-sm hover:bg-white/[0.08]">
          Essential only
        </button>
        <button type="button" id="cookie-accept-all" data-analytics-choice="analytics"
          class="min-h-[44px] px-3 py-2 rounded-lg bg-white/[0.04] text-[#F2F5EC] border border-white/20 text-sm hover:bg-white/[0.08]">
          Allow analytics
        </button>
        <button type="button" id="cookie-open-details" aria-haspopup="dialog" aria-controls="cookie-consent-modal"
          class="min-h-[44px] px-2 py-2 text-sm text-[#D4F54F] underline underline-offset-4">
          Cookie preferences
        </button>
      </div>
      <p id="cookie-banner-feedback" class="cookie-feedback text-sm text-[#FFB4AB]" role="alert"></p>
    </div>
  </section>

  <dialog id="cookie-consent-modal" aria-labelledby="cookie-preferences-title"
    class="p-5 sm:p-7 rounded-2xl border border-white/20 bg-[#0E120C] text-[#F2F5EC]">
    <header class="mb-5 flex items-start justify-between gap-3">
      <h2 id="cookie-preferences-title" class="font-head text-xl font-bold">Cookie preferences</h2>
      <button type="button" id="cookie-modal-close" aria-label="Close cookie preferences"
        class="min-w-[44px] min-h-[44px] rounded-lg border border-white/20 text-xl hover:bg-white/[0.08]">×</button>
    </header>

    <dl class="space-y-4 text-sm">
      <div>
        <dt class="font-semibold">Essential cookies</dt>
        <dd class="mt-1 text-[#AAB6A2]">These support account sessions, help protect forms, and remember your analytics choice.</dd>
      </div>
      <div>
        <dt class="font-semibold">Optional analytics</dt>
        <dd id="cookie-analytics-purpose" class="mt-1 text-[#AAB6A2]">
          Famewoven uses first-party analytics only with your permission. We count successful visits to public pages and strategy inquiries or creator applications after they are saved.
          @if(config('performance.rum_sample_rate') > 0)
            We also sample public page speed and browser-reported connection categories to see where the site is slow. These samples are recorded without a visitor or account identifier.
          @endif
        </dd>
        <dd class="mt-2 text-[#AAB6A2]">
          Records include event identifiers and types, event and receipt times, the public page path, traffic source and referring site, broad device and browser details, masked IP addresses, site-specific analytics identifiers, and the opt-in policy version.
        </dd>
        <dd class="mt-2 text-[#AAB6A2]">
          New analytics records exclude form contents, account IDs, private paths, query strings, full IP addresses, and raw user-agent strings.
        </dd>
      </div>
    </dl>

    <label for="cookie-toggle-analytics" class="mt-5 flex min-h-[44px] items-center gap-3 text-sm font-semibold">
      <input type="checkbox" id="cookie-toggle-analytics" class="w-5 h-5 accent-[#D4F54F]"
        aria-describedby="cookie-analytics-purpose{{ $analyticsBlocked ? ' cookie-analytics-blocked' : '' }}" @disabled($analyticsBlocked)>
      Allow optional analytics
    </label>
    @if ($analyticsBlocked)
      <p id="cookie-analytics-blocked" class="mt-2 text-sm text-[#AAB6A2]">
        Your browser’s Do Not Track or Global Privacy Control setting keeps analytics off.
      </p>
    @endif
    <p id="cookie-policy-meta" class="mt-2 text-xs font-mono text-[#9AA391]">
      Policy version {{ \App\Support\AnalyticsConsent::policyVersion() }} · Current status:
      <span id="cookie-current-status">
        @if ($analyticsBlocked)
          Essential only (browser privacy signal active)
        @elseif ($analyticsChoice === 'analytics')
          Optional analytics allowed
        @elseif ($analyticsChoice === 'essential')
          Essential only
        @else
          Not yet selected (optional analytics disabled)
        @endif
      </span>
    </p>

    <div class="mt-5 flex flex-wrap gap-2">
      <button type="button" id="cookie-modal-essential" data-analytics-choice="essential"
        class="min-h-[44px] px-3 py-2 rounded-lg bg-white/[0.04] text-[#F2F5EC] border border-white/20 text-sm hover:bg-white/[0.08]">
        Essential only
      </button>
      <button type="button" id="cookie-modal-save" data-analytics-choice="selection"
        class="min-h-[44px] px-3 py-2 rounded-lg bg-white/[0.04] text-[#F2F5EC] border border-white/20 text-sm hover:bg-white/[0.08]">
        Save preferences
      </button>
      <a href="{{ request()->getBaseUrl().route('privacy.analytics-data', absolute: false) }}"
        class="inline-flex items-center min-h-[44px] px-3 py-2 rounded-lg bg-white/[0.04] text-[#AAB6A2] border border-white/10 text-xs font-mono hover:text-white">
        View my analytics data
      </a>
      <button type="button" id="cookie-modal-erase"
        class="min-h-[44px] px-3 py-2 rounded-lg bg-white/[0.04] text-[#FFB4AB] border border-white/10 text-xs font-mono hover:bg-white/[0.08]">
        Erase my analytics data
      </button>
    </div>
    <p id="cookie-modal-feedback" class="cookie-feedback text-sm text-[#FFB4AB]" role="alert"></p>
  </dialog>
</div>

<script>
  (() => {
    const endpoint = @js($analyticsPreferenceUrl);
    const eraseEndpoint = @js(request()->getBaseUrl().route('privacy.analytics-delete', absolute: false));
    const csrfToken = @js(csrf_token());
    const analyticsBlocked = @js($analyticsBlocked);
    let confirmedChoice = @js($analyticsChoice);
    let saving = false;
    let opener = null;

    const consent = document.getElementById('cookie-consent-system');
    const banner = document.getElementById('cookie-consent-banner');
    const modal = document.getElementById('cookie-consent-modal');
    const bannerFeedback = document.getElementById('cookie-banner-feedback');
    const modalFeedback = document.getElementById('cookie-modal-feedback');
    const analyticsToggle = document.getElementById('cookie-toggle-analytics');
    const modalClose = document.getElementById('cookie-modal-close');
    const bannerDetails = document.getElementById('cookie-open-details');
    const footerPageLink = document.getElementById('cookie-page-link');
    const modalErase = document.getElementById('cookie-modal-erase');
    const decisionButtons = consent.querySelectorAll('[data-analytics-choice]');
    const pageSave = document.getElementById('cookie-page-save');
    const pageErase = document.getElementById('cookie-page-erase');
    const pageFeedback = document.getElementById('cookie-page-feedback');
    const pageStatus = document.getElementById('cookie-page-status');
    const pageChoices = document.querySelectorAll('input[name="cookie-page-choice"]');

    function setStatus(text) {
      const modalStatus = document.getElementById('cookie-current-status');
      if (modalStatus) modalStatus.textContent = text;
      if (pageStatus) pageStatus.textContent = text;
    }

    function setPageChoice(choice) {
      pageChoices.forEach((input) => { input.checked = input.value === choice; });
    }

    function updateControls() {
      decisionButtons.forEach((button) => {
        button.disabled = saving || (analyticsBlocked && button.dataset.analyticsChoice === 'analytics');
      });
      analyticsToggle.disabled = saving || analyticsBlocked;
      modalClose.disabled = saving;
      if (pageSave) pageSave.disabled = saving;
      if (pageErase) pageErase.disabled = saving;
    }

    function openPreferences(trigger) {
      if (modal.open) return;

      opener = trigger;
      modalFeedback.textContent = '';
      analyticsToggle.checked = !analyticsBlocked && confirmedChoice === 'analytics';
      modal.showModal();
    }

    function getCsrfHeaders() {
      const headers = {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken,
      };
      const xsrf = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
      if (xsrf) {
        try { headers['X-XSRF-TOKEN'] = decodeURIComponent(xsrf[1]); } catch {}
      }
      return headers;
    }

    async function saveChoice(choice, feedback = modal.open ? modalFeedback : bannerFeedback) {
      if (saving || (analyticsBlocked && choice === 'analytics')) return;

      saving = true;
      updateControls();

      feedback.textContent = '';
      if (feedback === pageFeedback) feedback.dataset.state = '';
      const request = new AbortController();
      const timeout = window.setTimeout(() => request.abort(), 10000);

      try {
        const response = await fetch(endpoint, {
          method: 'POST',
          mode: 'same-origin',
          credentials: 'same-origin',
          signal: request.signal,
          headers: {
            ...getCsrfHeaders(),
            'Content-Type': 'application/json',
          },
          body: JSON.stringify({ choice }),
        });

        const result = await response.json().catch(() => ({}));
        if (response.status === 419) {
          throw new Error('Your session expired. Refresh the page and save your preference again.');
        }
        if (!response.ok) {
          throw new Error(result.message || 'Your choice could not be saved. Please try again.');
        }
        if (result.choice !== 'analytics' && result.choice !== 'essential') {
          throw new Error('Preference response is invalid');
        }

        confirmedChoice = result.choice;
        analyticsToggle.checked = result.choice === 'analytics';
        setStatus(result.audit_recorded === false
          ? 'Essential only saved in this browser; consent history unavailable'
          : (result.choice === 'analytics' ? 'Optional analytics allowed' : 'Essential only'));
        setPageChoice(result.choice);
        banner.hidden = true;
        if (result.audit_recorded === false) {
          feedback.textContent = result.message;
          if (feedback === pageFeedback) feedback.dataset.state = 'warning';
        } else {
          if (modal.open) modal.close();
          if (feedback === pageFeedback) feedback.textContent = 'Your preferences have been saved.';
        }
      } catch (error) {
        feedback.textContent = error instanceof Error ? error.message : 'Your choice could not be saved. Please try again.';
        if (feedback === pageFeedback) feedback.dataset.state = 'error';
      } finally {
        window.clearTimeout(timeout);
        saving = false;
        updateControls();
      }
    }

    decisionButtons.forEach((button) => {
      button.addEventListener('click', () => {
        const action = button.dataset.analyticsChoice;
        const choice = action === 'selection' ? (analyticsToggle.checked ? 'analytics' : 'essential') : action;
        saveChoice(choice);
      });
    });

    bannerDetails.addEventListener('click', () => openPreferences(bannerDetails));
    pageSave?.addEventListener('click', () => {
      const selected = document.querySelector('input[name="cookie-page-choice"]:checked');
      if (selected && pageFeedback) saveChoice(selected.value, pageFeedback);
    });

    async function eraseAnalytics(feedback) {
      if (saving) return;
      saving = true;
      updateControls();
      feedback.textContent = '';
      if (feedback === pageFeedback) feedback.dataset.state = '';
      try {
        const res = await fetch(eraseEndpoint, {
          method: 'POST',
          mode: 'same-origin',
          credentials: 'same-origin',
          headers: getCsrfHeaders(),
        });
        if (!res.ok) throw new Error('Erase request failed');
        const payload = await res.json();
        confirmedChoice = 'essential';
        analyticsToggle.checked = false;
        setPageChoice('essential');
        setStatus('Essential only (erased)');
        banner.hidden = true;
        feedback.textContent = payload.message || 'Analytics data erased.';
      } catch {
        feedback.textContent = 'Your erasure request could not be completed. Try again.';
        if (feedback === pageFeedback) feedback.dataset.state = 'error';
      } finally {
        saving = false;
        updateControls();
      }
    }

    modalErase?.addEventListener('click', () => eraseAnalytics(modalFeedback));
    pageErase?.addEventListener('click', () => {
      if (pageFeedback) eraseAnalytics(pageFeedback);
    });
    modalClose.addEventListener('click', () => modal.close());
    modal.addEventListener('cancel', (event) => {
      if (saving) event.preventDefault();
    });
    modal.addEventListener('close', () => {
      const target = opener === bannerDetails && banner.hidden ? footerPageLink : opener;
      target?.focus({ preventScroll: true });
      opener = null;
    });

    updateControls();
    banner.hidden = pageSave !== null || pageErase !== null || confirmedChoice !== null || analyticsBlocked;
    if (banner.hidden) return;

    // On small screens place consent in the page flow so it never covers the actions.
    const main = document.querySelector('main');
    const compact = window.matchMedia('(max-width: 85rem), (max-height: 700px)');
    const root = document.documentElement;
    function positionBanner() {
      if (banner.hidden) {
        root.style.removeProperty('--consent-clearance');
        return;
      }
      const inline = compact.matches || banner.firstElementChild.offsetHeight > window.innerHeight * 0.45;
      consent.toggleAttribute('data-inline', inline);
      if (inline && main && consent.nextElementSibling !== main) main.before(consent);
      const clearance = inline ? 0 : window.innerHeight - banner.getBoundingClientRect().top + 12;
      root.style.setProperty('--consent-clearance', clearance + 'px');
    }
    positionBanner();
    window.addEventListener('resize', positionBanner);
    if (window.ResizeObserver) new ResizeObserver(positionBanner).observe(banner);
    new MutationObserver(positionBanner).observe(banner, { attributes: true, attributeFilter: ['hidden'] });
    document.addEventListener('focusin', event => {
      if (banner.hidden || consent.contains(event.target) || consent.hasAttribute('data-inline')) return;
      const target = event.target.getBoundingClientRect();
      const panel = banner.getBoundingClientRect();
      if (target.right > panel.left && target.bottom > panel.top) {
        event.target.scrollIntoView({ block: 'center', behavior: 'instant' });
      }
    });
  })();
</script>
