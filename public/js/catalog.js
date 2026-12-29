(() => {
  const catalog = document.querySelector('[data-catalog]');
  if (!catalog) return;
  const buttons = [...catalog.querySelectorAll('[data-filter]')];
  const cards = [...catalog.querySelectorAll('[data-category]')];
  const update = () => {
    const query = new URL(location.href).searchParams.get('category');
    const current = buttons.find(btn => btn.dataset.filter === query) || buttons[0];
    for (const btn of buttons) btn.setAttribute('aria-pressed', String(btn === current));
    let total = 0;
    for (const card of cards) {
      card.hidden = current.dataset.filter !== 'all' && card.dataset.category !== current.dataset.filter;
      if (!card.hidden) total++;
    }
    catalog.querySelector('[data-count-label]').textContent = total + (total === 1 ? ' result' : ' results');
  };
  for (const btn of buttons) {
    btn.addEventListener('click', () => {
      const url = new URL(location.href);
      if (btn.dataset.filter === 'all') url.searchParams.delete('category');
      else url.searchParams.set('category', btn.dataset.filter);
      if (url.href !== location.href) history.pushState(null, '', url);
      update();
    });
  }
  catalog.querySelector('.studio-filters').hidden = false;
  window.addEventListener('popstate', update);
  update();

  const features = [...document.querySelectorAll('.work-feature')];
  if (features.length < 2) return;
  const controls = document.querySelector('.work-controls');
  controls.hidden = false;
  let position = 0;
  for (const arrow of controls.querySelectorAll('[data-step]')) {
    arrow.addEventListener('click', () => {
      position = (position + Number(arrow.dataset.step) + features.length) % features.length;
      features.forEach((panel, i) => { panel.hidden = i !== position; });
      const number = value => String(value).padStart(2, '0');
      controls.querySelector('[data-position]').textContent = number(position + 1) + ' / ' + number(features.length);
    });
  }
})();
