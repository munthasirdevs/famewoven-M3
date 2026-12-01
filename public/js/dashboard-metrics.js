(() => {
  const dashboard = document.querySelector('[data-dashboard-metrics-url]');
  if (!dashboard) return;

  const portalSession = document.querySelector('[data-portal-session]');
  const refreshButton = dashboard.querySelector('[data-dashboard-refresh-metrics]');
  const refreshNote = dashboard.querySelector('[data-dashboard-refresh-note]');
  const feedback = dashboard.querySelector('[data-dashboard-metrics-status]');
  const cards = new Map(Array.from(dashboard.querySelectorAll('[data-dashboard-card]'), (card) => [
    card.dataset.dashboardCard,
    {
      value: card.querySelector('[data-dashboard-value]'),
      stale: card.querySelector('[data-dashboard-stale]'),
      lastCheck: card.querySelector('[data-dashboard-last-check]'),
      checkedAt: card.querySelector('[data-dashboard-checked-at]'),
    },
  ]));
  const traffic = dashboard.querySelector('[data-dashboard-traffic-recorded]');
  const trafficLabel = traffic?.querySelector('[data-dashboard-traffic-label]');
  const trafficTime = traffic?.querySelector('[data-dashboard-traffic-time]');
  const interval = 60_000;
  const isoTimestamp = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/;
  const numberFormat = new Intl.NumberFormat('en-US');
  const accessChanged = 'Your workspace access could not be confirmed. Reload the dashboard to continue.';
  const sessionEnded = 'Your session ended. Sign in to view dashboard metrics.';

  let stopped = false;
  let timer;
  let inFlight;
  let endpoint;
  let dateFormat;

  function announce(message) {
    if (feedback.textContent !== message) feedback.textContent = message;
  }

  function clearDashboard(message) {
    if (stopped) return;

    stopped = true;
    window.clearTimeout(timer);
    inFlight?.abort();
    for (const section of dashboard.querySelectorAll('[data-dashboard-protected]')) {
      section.replaceChildren();
      section.remove();
    }
    cards.clear();
    refreshNote.hidden = true;
    refreshButton.hidden = true;
    announce(message);
  }

  function staleCard(card) {
    card.stale.hidden = card.lastCheck.hidden;
  }

  function staleDashboard() {
    for (const card of cards.values()) staleCard(card);
    announce('Dashboard metrics could not be refreshed.');
  }

  function sourceTime(value) {
    if (typeof value !== 'string' || !isoTimestamp.test(value)) throw new Error('Invalid metric timestamp');

    const time = Date.parse(value);
    if (!Number.isFinite(time)) throw new Error('Invalid metric timestamp');

    return { value, time };
  }

  function readSnapshot(data) {
    if (!data || data.dashboardMode !== dashboard.dataset.dashboardMode
      || typeof data.userId !== 'string' || data.userId !== portalSession.dataset.userId
      || typeof data.sessionVersion !== 'string' || data.sessionVersion !== portalSession.dataset.sessionVersion
      || !data.cards || typeof data.cards !== 'object' || Array.isArray(data.cards)
      || Object.keys(data.cards).length !== cards.size
      || !Array.from(cards.keys()).every((key) => Object.hasOwn(data.cards, key))) {
      throw new Error('Dashboard scope changed');
    }

    const samples = new Map();
    for (const [key, sample] of Object.entries(data.cards)) {
      if (sample?.value === null && sample.checkedAt === null) {
        samples.set(key, null);
        continue;
      }
      if (!Number.isSafeInteger(sample?.value) || sample.value < 0) {
        throw new Error('Invalid metric value');
      }

      samples.set(key, { value: sample.value, checkedAt: sourceTime(sample.checkedAt) });
    }

    const trafficRecordedAt = data.trafficRecordedAt === null ? null : sourceTime(data.trafficRecordedAt);
    return { samples, trafficRecordedAt };
  }

  function writeTime(element, timestamp) {
    element.dateTime = timestamp.value;
    element.textContent = dateFormat.format(timestamp.time);
  }

  function updateTraffic(timestamp, count) {
    if (!traffic) return;

    traffic.hidden = false;
    trafficTime.hidden = timestamp === null;
    if (timestamp) {
      trafficLabel.textContent = traffic.dataset.timePrefix;
      writeTime(trafficTime, timestamp);
    } else {
      trafficLabel.textContent = count === 0 ? traffic.dataset.emptyCopy : 'Last recorded time unavailable.';
      trafficTime.removeAttribute('datetime');
      trafficTime.textContent = '';
    }
  }

  function applySnapshot(snapshot) {
    let hasFailure = false;

    for (const [key, result] of snapshot.samples) {
      const card = cards.get(key);
      if (result === null) {
        staleCard(card);
        hasFailure = true;
        continue;
      }

      const lastChecked = Date.parse(card.checkedAt.dateTime);
      if (Number.isFinite(lastChecked) && result.checkedAt.time < lastChecked) {
        staleCard(card);
        hasFailure = true;
        continue;
      }

      card.value.textContent = numberFormat.format(result.value);
      card.value.removeAttribute('data-unavailable');
      card.stale.hidden = true;
      card.lastCheck.hidden = false;
      writeTime(card.checkedAt, result.checkedAt);
      if (key === 'traffic-today') updateTraffic(snapshot.trafficRecordedAt, result.value);
    }

    announce(hasFailure ? 'Some dashboard metrics could not be refreshed.' : '');
  }

  function canRefresh() {
    return !stopped && dashboard.isConnected && portalSession?.isConnected;
  }

  function schedule(delay = interval) {
    window.clearTimeout(timer);
    if (canRefresh() && !document.hidden) {
      timer = window.setTimeout(refresh, delay);
    }
  }

  async function refresh() {
    if (!canRefresh() || document.hidden || inFlight) return;

    window.clearTimeout(timer);
    const started = performance.now();
    const request = new AbortController();
    inFlight = request;
    const timeout = window.setTimeout(() => request.abort(), 10_000);
    const current = () => canRefresh() && inFlight === request;

    try {
      let response;
      try {
        response = await fetch(endpoint, {
          method: 'GET',
          mode: 'same-origin',
          credentials: 'same-origin',
          redirect: 'manual',
          cache: 'no-store',
          headers: { Accept: 'application/json' },
          signal: request.signal,
        });
      } catch {
        if (current()) staleDashboard();
        return;
      }

      if (!current()) return;
      if (response.status === 401) {
        clearDashboard(sessionEnded);
        return;
      }
      if (response.type === 'opaqueredirect' || response.url !== endpoint.href
        || (response.status < 500 && response.status !== 429 && !response.ok)) {
        clearDashboard(accessChanged);
        return;
      }
      if (!response.ok) {
        staleDashboard();
        return;
      }

      try {
        if (!/^application\/json(?:\s*;|$)/i.test(response.headers.get('content-type') ?? '')) {
          throw new Error('Unexpected metric response');
        }

        const data = await response.json();
        if (current()) applySnapshot(readSnapshot(data));
      } catch {
        if (current()) clearDashboard(accessChanged);
      }
    } finally {
      window.clearTimeout(timeout);
      inFlight = undefined;
      schedule(Math.max(0, interval - (performance.now() - started)));
    }
  }

  document.addEventListener('portal-session-expired', () => {
    clearDashboard(sessionEnded);
  });

  if (portalSession?.querySelector('[data-session-sign-in]')?.hidden === false) {
    clearDashboard(sessionEnded);
    return;
  }

  try {
    endpoint = new URL(dashboard.dataset.dashboardMetricsUrl, window.location.href);
    if (endpoint.origin !== window.location.origin || !portalSession?.dataset.userId
      || typeof portalSession.dataset.sessionVersion !== 'string') {
      throw new Error('Dashboard scope is unavailable');
    }

    dateFormat = new Intl.DateTimeFormat('en-US', {
      timeZone: dashboard.dataset.dashboardTimezone,
      month: 'short',
      day: 'numeric',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
      hourCycle: 'h23',
      timeZoneName: 'short',
    });
  } catch {
    clearDashboard(accessChanged);
    return;
  }

  refreshNote.textContent = 'Metrics refresh every minute while this page is visible. Recent records update when you reload the dashboard.';
  refreshButton.hidden = false;
  refreshButton.addEventListener('click', () => void refresh());

  document.addEventListener('visibilitychange', () => {
    if (document.hidden) window.clearTimeout(timer);
    else void refresh();
  });
  window.addEventListener('pageshow', (event) => {
    if (event.persisted) void refresh();
  });
  window.addEventListener('offline', () => {
    if (canRefresh()) staleDashboard();
  });
  window.addEventListener('online', () => void refresh());

  schedule();
})();
