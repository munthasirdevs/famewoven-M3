(() => {
  const form = document.getElementById('cookie-preferences');
  if (!form) return;

  const choices = form.elements['cookie-page-choice'];
  const fieldset = form.querySelector('fieldset');
  const save = document.getElementById('cookie-page-save');
  const erase = document.getElementById('cookie-page-erase');
  const feedback = document.getElementById('cookie-page-feedback');
  const eraseFeedback = document.getElementById('cookie-erase-feedback');
  const status = document.getElementById('cookie-page-status');
  const signalNote = document.getElementById('cookie-privacy-signal');
  const analytics = form.querySelector('[value="analytics"]');

  function busy(active) {
    fieldset.disabled = save.disabled = erase.disabled = active;
    form.setAttribute('aria-busy', String(active));
  }

  function message(target, text, state = '') {
    target.dataset.state = state;
    target.textContent = text;
  }

  async function request(url, options = {}) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 10000);
    try {
      const response = await fetch(url, {
        ...options, credentials: 'same-origin', mode: 'same-origin', cache: 'no-store',
        signal: controller.signal,
        headers: { Accept: 'application/json', ...options.headers },
      });
      if (!response.ok) throw new Error(String(response.status));
      return await response.json();
    } finally {
      clearTimeout(timer);
    }
  }

  // The preference cookie is HttpOnly. A new request verifies what this browser kept.
  async function readChoice(updateDisplay = true) {
    const result = await request(form.action);
    if (![null, 'analytics', 'essential'].includes(result.choice) || typeof result.blocked !== 'boolean') {
      throw new Error('Invalid preference');
    }
    if (typeof result.csrf_token === 'string' && result.csrf_token) {
      form.elements._token.value = result.csrf_token;
    }
    if (!updateDisplay) return result;
    analytics.disabled = result.blocked;
    signalNote.hidden = !result.blocked;
    choices.value = result.blocked ? 'essential' : result.choice || 'essential';
    status.textContent = choices.value === 'analytics' ? 'Optional analytics allowed'
      : result.blocked || result.choice ? 'Essential only' : 'No choice saved. Analytics is off.';
    return result;
  }

  async function post(url, choice, retry = true) {
    // Other Laravel apps on localhost can overwrite the shared XSRF-TOKEN cookie.
    const token = form.elements._token.value;
    try {
      return await request(url, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': token, 'Content-Type': 'application/json' },
        body: JSON.stringify({ choice }),
      });
    } catch (error) {
      if (error.message !== '419' || !retry) throw error;
      const refreshed = await readChoice(false);
      if (!refreshed.csrf_token || refreshed.csrf_token === token) throw error;
      return post(url, choice, false);
    }
  }

  async function update(erasing) {
    if (save.disabled) return;
    const choice = erasing ? 'essential' : choices.value;
    const target = erasing ? eraseFeedback : feedback;
    message(erasing ? feedback : eraseFeedback, '');
    message(target, erasing ? 'Erasing data…' : 'Saving preferences…');
    busy(true);
    try {
      const result = await post(erasing ? form.dataset.erase : form.action, choice);
      if (erasing ? result.status !== 'fulfilled' : !['essential', 'analytics'].includes(result.choice)) {
        throw new Error('Invalid response');
      }
      const stored = await readChoice();
      const expected = erasing ? 'essential' : result.choice;
      if (stored.choice !== expected) {
        message(target, 'Your preference could not be confirmed. Allow cookies for this site and try again.', 'error');
      } else if (erasing) {
        message(target, result.message || 'Your analytics data has been erased.');
      } else if (result.audit_recorded === false) {
        message(target, 'Essential only is saved in this browser. Consent history is unavailable.', 'warning');
      } else if (choice !== expected || (stored.blocked && choice === 'analytics')) {
        message(target, 'Your browser’s privacy setting keeps analytics off.', 'warning');
      } else {
        message(target, 'Your preferences have been saved.');
      }
    } catch (error) {
      message(target, error.message === '419' ? 'We could not verify this request. Allow cookies and open the site at its usual address before trying again.'
        : erasing ? 'We could not confirm erasure. Refresh this page and try again.'
        : 'We could not confirm your preference. Check your connection and try again.', 'error');
    } finally {
      busy(false);
    }
  }

  form.addEventListener('change', () => {
    message(feedback, 'Save to apply this change.');
    message(eraseFeedback, '');
  });
  form.addEventListener('submit', (event) => {
    event.preventDefault();
    update(false);
  });
  erase.addEventListener('click', () => update(true));
  window.addEventListener('pageshow', async (event) => {
    if (!event.persisted) return;
    busy(true);
    message(feedback, '');
    message(eraseFeedback, '');
    try {
      await readChoice();
    } catch {
      message(feedback, 'Refresh this page to check your saved preference.', 'error');
    } finally {
      busy(false);
    }
  });
  busy(false);
})();
