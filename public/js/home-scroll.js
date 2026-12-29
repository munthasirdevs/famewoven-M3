(() => {
  const motion = matchMedia('(prefers-reduced-motion: reduce)');
  const planner = document.getElementById('launch-planner');
  if (planner) {
    const prices = new Intl.NumberFormat('en-US', {style: 'currency', currency: 'USD', maximumFractionDigits: 0});
    const counts = JSON.parse(planner.dataset.counts);
    const range = planner.querySelector('#distribution');
    const selectedCost = name => Number(planner.querySelector('input[name="' + name + '"]:checked').dataset.cost);
    const display = (id, text) => { document.getElementById(id).textContent = text; };

    const calculate = () => {
      const count = counts[range.valueAsNumber];
      const label = count + (count === 1 ? ' creator' : ' creators');
      const monthly = planner.elements.plan.value === 'monthly';
      const distribution = count * Number(planner.dataset.rate);
      const savings = monthly ? Math.round(distribution * Number(planner.dataset.discount) / 100) : 0;
      const costs = [selectedCost('format'), distribution - savings, selectedCost('timeline')];
      const total = costs.reduce((sum, value) => sum + value, 0);
      planner.elements.creators.value = count;
      range.style.setProperty('--fill', (100 * range.valueAsNumber / (counts.length - 1)) + '%');
      range.setAttribute('aria-valuetext', label);
      display('creator-count', label);
      display('estimate-total', prices.format(total));
      display('estimate-period', monthly ? 'per month' : 'per launch');
      display('cost-format', prices.format(costs[0]));
      display('cost-distribution', prices.format(distribution));
      display('cost-timeline', prices.format(costs[2]));
      display('cost-savings', '−' + prices.format(savings));
      document.getElementById('cost-savings').parentElement.hidden = !monthly;
      planner.querySelectorAll('.fw-cost-bar i').forEach((bar, i) => {
        bar.style.width = (100 * costs[i] / total) + '%';
      });
    };
    planner.addEventListener('input', calculate);
    planner.addEventListener('change', calculate);
    window.addEventListener('pageshow', calculate);
    calculate();
  }

  // Animate only when the counters first enter the viewport. Keep the accessible totals stable.
  const counts = document.querySelector('.fw-counts');
  if (counts && !motion.matches && 'IntersectionObserver' in window) {
    const counter = new IntersectionObserver(entries => {
      if (!entries[0].isIntersecting) return;
      counter.disconnect();
      const values = Array.from(counts.querySelectorAll('[data-count]'));
      const start = performance.now();
      function tick(now) {
        const t = motion.matches ? 1 : Math.max(0, Math.min((now - start) / 1150, 1));
        for (const node of values) {
          const raw = node.dataset.count;
          node.textContent = (Number(raw) * (1 - (1 - t) ** 3)).toFixed(raw.includes('.') ? 1 : 0);
        }
        if (t < 1) requestAnimationFrame(tick);
      }
      requestAnimationFrame(tick);
    }, {threshold: .15});
    counter.observe(counts);
  }
})();
