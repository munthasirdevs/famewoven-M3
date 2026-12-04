(() => {
  const form = document.querySelector('[data-dashboard-search]');
  if (!form) return;

  const input = form.elements.dashboard_query;
  const token = form.elements._token.value;
  const preview = form.querySelector('[data-dashboard-search-preview]');
  const skeleton = preview.querySelector('[data-dashboard-search-skeleton]');
  const status = preview.querySelector('[data-dashboard-search-status]');
  const results = preview.querySelector('[data-dashboard-search-results]');
  let timer;
  let pending;
  let stopped = false;

  function clearPreview() {
    window.clearTimeout(timer);
    pending?.abort();
    pending = undefined;
    preview.hidden = true;
    skeleton.hidden = true;
    preview.setAttribute('aria-busy', 'false');
    status.textContent = '';
    results.replaceChildren();
  }

  function render(groups) {
    const items = document.createDocumentFragment();
    let count = 0;

    for (const group of groups) {
      if (!group.available || !group.records.length) continue;
      const heading = document.createElement('h3');
      heading.className = 'mt-3 text-sm font-semibold';
      heading.textContent = group.label;
      const list = document.createElement('ul');
      list.className = 'divide-y divide-white/10';
      for (const record of group.records) {
        const url = new URL(record.href, location.href);
        if (url.origin !== location.origin) continue;
        const row = document.createElement('li');
        const link = document.createElement('a');
        link.href = url.href;
        link.className = 'block break-words py-2 hover:underline';
        link.textContent = record.title;
        if (record.context) {
          const context = document.createElement('span');
          context.className = 'block text-sm text-[#AAB6A2]';
          context.textContent = record.context;
          link.append(context);
        }
        row.append(link);
        list.append(row);
        count++;
      }
      if (list.childElementCount) items.append(heading, list);
    }

    if (count === 0) {
      const message = document.createElement('p');
      message.className = 'text-sm text-[#AAB6A2]';
      message.textContent = groups.some(group => !group.available)
        ? 'Some sources are temporarily unavailable. Submit to see full results.'
        : 'No matching records.';
      items.append(message);
    }
    results.replaceChildren(items);
    status.textContent = count ? `${count} matching records.` : '';
  }

  async function search(query) {
    const request = new AbortController();
    pending = request;
    const timeout = window.setTimeout(() => request.abort(), 10000);
    preview.hidden = false;
    status.classList.add('sr-only');
    status.textContent = 'Searching…';
    skeleton.hidden = false;
    preview.setAttribute('aria-busy', 'true');

    try {
      const response = await fetch(form.action, {
        method: 'POST',
        credentials: 'same-origin',
        mode: 'same-origin',
        redirect: 'error',
        cache: 'no-store',
        signal: request.signal,
        headers: { Accept: 'application/json' },
        body: new URLSearchParams({ _token: token, dashboard_query: query }),
      });
      if (!response.ok) throw new Error('Search unavailable');
      const { groups } = await response.json();
      if (pending === request && form.isConnected) render(groups);
    } catch {
      if (pending === request) {
        status.classList.remove('sr-only');
        status.textContent = 'Search preview unavailable. Submit to see full results.';
      }
    } finally {
      window.clearTimeout(timeout);
      if (pending === request) {
        pending = undefined;
        skeleton.hidden = true;
        preview.setAttribute('aria-busy', 'false');
      }
    }
  }

  function queueSearch() {
    clearPreview();
    const query = input.value.trim();
    if (!stopped && query.length >= input.minLength && query.length <= input.maxLength) {
      timer = window.setTimeout(() => search(query), 350);
    }
  }

  input.addEventListener('input', (event) => {
    if (!event.isComposing) queueSearch();
  });
  input.addEventListener('compositionend', queueSearch);
  form.addEventListener('submit', clearPreview);
  window.addEventListener('pagehide', clearPreview);
  document.addEventListener('portal-session-expired', () => {
    stopped = true;
    clearPreview();
  });
})();
