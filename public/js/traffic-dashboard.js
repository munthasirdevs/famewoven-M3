(() => {
  const root = document.querySelector('[data-traffic-dashboard]');
  if (!root) return;

  const snapshotUrl = root.dataset.snapshotUrl;
  const refreshButton = root.querySelector('[data-traffic-refresh]');
  const freshnessBadge = root.querySelector('[data-traffic-freshness]');
  const updatedEl = root.querySelector('[data-traffic-updated]');
  const delayEl = root.querySelector('[data-traffic-delay]');
  const staleBanner = root.querySelector('[data-traffic-stale-banner]');

  const REFRESH_INTERVAL_MS = 60000;
  const MANUAL_COOLDOWN_MS = 3000;

  let timerId = null;
  let inFlight = false;
  let lastManualAt = 0;

  function setText(selector, value) {
    const el = root.querySelector(selector);
    if (el && typeof value === 'string' && el.textContent !== value) {
      el.textContent = value;
    }
  }

  function applySnapshot(data) {
    if (!data || data.status !== 'ok' || !data.kpis) {
      markStale();
      return;
    }

    setText('[data-metric="pageviews"]', data.kpis.total_pageviews_display);
    setText('[data-metric="today_pageviews"]', data.kpis.today_pageviews_display);
    setText('[data-metric="uniques"]', data.kpis.unique_visitors_display);
    setText('[data-metric="today_uniques"]', data.kpis.today_uniques_display);
    setText('[data-metric="sessions"]', data.kpis.total_sessions_display);
    setText('[data-metric="avg_views"]', data.kpis.avg_views_display);
    setText('[data-metric="recent_activity"]', data.kpis.recent_activity_display);
    setText('[data-metric="conversions"]', data.kpis.conversions_display);

    if (updatedEl && data.last_updated_display && updatedEl.textContent !== data.last_updated_display) {
      updatedEl.textContent = data.last_updated_display;
    }
    if (delayEl) {
      delayEl.textContent = data.event_delay_seconds === null ? 'Unavailable' : `${data.event_delay_seconds}s`;
    }

    if (freshnessBadge) {
      freshnessBadge.dataset.trafficFreshness = 'live';
      freshnessBadge.textContent = 'Live · 60s refresh';
    }
    if (staleBanner) {
      staleBanner.hidden = true;
    }
  }

  function markStale() {
    if (freshnessBadge) {
      freshnessBadge.dataset.trafficFreshness = 'stale';
      freshnessBadge.textContent = 'Stale';
    }
    if (staleBanner) {
      staleBanner.hidden = false;
    }
  }

  async function refresh(manual = false) {
    if (!snapshotUrl || inFlight || document.visibilityState === 'hidden') return;
    const now = Date.now();
    if (manual && now - lastManualAt < MANUAL_COOLDOWN_MS) return;
    if (manual) lastManualAt = now;

    inFlight = true;
    if (refreshButton) refreshButton.disabled = true;
    const request = new AbortController();
    const timeout = window.setTimeout(() => request.abort(), 10000);

    try {
      const response = await fetch(snapshotUrl, {
        method: 'GET',
        credentials: 'same-origin',
        cache: 'no-store',
        signal: request.signal,
        headers: { Accept: 'application/json' },
      });

      if (!response.ok) {
        markStale();
        return;
      }

      const payload = await response.json();
      applySnapshot(payload);
    } catch {
      markStale();
    } finally {
      window.clearTimeout(timeout);
      inFlight = false;
      if (refreshButton) refreshButton.disabled = false;
    }
  }

  function startTimer() {
    stopTimer();
    if (document.visibilityState === 'visible') {
      timerId = window.setInterval(() => refresh(false), REFRESH_INTERVAL_MS);
    }
  }

  function stopTimer() {
    if (timerId !== null) {
      window.clearInterval(timerId);
      timerId = null;
    }
  }

  refreshButton?.addEventListener('click', () => refresh(true));

  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') {
      stopTimer();
    } else {
      refresh(false);
      startTimer();
    }
  });

  startTimer();
})();
