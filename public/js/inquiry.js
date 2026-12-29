(() => {
  const contact = document.getElementById('strategy-call-form');
  const form = contact || document.querySelector('[data-collaboration-form]');
  if (!form || !window.fetch || !window.FormData || !window.AbortController) return;

  const fields = form;
  const prefix = contact ? 'strategy-call' : form.dataset.collaborationForm;
  const errors = document.getElementById(prefix + '-errors');
  const success = document.getElementById(prefix + '-success');
  const button = form.querySelector('button[type="submit"]');
  let pending = false;

  function announce(box) {
    box.classList.remove('hidden');
    box.tabIndex = -1;
    box.focus({ preventScroll: true });
    box.scrollIntoView({ block: 'center' });
  }

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (pending) return;
    pending = true;
    button.disabled = true;
    errors.classList.add('hidden');
    for (const field of form.querySelectorAll('[aria-invalid]')) field.removeAttribute('aria-invalid');
    for (const hint of form.querySelectorAll('[data-field-error]')) hint.textContent = '';
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 30000);

    try {
      const response = await fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        signal: controller.signal,
        headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
      });
      const data = await response.json().catch(() => ({}));
      if (response.ok && data?.success === true) {
        const ticket = document.getElementById('strategy-call-ticket');
        if (ticket && data.ticket) ticket.textContent = 'Ticket: ' + data.ticket;
        fields.classList.add('hidden');
        announce(success);
        if (!contact && data.next && new URL(data.next, location.href).origin === location.origin) {
          location.assign(data.next);
        }
        const check = document.getElementById('success-check-path');
        if (check && window.gsap) {
          const length = check.getTotalLength();
          check.style.strokeDasharray = length;
          window.gsap.fromTo(check, { strokeDashoffset: length }, { strokeDashoffset: 0, duration: 0.8 });
        }
        return;
      }

      if (response.status === 422) {
        for (const [name, messages] of Object.entries(data.errors || {})) {
          const hint = document.getElementById('error-' + name);
          if (hint) {
            hint.textContent = messages.join(' ');
            form.elements.namedItem(name)?.setAttribute?.('aria-invalid', 'true');
          }
        }
        errors.textContent = Object.values(data.errors || {}).flat().join(' ') || 'Please check your answers and try again.';
      } else if (response.status === 429) {
        errors.textContent = 'Too many attempts. Wait a minute, then try again.';
      } else if (response.status === 419) {
        errors.textContent = 'Your session expired. Copy your answers before refreshing the page.';
      } else {
        throw new Error('Unconfirmed submission');
      }
    } catch {
      errors.textContent = 'We could not confirm receipt. Check your connection and submit again here to retry safely.';
    } finally {
      clearTimeout(timeout);
      if (success.classList.contains('hidden')) {
        button.disabled = false;
        pending = false;
        announce(errors);
      }
    }
  });
})();
