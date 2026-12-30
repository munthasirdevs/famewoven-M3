(() => {
  const charts = document.querySelectorAll('[data-series], [data-pie], [data-spark-values]');
  if (!charts.length) return;
  const tip = document.createElement('div');
  tip.className = 'chart-readout';
  tip.id = 'chart-readout';
  tip.role = 'tooltip';
  tip.hidden = true;
  document.body.append(tip);
  const numbers = new Intl.NumberFormat('en-US', {maximumFractionDigits:2});
  let current;

  function dismiss() {
    current?.close();
    current = undefined;
    tip.hidden = true;
  }

  document.addEventListener('keydown', e => { if (e.key === 'Escape') dismiss(); });
  document.addEventListener('pointerdown', e => {
    if (!current?.chart.contains(e.target)) dismiss();
  }, true);
  document.addEventListener('scroll', () => {
    if (!current) return;
    const rect = current.chart.getBoundingClientRect();
    if (rect.bottom < 0 || rect.top > innerHeight) dismiss();
    else current.refresh();
  }, true);
  window.addEventListener('resize', dismiss);
  document.addEventListener('chartrefresh', () => current?.refresh());

  for (const chart of charts) {
    const pie = chart.hasAttribute('data-pie');
    const spark = chart.hasAttribute('data-spark-values');
    const target = spark ? chart.closest('a') : chart;
    const nodes = pie ? [...chart.parentElement.querySelectorAll('[data-slice]')] : [...chart.querySelectorAll('[data-series-point]')];
    const values = () => JSON.parse(chart.dataset.sparkValues);
    const length = spark ? values().length : nodes.length;
    if (!length || !target) continue;
    const sum = pie ? nodes.reduce((acc, row) => acc + Number(row.dataset.slice), 0) : 0;
    let selected = length - 1;
    let marker;
    if (!spark) {
      chart.setAttribute('role', 'slider');
      chart.setAttribute('tabindex', '0');
      chart.setAttribute('aria-valuemin', '1');
      chart.setAttribute('aria-valuemax', length);
      if (!pie) {
        marker = document.createElementNS('http://www.w3.org/2000/svg','line');
        marker.setAttribute('class', 'chart-guide');
        marker.setAttribute('y1', '8');
        marker.setAttribute('y2', chart.viewBox.baseVal.height - 24);
        chart.append(marker);
      }
    }
    function details(index) {
      if (spark) {
        const ago = length - 1 - index;
        return [ago === 0 ? 'Today' : ago === 1 ? 'Yesterday' : ago + ' days ago',
          [target.querySelector('.fw-kpi-card__label').textContent.trim(), numbers.format(values()[index])]];
      }
      const node = nodes[index];
      const d = node.dataset;
      if (pie) {
        return [node.querySelector('span:nth-child(2)').textContent.trim(),
          [chart.dataset.pie, node.querySelector('strong').textContent.trim() + ' ' + chart.dataset.currency],
          ['Share of total', numbers.format(Number(d.slice) / sum * 100) + '%']];
      }
      return chart.dataset.series === 'traffic'
        ? [d.label, ['Recorded events', numbers.format(d.views)], ['Distinct visitor tokens', numbers.format(d.unique)]]
        : [d.label, ['Pipeline', numbers.format(d.pipeline)], ['Brand inquiries', numbers.format(d.inquiries)],
          ['Creator applications', numbers.format(d.creators)], ['Verified visits', numbers.format(d.traffic)]];
    }
    function describe([heading, ...rows]) {
      if (spark) return;
      chart.setAttribute('aria-valuenow', selected + 1);
      chart.setAttribute('aria-valuetext', [heading, ...rows.map(row => row.join(' '))].join(', '));
    }
    describe(details(selected));

    const inspector = {
      chart,
      close() {
        nodes[selected]?.classList.remove('chart-current');
        marker?.removeAttribute('x1');
        marker?.removeAttribute('x2');
        target.removeAttribute('aria-describedby');
      },
      refresh() { show(selected); },
    };
    function show(index) {
      if (current && current !== inspector) dismiss();
      current = inspector;
      nodes[selected]?.classList.remove('chart-current');
      selected = Math.min(length - 1, Math.max(0, index));
      nodes[selected]?.classList.add('chart-current');
      const data = details(selected);
      describe(data);
      const title = document.createElement('strong');
      title.textContent = data[0];
      tip.replaceChildren(title);
      for (const [label, value] of data.slice(1)) {
        const row = document.createElement('div');
        const number = document.createElement('b');
        number.textContent = value;
        row.append(label, number);
        tip.append(row);
      }
      const rect = chart.getBoundingClientRect();
      let x = rect.left + rect.width / 2;
      let y = rect.top;
      if (marker) {
        const circle = nodes[selected].querySelector('circle');
        const cx = circle.getAttribute('cx');
        marker.setAttribute('x1', cx);
        marker.setAttribute('x2', cx);
        const point = circle.getBoundingClientRect();
        x = point.left + point.width / 2;
        y = point.top;
      }
      tip.hidden = false;
      if (spark) target.setAttribute('aria-describedby', tip.id);
      const width = tip.offsetWidth;
      const height = tip.offsetHeight;
      const left = x + width + 18 < innerWidth ? x + 12 : x - width - 12;
      tip.style.left = Math.max(8, Math.min(innerWidth - width - 8, left)) + 'px';
      tip.style.top = Math.max(8, Math.min(innerHeight - height - 8, y > height + 20 ? y - height - 8 : y + 14)) + 'px';
    }

    function inspect(event) {
      const rect = chart.getBoundingClientRect();
      let index;
      if (pie) {
        const a = Math.atan2(event.clientX - rect.left - rect.width / 2, rect.top + rect.height / 2 - event.clientY);
        const fraction = (a / (2 * Math.PI) + 1) % 1;
        let running = 0;
        index = nodes.findIndex(row => (running += Number(row.dataset.slice)) >= sum * fraction);
      } else if (spark) {
        index = Math.round((event.clientX - rect.left) / rect.width * (length - 1));
      } else {
        const matrix = chart.getScreenCTM();
        if (!matrix) return;
        const x = (event.clientX - matrix.e) / matrix.a;
        const first = nodes[0].querySelector('circle').cx.baseVal.value;
        const last = nodes[length - 1].querySelector('circle').cx.baseVal.value;
        index = last === first ? 0 : Math.round((x - first) / (last - first) * (length - 1));
      }
      if (current !== inspector || index !== selected) show(index);
    }
    chart.addEventListener('pointerenter', inspect);
    chart.addEventListener('pointermove', inspect);
    chart.addEventListener('pointerdown', inspect);
    chart.addEventListener('pointerleave', e => {
      if (e.pointerType !== 'touch' && current === inspector) dismiss();
    });
    target.addEventListener('focus', () => show(selected));
    target.addEventListener('blur', () => { if (current === inspector) dismiss(); });
    target.addEventListener('keydown', e => {
      const index = {ArrowLeft:selected - 1, ArrowRight:selected + 1, Home:0, End:length - 1}[e.key];
      if (typeof index !== 'number') return;
      e.preventDefault();
      show(index);
    });
    if (pie) nodes.forEach((node,i) => {
      node.addEventListener('pointerenter', () => show(i));
      node.addEventListener('pointerleave', dismiss);
    });
  }
})();
