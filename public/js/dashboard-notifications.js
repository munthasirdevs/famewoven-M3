(() => {
  const group = document.querySelector('[data-notification-group]');
  const form = group?.querySelector('[data-notification-mark-read]');
  if (!form) return;

  const unread = group.querySelector('[data-notification-unread]');
  const status = group.querySelector('[data-notification-read-status]');
  const button = form.querySelector('button');
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (button.disabled) return;

    const previous = unread.textContent;
    const hadFocus = document.activeElement === button;
    const request = new AbortController();
    const timeout = window.setTimeout(() => request.abort(), 10000);
    button.disabled = true;
    unread.textContent = 'All read';
    status.hidden = true;
    form.setAttribute('aria-busy', 'true');

    try {
      const response = await fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
        mode: 'same-origin',
        redirect: 'error',
        signal: request.signal,
      });
      if (response.status !== 204) throw new Error('Notification update unavailable');
      if (hadFocus && (document.activeElement === document.body || form.contains(document.activeElement))) {
        group.querySelector('a')?.focus();
      }
      form.remove();
    } catch {
      unread.textContent = previous;
      status.textContent = 'Could not mark the requests as read. Try again.';
      status.hidden = false;
      button.disabled = false;
      if (hadFocus && document.activeElement === document.body) button.focus();
    } finally {
      window.clearTimeout(timeout);
      form.removeAttribute('aria-busy');
    }
  });
})();
