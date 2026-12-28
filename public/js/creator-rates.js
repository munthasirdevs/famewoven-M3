(() => {
  const form = document.querySelector('#creator-apply-form, .creator-editor');
  if (!form) return;
  const currency = form.elements.rate_currency;
  const contact = form.elements.preferred_contact;
  const other = form.elements.preferred_contact_other;
  const updateContact = () => {
    const required = contact.value === 'Other';
    other.required = required;
    other.disabled = !required;
    other.closest('label').hidden = !required;
    other.closest('label').querySelector('small').hidden = required;
  };
  contact.addEventListener('change', updateContact);
  updateContact();

  for (const row of form.querySelectorAll('[data-rate]')) {
    const amount = row.querySelector('input[type=number]');
    const slider = row.querySelector('[data-rate-slider]');
    const clear = row.querySelector('[data-clear-rate]');
    const unit = row.querySelector('[data-currency]');
    slider.hidden = clear.hidden = false;

    function paint() {
      const code = currency.value.trim();
      unit.textContent = code;
      clear.disabled = amount.value === '' && !amount.validity.badInput;
      slider.setAttribute('aria-valuetext', clear.disabled ? 'Quote per brief' : (amount.value + ' ' + code).trim());
      slider.style.setProperty('--fill', (100 * slider.valueAsNumber / Number(slider.max)) + '%');
    }

    // Keep a stable scale while dragging. Extend it at the edge or for a typed amount.
    function sync(scale = false) {
      const value = Math.min(Number(amount.max), Math.max(0, amount.valueAsNumber || 0));
      if (scale || value >= Number(slider.max)) {
        const magnitude = 10 ** Math.floor(Math.log10(Math.max(1, value)));
        const ceiling = Math.ceil(value * 1.25 / magnitude) * magnitude;
        slider.max = String(Math.min(Number(amount.max), Math.max(500, ceiling)));
      }
      slider.value = String(value);
      paint();
    }

    slider.addEventListener('input', () => {
      amount.value = slider.value;
      paint();
    });
    slider.addEventListener('change', () => sync(true));
    amount.addEventListener('input', () => sync());
    amount.addEventListener('change', () => sync(true));
    currency.addEventListener('input', paint);
    clear.addEventListener('click', () => {
      amount.value = '';
      sync(true);
      amount.focus();
    });
    window.addEventListener('pageshow', () => sync(true));
    sync(true);
  }
})();
