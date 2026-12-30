(() => {
  const dashboard = document.querySelector('[data-dashboard-metrics-url]');
  if (!dashboard) return;

  const portalSession = document.querySelector('[data-portal-session]');
  const refreshButton = dashboard.querySelector('[data-dashboard-refresh-metrics]');
  const reloadLink = dashboard.querySelector('[data-dashboard-refresh]');
  const signInLink = dashboard.querySelector('[data-dashboard-sign-in]');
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
  const interval = 30_000;
  const isoTimestamp = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/;
  const numberFormat = new Intl.NumberFormat('en-US');
  const accessChanged = 'Your workspace access could not be confirmed. Reload the dashboard to continue.';
  const permissionDenied = 'You do not have permission to view dashboard metrics. Contact your workspace administrator if you need access.';
  const sessionEnded = 'Your session ended. Sign in to view dashboard metrics.';
  const offlineMessage = 'You are offline. Reconnect, then select Refresh metrics.';

  let stopped = false;
  let manualPending = false;
  let timer;
  let inFlight;
  let endpoint;
  let dateFormat;

  function announce(message) {
    if (feedback.textContent !== message) feedback.textContent = message;
  }

  function setManualPending(pending) {
    manualPending = pending;
    refreshButton.setAttribute('aria-busy', String(pending));
    refreshButton.setAttribute('aria-disabled', String(pending));
  }

  function clearDashboard(message, { signIn = false } = {}) {
    if (stopped) return;

    stopped = true;
    window.clearTimeout(timer);
    inFlight?.abort();
    const protectedSections = Array.from(dashboard.querySelectorAll('[data-dashboard-protected]'));
    const focused = document.activeElement;
    const focusWasRemoved = focused === refreshButton || (signIn && focused === reloadLink)
      || protectedSections.some((section) => section.contains(focused));
    for (const section of protectedSections) {
      section.replaceChildren();
      section.remove();
    }
    cards.clear();
    setManualPending(false);
    refreshNote.hidden = true;
    refreshButton.hidden = true;
    reloadLink.hidden = signIn;
    signInLink.hidden = !signIn;
    announce(message);
    if (focusWasRemoved && !portalSession?.open) feedback.focus({ preventScroll: true });
  }

  function staleCard(card) {
    card.stale.hidden = card.lastCheck.hidden;
  }

  function staleDashboard(message) {
    for (const card of cards.values()) staleCard(card);
    announce(message);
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
    return {
      samples,
      trafficRecordedAt,
      sparklines: data.sparklines && typeof data.sparklines === 'object' ? data.sparklines : null,
      activityChart: data.activityChart && typeof data.activityChart === 'object' ? data.activityChart : null,
    };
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

      const spark = snapshot.sparklines?.[key];
      if (spark && typeof spark.path === 'string') {
        const cardEl = dashboard.querySelector(`[data-dashboard-card="${key}"]`);
        const pathEl = cardEl?.querySelector('[data-dashboard-spark-path]');
        if (pathEl) {
          pathEl.setAttribute('d', spark.path);
          if (Array.isArray(spark.values)) pathEl.ownerSVGElement.dataset.sparkValues = JSON.stringify(spark.values);
        }
        const totalEl = cardEl?.querySelector('[data-dashboard-spark-7d]');
        if (totalEl && Number.isFinite(spark.total7d)) {
          totalEl.textContent = `7d: ${numberFormat.format(spark.total7d)}`;
        }
      }
    }

    if (snapshot.activityChart) {
      const ac = snapshot.activityChart;
      const setPath = (sel, val) => {
        const el = dashboard.querySelector(sel);
        if (el && typeof val === 'string') el.setAttribute('d', val);
      };
      setPath('[data-activity-pipeline-line]', ac.pipelineLine);
      setPath('[data-activity-pipeline-area]', ac.pipelineArea);
      setPath('[data-activity-traffic-line]', ac.trafficLine);
      setPath('[data-activity-traffic-area]', ac.trafficArea);
      dashboard.querySelectorAll('[data-activity-point]').forEach((group, i) => {
        const p = ac.pipelinePoints?.[i];
        const t = ac.trafficPoints?.[i];
        if (!p || !t) return;
        Object.assign(group.dataset, {
          label:p.label, pipeline:p.val, traffic:t.val, creators:p.creators ?? 0, inquiries:p.inquiries ?? 0,
        });
        group.querySelectorAll('circle').forEach((circle, index) => {
          const point = index ? t : p;
          circle.setAttribute('cx', point.x);
          circle.setAttribute('cy', point.y);
        });
      });
      dashboard.querySelectorAll('[data-series] text[text-anchor="end"]').forEach((tick, i) => {
        if (ac.yTicks?.[i]) tick.textContent = ac.yTicks[i].label;
      });
      dashboard.dispatchEvent(new Event('chartrefresh', {bubbles:true}));
    }

    if (hasFailure) {
      announce('Some dashboard metrics are temporarily unavailable. Select Refresh metrics to try again.');
    } else {
      announce(manualPending ? 'Metrics refreshed.' : '');
    }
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
        if (current()) {
          staleDashboard(navigator.onLine
            ? 'Could not reach the dashboard. Select Refresh metrics to try again.'
            : offlineMessage);
        }
        return;
      }

      if (!current()) return;
      if (response.type === 'opaqueredirect' || response.url !== endpoint.href) {
        clearDashboard(accessChanged);
        return;
      }
      if (response.status === 401) {
        clearDashboard(sessionEnded, { signIn: true });
        return;
      }
      if (response.status === 403) {
        clearDashboard(permissionDenied);
        return;
      }
      if (!response.ok && response.status < 500 && response.status !== 429) {
        clearDashboard(accessChanged);
        return;
      }
      if (!response.ok) {
        staleDashboard('Dashboard metrics are temporarily unavailable. Select Refresh metrics to try again.');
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
      if (manualPending) setManualPending(false);
      schedule(Math.max(0, interval - (performance.now() - started)));
    }
  }

  document.addEventListener('portal-session-expired', () => {
    clearDashboard(sessionEnded, { signIn: true });
  });

  if (portalSession?.querySelector('[data-session-sign-in]')?.hidden === false) {
    clearDashboard(sessionEnded, { signIn: true });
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
  refreshButton.addEventListener('click', () => {
    if (!canRefresh() || document.hidden || manualPending) return;
    setManualPending(true);
    announce('Refreshing metrics…');
    void refresh();
  });

  document.addEventListener('visibilitychange', () => {
    if (document.hidden) window.clearTimeout(timer);
    else void refresh();
  });
  window.addEventListener('pageshow', (event) => {
    if (event.persisted) void refresh();
  });
  window.addEventListener('offline', () => {
    if (canRefresh()) staleDashboard(offlineMessage);
  });
  window.addEventListener('online', () => void refresh());

  schedule();
})();
