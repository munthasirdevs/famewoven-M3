(() => {
  const editor = document.querySelector('[data-invoice-draft-editor]');
  if (!editor) return;

  const form = editor.querySelector('[data-draft-form]');
  const inputs = form.querySelector('[data-draft-inputs]');
  const lines = form.querySelector('[data-draft-lines]');
  const lineTemplate = form.querySelector('[data-draft-line-template]');
  const add = form.querySelector('[data-draft-add-line]');
  const limitNote = form.querySelector('[data-draft-line-limit]');
  const empty = form.querySelector('[data-draft-empty]');
  const status = editor.querySelector('[data-draft-status]');
  const retry = editor.querySelector('[data-draft-retry]');
  const conflict = editor.querySelector('[data-draft-conflict-link]');
  const laterChanges = editor.querySelector('[data-draft-pending-conflict]');
  const validation = editor.querySelector('[data-draft-errors]');
  const errors = editor.querySelector('[data-draft-error-list]');
  const signIn = editor.querySelector('[data-draft-sign-in]');
  const saveButton = editor.querySelector('[data-draft-save]');
  const preview = editor.querySelector('[data-draft-preview-link]');
  const create = editor.querySelector('[data-draft-create-invoice]');
  const issueForm = editor.querySelector('[data-invoice-issue-form]');
  const paymentOptions = editor.querySelectorAll('input[name="payment_state"]');
  const themeOptions = Array.from(editor.querySelectorAll('[data-invoice-theme-option]'));
  const fields = new Map(Array.from(form.querySelectorAll('[data-draft-field]'), (field) => [field.dataset.draftField, field]));
  const actionLabels = { duplicate: 'Duplicate', up: 'Move up', down: 'Move down', remove: 'Remove' };
  const lineLimit = 100;

  let revision = Number(editor.dataset.draftRevision);
  let committed = snapshot();
  let pending;
  let inFlight;
  let debounce;
  let rejected;
  let paused = false;
  let stopped = false;
  let warn = false;
  let afterSave;

  function sameOriginUrl(raw) {
    try {
      const url = new URL(raw, location.href);
      return url.origin === location.origin && !url.username && !url.password ? url : null;
    } catch {
      return null;
    }
  }

  function forSelectedPayment(raw) {
    const url = sameOriginUrl(raw);
    if (!url) return raw;
    url.searchParams.delete('payment_state');
    if (issueForm.elements.namedItem('payment_state')?.value === 'paid') {
      url.searchParams.set('payment_state', 'paid');
    }
    return url.href;
  }

  let endpoint = editor.dataset.draftSaveUrl ? sameOriginUrl(editor.dataset.draftSaveUrl) : null;
  let conflictPattern = editor.dataset.draftConflictUrl;
  let previewTarget = preview.getAttribute('href');
  let savedEditorUrl;
  const storeUrl = editor.dataset.draftStoreUrl ? sameOriginUrl(editor.dataset.draftStoreUrl) : null;
  const creationId = editor.dataset.draftCreationId;
  const usableDraft = endpoint && conflictPattern?.includes('SAVE-ID') && sameOriginUrl(conflictPattern);
  if ((!usableDraft && !(storeUrl && creationId))
    || !Number.isSafeInteger(revision) || revision < 0 || !globalThis.crypto?.randomUUID) {
    announce('failed', 'Save failed. Reload the draft in a supported browser to edit.');
    return;
  }

  function lineFields(line) {
    return Array.from(line.querySelectorAll('[data-line-field]'), (field) => [field.dataset.lineField, field.value]);
  }

  function snapshot() {
    const data = Object.fromEntries(Array.from(fields, ([name, field]) => [name, field.value]));
    if (/^[A-Za-z]{3}$/.test(data.currency)) data.currency = data.currency.toUpperCase();
    const number = fields.get('invoice_number');
    if (number && number.value === number.dataset.invoiceNumberSuggestion) data.invoice_number = '';
    data.items = Array.from(lines.children).flatMap((line) => {
      const values = Object.fromEntries(lineFields(line));
      if (line.hasAttribute('data-draft-placeholder') && Object.values(values).every((value) => value.trim() === '')) return [];
      return [{ id: line.dataset.lineId, ...values }];
    });
    return JSON.stringify(data);
  }

  function announce(state, message) {
    status.dataset.draftState = state;
    if (status.textContent !== message) status.textContent = message;
  }

  function guardLeave(event) {
    event.preventDefault();
    event.returnValue = '';
  }

  function updateLeave(current = snapshot()) {
    const next = !stopped && (pending !== undefined || inFlight !== undefined || current !== committed);
    if (next === warn) return;

    warn = next;
    if (warn) window.addEventListener('beforeunload', guardLeave);
    else window.removeEventListener('beforeunload', guardLeave);
  }

  function showRetry(visible) {
    if (!visible && document.activeElement === retry) status.focus({ preventScroll: true });
    retry.hidden = !visible;
  }

  function clearValidation() {
    validation.hidden = true;
    errors.replaceChildren();
    for (const field of form.querySelectorAll('[aria-invalid="true"]')) field.removeAttribute('aria-invalid');
  }

  function refreshLines() {
    const rows = Array.from(lines.children);
    const atLimit = rows.length >= lineLimit;
    add.disabled = atLimit;
    limitNote.hidden = !atLimit;
    empty.hidden = rows.length !== 0;

    rows.forEach((line, index) => {
      const number = index + 1;
      line.querySelector('[data-line-title]').textContent = 'Line item ' + number;

      for (const button of line.querySelectorAll('[data-line-action]')) {
        const action = button.dataset.lineAction;
        button.setAttribute('aria-label', actionLabels[action] + ' line item ' + number);
        button.disabled = (action === 'up' && index === 0) || (action === 'down' && number === rows.length)
          || (action === 'duplicate' && atLimit);
      }
    });
  }

  function addLine(source, initial = false) {
    if (lines.children.length >= lineLimit) return;

    const line = lineTemplate.content.firstElementChild.cloneNode(true);
    line.dataset.lineId = globalThis.crypto.randomUUID();
    if (initial) line.setAttribute('data-draft-placeholder', '');
    if (source) {
      for (const [name, value] of lineFields(source)) line.querySelector('[data-line-field="' + name + '"]').value = value;
      source.after(line);
    } else {
      lines.append(line);
    }
    refreshLines();
    if (initial) return;
    line.querySelector('[data-line-field="description"]').focus();
    scheduleSave();
  }

  function changeLine(line, action) {
    if (action === 'duplicate') {
      addLine(line);
      return;
    }

    const next = line.nextElementSibling;
    const previous = line.previousElementSibling;
    if (action === 'up' && previous) lines.insertBefore(line, previous);
    if (action === 'down' && next) lines.insertBefore(next, line);
    if (action === 'remove') line.remove();
    refreshLines();

    if (action === 'remove') {
      const field = (next ?? previous)?.querySelector('[data-line-field="description"]');
      (field ?? add).focus();
    } else {
      const sameButton = line.querySelector('[data-line-action="' + action + '"]');
      const opposite = action === 'up' ? 'down' : 'up';
      (sameButton.disabled ? line.querySelector('[data-line-action="' + opposite + '"]') : sameButton).focus();
    }
    scheduleSave();
  }

  function scheduleSave() {
    if (stopped || paused) return;

    window.clearTimeout(debounce);
    const current = snapshot();
    updateLeave(current);
    if (pending) return;
    if (current === rejected) return;

    rejected = undefined;
    clearValidation();
    if (!endpoint) {
      announce('new', current === committed ? 'Unsaved' : 'Unsaved changes');
      return;
    }
    if (current === committed) {
      announce('saved', 'Saved');
      return;
    }

    announce('waiting', 'Changes waiting to save');
    debounce = window.setTimeout(() => void save(), 650);
  }

  function updateAmounts(calculation, problem) {
    for (const amount of form.querySelectorAll('[data-invoice-total]')) {
      const value = calculation?.[amount.dataset.invoiceTotal];
      amount.textContent = value === undefined ? '—' : value + ' ' + calculation.currency;
    }
    let index = 0;
    for (const line of lines.children) {
      const omitted = line.hasAttribute('data-draft-placeholder') && lineFields(line).every(([, value]) => value.trim() === '');
      line.querySelector('[data-invoice-line-amount]').textContent = omitted ? '—' : (calculation?.line_amounts?.[index++] ?? '—');
    }
    form.querySelector('[data-invoice-calculation-problem]').textContent = problem ?? '';
  }

  function finishAction() {
    if (!afterSave || pending || inFlight || snapshot() !== committed) return;
    const action = afterSave;
    afterSave = undefined;
    if (action === 'preview') {
      location.assign(forSelectedPayment(previewTarget));
    } else if (action === 'issue') {
      issueForm.elements.draft_revision.value = revision;
      create.disabled = true;
      window.removeEventListener('beforeunload', guardLeave);
      issueForm.requestSubmit();
    }
  }

  function flush(action) {
    if (paused || stopped) return;
    const current = snapshot();
    if (current === rejected) {
      afterSave = undefined;
      status.focus();
      return;
    }
    afterSave = action;
    if (endpoint && current === committed && !pending && !inFlight) {
      announce('saved', 'Saved');
      finishAction();
    } else {
      void save();
    }
  }

  function writeErrors(validationErrors, attempt) {
    const current = snapshot();
    if (current !== attempt.document) {
      scheduleSave();
      return;
    }

    rejected = attempt.document;
    clearValidation();
    for (const [key, messages] of Object.entries(validationErrors)) {
      for (const message of messages) {
        const entry = document.createElement('li');
        entry.textContent = message;
        errors.append(entry);
      }

      let field = fields.get(key.replace(/^draft\./, ''));
      const itemField = /^draft\.items\.(\d+)\.(description|quantity|unit|unit_price)$/.exec(key);
      if (itemField) field = lines.children[Number(itemField[1])]?.querySelector('[data-line-field="' + itemField[2] + '"]');
      field?.setAttribute('aria-invalid', 'true');
    }
    validation.hidden = false;
    announce('failed', 'Save failed. Review the marked fields.');
    updateLeave(current);
  }

  function lockEditor() {
    paused = true;
    afterSave = undefined;
    for (const control of [saveButton, create, ...themeOptions]) control.disabled = true;
    for (const field of form.querySelectorAll('input, textarea')) field.readOnly = true;
    for (const control of form.querySelectorAll('select, button')) control.disabled = true;
  }

  function showConflict(data, attempt) {
    const target = sameOriginUrl(data.conflict_url);
    const expected = sameOriginUrl(conflictPattern.replace('SAVE-ID', attempt.id));
    if (!target || target.href !== expected?.href || !Number.isSafeInteger(data.revision) || data.revision < 0) return false;

    pending = undefined;
    committed = attempt.document;
    lockEditor();
    conflict.href = target.href;
    conflict.hidden = false;
    laterChanges.hidden = snapshot() === committed;
    announce('conflict', 'Autosave paused. Review the saved and proposed versions.');
    showRetry(false);
    updateLeave();
    return true;
  }

  function stop(message, { expired = false } = {}) {
    if (stopped) return;

    stopped = true;
    window.clearTimeout(debounce);
    inFlight?.abort();
    inFlight = undefined;
    pending = undefined;
    committed = undefined;
    rejected = undefined;
    afterSave = undefined;
    observer.disconnect();
    updateLeave('');
    clearValidation();

    for (const field of form.querySelectorAll('input, textarea, select')) field.value = '';
    fields.clear();
    lines.replaceChildren();
    form.replaceChildren();
    for (const section of editor.querySelectorAll('[data-portal-session-private]')) {
      section.replaceChildren();
      section.remove();
    }
    conflict.removeAttribute('href');
    conflict.hidden = true;
    laterChanges.hidden = true;
    announce(expired ? 'expired' : 'failed', message);
    showRetry(false);
    signIn.hidden = !expired;
  }

  async function sendDraftRequest(url, method, body, token, signal) {
    const response = await fetch(url, {
      method,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'X-Invoice-Sheet': '1' },
      credentials: 'same-origin',
      mode: 'same-origin',
      cache: 'no-store',
      redirect: 'error',
      signal,
      body,
    });
    if ([401, 403, 404].includes(response.status)) return { code: response.status };
    return { code: response.status, data: await response.json() };
  }

  async function requestSave(attempt, request) {
    const token = form.querySelector('[name="_token"]')?.value;
    if (!token) throw new Error('Missing CSRF token');

    if (!endpoint) {
      const result = await sendDraftRequest(storeUrl, 'POST', JSON.stringify({ creation_id: creationId }), token, request.signal);
      if (result.code !== 201) return result;

      const links = ['save_url', 'conflict_url', 'preview_url', 'issue_url', 'editor_url']
        .map((key) => typeof result.data?.[key] === 'string' ? sameOriginUrl(result.data[key]) : null);
      const [saveUrl, conflictUrl, previewUrl, issueUrl, editorUrl] = links;
      if (links.some((url) => !url) || !conflictUrl.href.includes('SAVE-ID')) throw new Error('Invalid draft links');

      endpoint = saveUrl;
      conflictPattern = conflictUrl.href;
      previewTarget = previewUrl.href;
      issueForm.action = issueUrl.href;
      savedEditorUrl = editorUrl.href;
    }

    return sendDraftRequest(endpoint, 'PATCH', attempt.body, token, request.signal);
  }

  function isValidation(data) {
    const messages = data?.errors && typeof data.errors === 'object' && !Array.isArray(data.errors)
      ? Object.values(data.errors) : [];
    return messages.length > 0 && messages.every((field) => Array.isArray(field) && field.length > 0
      && field.every((message) => typeof message === 'string'));
  }

  async function save() {
    if (paused || stopped || inFlight || !editor.isConnected) return;

    window.clearTimeout(debounce);
    if (!pending) {
      const current = snapshot();
      if ((endpoint && current === committed) || current === rejected) return;

      const id = globalThis.crypto.randomUUID();
      pending = {
        id,
        document: current,
        body: JSON.stringify({ base_revision: revision, save_id: id, draft: JSON.parse(current) }),
      };
    }

    const attempt = pending;
    const request = new AbortController();
    const timeout = window.setTimeout(() => request.abort(), 12_000);
    inFlight = request;
    announce('saving', 'Saving');
    retry.setAttribute('aria-disabled', 'true');
    form.setAttribute('aria-busy', 'true');
    updateLeave();

    let result;
    try {
      result = await requestSave(attempt, request);
    } catch {
      // The server may have saved the request before the response was lost.
    } finally {
      window.clearTimeout(timeout);
    }

    if (stopped || inFlight !== request || !editor.isConnected) return;
    inFlight = undefined;
    retry.removeAttribute('aria-disabled');
    form.removeAttribute('aria-busy');

    const { code, data } = result ?? {};
    if (code === 401) {
      stop('Your session ended. Sign in again to open saved drafts.', { expired: true });
      return;
    }
    if (code === 403 || code === 404) {
      stop('This draft is unavailable. Return to invoice drafts to continue.');
      return;
    }

    if (code === 200 && data?.save_id === attempt.id && data.revision === revision + 1
      && typeof data.saved_at === 'string' && Number.isFinite(Date.parse(data.saved_at))) {
      revision = data.revision;
      editor.dataset.draftRevision = String(revision);
      committed = attempt.document;
      pending = undefined;
      if (savedEditorUrl) {
        history.replaceState(history.state, '', forSelectedPayment(savedEditorUrl));
        savedEditorUrl = undefined;
      }
      announce('saved', 'Saved');
      showRetry(false);
      if (snapshot() === committed) updateAmounts(data.calculation, data.calculationProblem);
      scheduleSave();
      finishAction();
      return;
    }

    if (code === 409 && data?.save_id === attempt.id) {
      if (data.type === 'conflict' && showConflict(data, attempt)) return;
      if (data.type === 'save_id_reused') {
        pending = undefined;
        lockEditor();
        announce('failed', 'Save failed. Open this draft again before continuing.');
        showRetry(false);
        updateLeave();
        return;
      }
    }

    if (code === 422 && isValidation(data)) {
      pending = undefined;
      afterSave = undefined;
      writeErrors(data.errors, attempt);
      showRetry(false);
      return;
    }

    announce('failed', navigator.onLine === false
      ? 'Save failed. Reconnect and retry.'
      : 'Save failed. Retry to confirm your changes.');
    afterSave = undefined;
    showRetry(true);
    updateLeave();
  }

  const observer = new MutationObserver(() => {
    if (!editor.isConnected) stop('Your workspace access changed.');
  });
  observer.observe(document.body, { childList: true });

  form.addEventListener('submit', (event) => event.preventDefault());
  form.addEventListener('input', () => {
    updateAmounts(null, '');
    scheduleSave();
  });
  add.addEventListener('click', () => addLine());
  lines.addEventListener('click', (event) => {
    const button = event.target.closest('[data-line-action]');
    if (button && !button.disabled && !paused) changeLine(button.closest('[data-draft-line]'), button.dataset.lineAction);
  });
  retry.addEventListener('click', () => void save());
  saveButton.addEventListener('click', () => flush());
  function updatePaymentChoice() {
    if (preview instanceof HTMLAnchorElement && previewTarget) preview.href = forSelectedPayment(previewTarget);
    create.textContent = issueForm.elements.namedItem('payment_state')?.value === 'paid'
      ? 'Issue and record payment'
      : 'Create invoice';
  }
  for (const option of paymentOptions) option.addEventListener('change', updatePaymentChoice);
  updatePaymentChoice();
  preview.addEventListener('click', (event) => {
    if (preview instanceof HTMLAnchorElement && (paused || stopped || (snapshot() === committed && !pending && !inFlight))) return;
    event.preventDefault();
    flush('preview');
  });
  create.addEventListener('click', () => flush('issue'));
  for (const button of themeOptions) {
    button.addEventListener('click', () => {
      if (paused || stopped) return;
      const theme = button.dataset.invoiceThemeOption;
      fields.get('invoice_theme').value = theme;
      form.dataset.invoiceTheme = theme;
      for (const option of themeOptions) option.setAttribute('aria-pressed', String(option === button));
      scheduleSave();
    });
    button.disabled = false;
  }
  document.addEventListener('portal-session-expired', () => stop('Your session ended. Sign in again to open saved drafts.', { expired: true }), { once: true });
  refreshLines();
  if (lines.children.length === 0) addLine(null, true);
  saveButton.disabled = false;
  create.disabled = false;
  if (preview instanceof HTMLButtonElement) preview.disabled = false;
  inputs.disabled = false;
})();
