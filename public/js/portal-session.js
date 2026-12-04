const portalSessionDialog = document.querySelector('[data-portal-session]');

if (portalSessionDialog && typeof portalSessionDialog.showModal === 'function') {
  const settings = portalSessionDialog.dataset;
  const title = portalSessionDialog.querySelector('[data-session-title]');
  const explanation = portalSessionDialog.querySelector('[data-session-explanation]');
  const feedback = portalSessionDialog.querySelector('[data-session-feedback]');
  const stay = portalSessionDialog.querySelector('[data-session-stay]');
  const dismiss = portalSessionDialog.querySelector('[data-session-dismiss]');
  const signIn = portalSessionDialog.querySelector('[data-session-sign-in]');
  const reload = portalSessionDialog.querySelector('[data-session-reload]');
  const warningPeriod = 60_000;
  const activityInterval = 60_000;

  let phase = 'active';
  let csrfToken = settings.csrf;
  let expiresAt = null;
  let absoluteExpiry = null;
  let localDeadline = Infinity;
  let dismissedExpiry = null;
  let lastActivityRequest = -Infinity;
  let activityReady = false;
  let requestInFlight = null;
  let deadlineTimer;
  let previousFocus;
  let privateContentRemoved = false;

  function sameOriginUrl(value) {
    if (typeof value !== 'string' || !value) return null;

    try {
      const url = new URL(value, window.location.href);
      return url.origin === window.location.origin ? url : null;
    } catch {
      return null;
    }
  }

  function closeDialog() {
    if (portalSessionDialog.open) {
      portalSessionDialog.close();
      previousFocus?.focus({ preventScroll: true });
      previousFocus = null;
    }
  }

  function render(nextPhase) {
    const changed = nextPhase !== phase;
    phase = nextPhase;

    if (phase === 'active') {
      closeDialog();
      return;
    }

    const warning = phase === 'warning';
    const absoluteLimit = warning && expiresAt === absoluteExpiry;
    stay.hidden = !warning || absoluteLimit;
    dismiss.hidden = !warning;
    signIn.hidden = phase !== 'expired';
    reload.hidden = phase !== 'changed' && phase !== 'reopen';

    if (warning) {
      title.textContent = 'Your session is about to expire';
      explanation.textContent = absoluteLimit
        ? 'This session is nearing its time limit. Sign in again after it ends to continue.'
        : 'Stay signed in or finish your changes before the session ends.';
    } else if (phase === 'expired') {
      title.textContent = 'Your session has expired';
      explanation.textContent = privateContentRemoved
        ? 'Sign in as the same account in a new tab, then reload this page to continue from your saved work.'
        : 'Sign in as the same account in a new tab, then return here. Your unsent changes stay in this tab.';
    } else if (phase === 'reopen') {
      title.textContent = 'You are signed in';
      explanation.textContent = 'Reload this page to continue from your saved work.';
    } else {
      title.textContent = 'Your workspace access changed';
      explanation.textContent = 'Reload to open the workspace with your current access.';
    }

    if (!portalSessionDialog.open) {
      previousFocus = document.activeElement;
      portalSessionDialog.showModal();
    }

    if (changed) feedback.textContent = '';
    if (changed || !portalSessionDialog.contains(document.activeElement)) {
      const primary = warning ? (stay.hidden ? dismiss : stay) : (phase === 'expired' ? signIn : reload);
      primary.focus({ preventScroll: true });
    }
  }

  function markExpired() {
    if (phase !== 'expired') {
      const privateContent = document.querySelectorAll('[data-portal-session-private]');
      privateContentRemoved ||= privateContent.length > 0;
      document.dispatchEvent(new Event('portal-session-expired'));
      for (const content of privateContent) content.remove();
      for (const input of document.querySelectorAll('input[type="password"], input[autocomplete="current-password"], input[autocomplete="new-password"], input[autocomplete="one-time-code"]')) {
        input.value = '';
      }
    }
    activityReady = false;
    window.clearTimeout(deadlineTimer);
    render('expired');
  }

  function updateDeadline() {
    window.clearTimeout(deadlineTimer);
    const remaining = localDeadline - performance.now();

    if (remaining <= 0) {
      markExpired();
      void synchronize();
      return;
    }

    if (remaining <= warningPeriod && dismissedExpiry !== expiresAt) {
      render('warning');
    } else {
      render('active');
    }

    const nextBoundary = remaining > warningPeriod ? remaining - warningPeriod : remaining;
    deadlineTimer = window.setTimeout(updateDeadline, Math.min(2_147_483_647, Math.max(1, nextBoundary)));
  }

  function replaceCsrfToken(nextToken) {
    if (nextToken === csrfToken) return;

    csrfToken = nextToken;
    document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', csrfToken);
    for (const input of document.querySelectorAll('form input[type="hidden"][name="_token"]')) {
      if (input.form && sameOriginUrl(input.form.action)) input.value = csrfToken;
    }
  }

  function discardPreviousPage() {
    if (phase !== 'expired') document.dispatchEvent(new Event('portal-session-expired'));
    closeDialog();
    activityReady = false;
    csrfToken = null;
    window.clearTimeout(deadlineTimer);
    window.clearInterval(statusTimer);
    const styles = document.getElementById('portal-session-styles');
    document.body.replaceChildren(...(styles ? [styles, portalSessionDialog] : [portalSessionDialog]));
    render('changed');
  }

  function applySession(data, requestStartedAt) {
    if (data.user_id == null || typeof data.session_version !== 'string'
      || !Number.isSafeInteger(data.expires_at) || !Number.isSafeInteger(data.server_time)
      || typeof data.csrf_token !== 'string' || !data.csrf_token) {
      throw new Error('Incomplete session status.');
    }

    if (String(data.user_id) !== settings.userId
      || data.session_version !== settings.sessionVersion) {
      discardPreviousPage();
      return;
    }

    if (privateContentRemoved) {
      activityReady = false;
      window.clearTimeout(deadlineTimer);
      window.clearInterval(statusTimer);
      render('reopen');
      return;
    }

    expiresAt = data.expires_at;
    absoluteExpiry = data.absolute_expires_at;
    localDeadline = requestStartedAt + Math.max(0, expiresAt - data.server_time) * 1_000;
    activityReady = true;
    replaceCsrfToken(data.csrf_token);
    feedback.textContent = '';
    updateDeadline();
  }

  async function fetchSession(activity) {
    const signal = typeof AbortSignal.timeout === 'function' ? AbortSignal.timeout(10_000) : undefined;
    let requestStartedAt = performance.now();
    let response = await fetch(activity ? settings.activityUrl : settings.statusUrl, {
      method: activity ? 'POST' : 'GET',
      headers: activity
        ? { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken }
        : { Accept: 'application/json' },
      credentials: 'same-origin',
      cache: 'no-store',
      signal,
    });

    if (activity && response.status === 419) {
      requestStartedAt = performance.now();
      response = await fetch(settings.statusUrl, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
        cache: 'no-store',
        signal,
      });
    }

    if (response.status === 401) {
      if (!settings.signInUrl) {
        const data = await response.json();
        const nextSignIn = sameOriginUrl(data.sign_in);
        if (nextSignIn) signIn.href = nextSignIn.href;
      }
      markExpired();
      return;
    }

    if (!response.ok) throw new Error('Session status unavailable.');
    applySession(await response.json(), requestStartedAt);
  }

  function synchronize(activity = false) {
    if (phase === 'changed' || phase === 'reopen') return;
    if (requestInFlight) return requestInFlight;

    if (activity) lastActivityRequest = performance.now();
    requestInFlight = fetchSession(activity)
      .catch(() => {
        activityReady = false;
        if (portalSessionDialog.open) {
          feedback.textContent = 'Could not check your session. Try again shortly.';
        }
      })
      .finally(() => {
        requestInFlight = null;
      });
    return requestInFlight;
  }

  function dismissWarning() {
    if (phase !== 'warning') return;
    dismissedExpiry = expiresAt;
    closeDialog();
  }

  stay.addEventListener('click', async () => {
    stay.disabled = true;
    try {
      if (requestInFlight) await requestInFlight;
      if (!activityReady) await synchronize();
      if (phase === 'warning' && activityReady && expiresAt !== absoluteExpiry) {
        await synchronize(true);
      }
    } finally {
      stay.disabled = false;
      if (portalSessionDialog.open && phase === 'warning' && !stay.hidden) stay.focus();
    }
  });

  dismiss.addEventListener('click', dismissWarning);
  reload.addEventListener('click', () => window.location.reload());

  portalSessionDialog.addEventListener('cancel', (event) => {
    event.preventDefault();
    dismissWarning();
  });

  function recordInteraction(event) {
    if (!event.isTrusted || event.repeat || document.hidden || requestInFlight || !activityReady
      || phase !== 'active' || localDeadline - performance.now() <= warningPeriod
      || performance.now() - lastActivityRequest < activityInterval) return;

    void synchronize(true);
  }

  document.addEventListener('pointerdown', recordInteraction, { passive: true });
  document.addEventListener('keydown', recordInteraction);
  window.addEventListener('focus', () => void synchronize());
  window.addEventListener('pageshow', () => void synchronize());
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) void synchronize();
  });

  const statusTimer = window.setInterval(() => {
    if (!document.hidden) void synchronize();
  }, 60_000);

  void synchronize();
}
