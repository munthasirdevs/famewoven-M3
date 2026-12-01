(() => {
  const config = document.currentScript;
  const panel = document.querySelector('[data-work-project-presence]');
  const contactsList = panel?.querySelector('[data-work-presence-contacts]');
  const message = panel?.querySelector('[data-work-presence-message]');
  const interval = Number(config?.dataset.heartbeatSeconds) * 1000;
  const labels = {
    active_recently: 'Active recently',
    away: 'Away',
    offline: 'Offline',
    unknown: 'Unknown',
  };
  const manualLabels = ['Available', 'Busy', 'Away'];

  function sameOriginUrl(value) {
    if (!value) return null;
    try {
      const url = new URL(value, window.location.href);
      return url.origin === window.location.origin ? url.href : null;
    } catch {
      return null;
    }
  }

  const heartbeatUrl = sameOriginUrl(config?.dataset.heartbeatUrl);
  const contactsUrl = sameOriginUrl(panel?.dataset.presenceUrl);
  if (!heartbeatUrl || !Number.isSafeInteger(interval) || interval < 5000 || interval > 2147483647) return;

  let timer = null;
  let request = null;
  let interacted = false;
  let stopped = false;
  let resumeAfterRequest = false;
  let renderedContacts = '';

  function status(text) {
    if (!message || !contactsList) return;
    contactsList.replaceChildren();
    contactsList.hidden = true;
    if (message.textContent !== text) message.textContent = text;
    message.hidden = false;
    renderedContacts = '';
  }

  function showContacts(contacts) {
    if (!Array.isArray(contacts) || contacts.some((contact) => !contact
      || !Number.isSafeInteger(contact.id) || contact.id < 1
      || typeof contact.name !== 'string' || !contact.name.trim()
      || !Object.hasOwn(labels, contact.state))) {
      status('Unknown');
      return;
    }
    if (contacts.length === 0) {
      status('No project contacts to show.');
      return;
    }
    const snapshot = JSON.stringify(contacts);
    if (snapshot === renderedContacts || !contactsList || !message) return;

    const rows = contacts.map((contact) => {
      const row = document.createElement('li');
      const name = document.createElement('span');
      const statuses = document.createElement('div');
      const state = document.createElement('p');
      row.className = 'work-row';
      row.dataset.workPresenceContact = '';
      name.className = 'work-text';
      name.textContent = contact.name;
      state.dataset.workPresenceState = '';
      state.textContent = labels[contact.state];
      statuses.append(state);
      if (manualLabels.includes(contact.availability)) {
        const manualStatus = document.createElement('p');
        manualStatus.className = 'work-muted';
        manualStatus.dataset.workPresenceManual = '';
        manualStatus.textContent = 'Self-reported availability ' + contact.availability;
        statuses.append(manualStatus);
      }
      row.append(name, statuses);
      return row;
    });
    contactsList.replaceChildren(...rows);
    contactsList.hidden = false;
    message.hidden = true;
    renderedContacts = snapshot;
  }

  async function poll() {
    if (document.hidden || stopped || request !== null) return;

    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!token) {
      status('Unknown');
      return;
    }

    const controller = new AbortController();
    request = controller;
    const reportedInteraction = interacted;
    interacted = false;
    let accepted = false;
    const timeout = window.setTimeout(() => controller.abort(), 18000);
    const options = {
      credentials: 'same-origin', mode: 'same-origin', redirect: 'error', cache: 'no-store', signal: controller.signal,
    };
    try {
      const response = await fetch(heartbeatUrl, {
        ...options,
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
        body: JSON.stringify({ interacted: reportedInteraction }),
      });
      accepted = response.ok && (await response.json())?.accepted === true;
      if (!accepted) {
        status('Unknown');
        return;
      }
      if (!contactsUrl || document.hidden || stopped || controller.signal.aborted) return;

      const projectResponse = await fetch(contactsUrl, { ...options, headers: { Accept: 'application/json' } });
      const project = projectResponse.ok ? await projectResponse.json() : null;
      if (!document.hidden && !stopped && !controller.signal.aborted) showContacts(project?.contacts);
    } catch {
      if (!document.hidden && !stopped) status('Unknown');
    } finally {
      window.clearTimeout(timeout);
      if (!accepted && reportedInteraction && !stopped) interacted = true;
      request = null;
      if (resumeAfterRequest) {
        resumeAfterRequest = false;
        void poll();
      }
    }
  }

  function pause() {
    window.clearInterval(timer);
    timer = null;
    resumeAfterRequest = false;
    request?.abort();
  }

  function syncVisibility() {
    if (document.hidden || stopped) {
      pause();
      status('Unknown');
      return;
    }
    if (timer !== null) return;
    timer = window.setInterval(() => void poll(), interval);
    if (request === null) void poll();
    else resumeAfterRequest = true;
  }

  function noticeInteraction(event) {
    if (event.isTrusted && !document.hidden && !stopped) interacted = true;
  }

  ['click', 'focusin', 'submit'].forEach((type) => document.addEventListener(type, noticeInteraction, true));
  document.addEventListener('visibilitychange', syncVisibility);
  window.addEventListener('pagehide', () => {
    pause();
    status('Unknown');
  });
  window.addEventListener('pageshow', syncVisibility);
  document.addEventListener('portal-session-expired', () => {
    stopped = true;
    interacted = false;
    syncVisibility();
  });
  syncVisibility();
})();
