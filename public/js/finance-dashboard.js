(() => {
    document.querySelectorAll('[data-new-entry-options]').forEach(options => {
        options.addEventListener('change', event => {
            const input = event.target;
            if (!input.matches('input[name="payment_state"]') || !input.checked) return;
            const withPaymentChoice = href => {
                const url = new URL(href, window.location.href);
                url.searchParams.delete('payment_state');
                if (input.value === 'paid') url.searchParams.set('payment_state', 'paid');
                return url;
            };
            history.replaceState(history.state, '', withPaymentChoice(window.location.href));
            for (const link of document.querySelectorAll('[data-billing-entry-type], [data-billing-payment-link]')) {
                link.href = withPaymentChoice(link.href).href;
            }
        });
    });

    const entryDialog = document.querySelector('#billing-entry-dialog');
    const entryChoice = document.querySelector('[data-billing-entry-choice]');
    if (entryDialog && entryChoice && typeof entryDialog.showModal === 'function') {
        const disclosure = entryChoice.closest('details');
        entryChoice.addEventListener('click', () => {
            disclosure.open = false;
            entryDialog.showModal();
        });
        entryDialog.addEventListener('close', () => disclosure.querySelector('summary').focus());
    }

    const paymentDialog = document.querySelector('#billing-payment-dialog');
    if (paymentDialog && typeof paymentDialog.showModal === 'function') {
        const title = paymentDialog.querySelector('#billing-payment-title');
        const description = paymentDialog.querySelector('#billing-payment-description');
        const form = paymentDialog.querySelector('[data-billing-complete-form]');
        const amount = form.elements.namedItem('expected_outstanding');
        const reason = form.elements.namedItem('sole_owner_override_reason');
        const reasonLabel = form.querySelector('[data-billing-approval-reason]');
        const yes = form.querySelector('button');
        let trigger;

        document.querySelectorAll('[data-billing-complete]').forEach(button => {
            button.addEventListener('click', () => {
                const url = new URL(button.dataset.completionUrl, window.location.href);
                if (url.origin !== window.location.origin) return;

                trigger = button;
                form.reset();
                form.action = url.href;
                title.textContent = button.dataset.completionTitle;
                description.textContent = button.dataset.completionDescription;
                amount.value = button.dataset.completionAmount ?? '';
                amount.disabled = amount.value === '';
                reasonLabel.hidden = !button.hasAttribute('data-completion-reason');
                reason.disabled = reasonLabel.hidden;
                reason.required = !reason.disabled;
                yes.disabled = false;
                paymentDialog.showModal();
            });
        });
        form.addEventListener('submit', () => { yes.disabled = true; });
        paymentDialog.addEventListener('close', () => trigger?.focus());
    }

    document.querySelectorAll('[data-finance-disclosure]').forEach(disclosure => {
        document.addEventListener('click', event => {
            if (disclosure.open && !disclosure.contains(event.target)) disclosure.open = false;
        });
        disclosure.addEventListener('keydown', event => {
            if (event.key !== 'Escape' || !disclosure.open) return;
            disclosure.open = false;
            disclosure.querySelector('summary').focus();
        });
        disclosure.querySelectorAll('a').forEach(link => link.addEventListener('click', () => {
            disclosure.open = false;
        }));
    });

    document.querySelectorAll('[data-finance-rows]').forEach(form => {
        const list = form.querySelector('[data-finance-row-list]');
        const template = form.querySelector('[data-finance-row-template]');
        const add = form.querySelector('[data-finance-add-row]');

        add.hidden = false;
        list.querySelectorAll('[data-finance-remove-row]').forEach(button => { button.hidden = false; });
        add.addEventListener('click', () => {
            const row = template.content.firstElementChild.cloneNode(true);
            const index = list.children.length;
            row.querySelectorAll('[name]').forEach(field => { field.name = field.name.replace('__row__', index); });
            row.querySelector('[data-finance-remove-row]').hidden = false;
            list.append(row);
            row.querySelector('[name]').focus();
        });
        list.addEventListener('click', event => {
            const button = event.target.closest('[data-finance-remove-row]');
            if (!button) return;
            button.closest('[data-finance-row]').remove();
            Array.from(list.children).forEach((row, index) => {
                row.querySelectorAll('[name]').forEach(field => { field.name = field.name.replace(/\[\d+\]/, '[' + index + ']'); });
            });
            add.focus();
        });
    });

    const chart = document.querySelector('[data-finance-chart]');
    if (!chart) return;

    const plot = chart.querySelector('[data-finance-plot]');
    const tooltip = plot.querySelector('[data-finance-tooltip]');
    const tooltipDate = tooltip.querySelector('[data-finance-tooltip-date]');
    const tooltipValue = tooltip.querySelector('[data-finance-tooltip-value]');
    const announcement = chart.querySelector('[data-finance-chart-announcement]');
    const canvas = plot.querySelector('canvas');
    const context = canvas.getContext('2d');
    if (!context) return;

    const points = Array.from(chart.querySelectorAll('[data-finance-point]'), row => ({
        month: row.dataset.month,
        label: row.dataset.label,
        balance: Number(row.dataset.balance),
        formatted: row.lastElementChild.textContent,
    }));
    const values = points.map(point => point.balance);
    const formatter = new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 });
    const smallest = Math.min(0, ...values);
    const largest = Math.max(0, ...values);
    const domain = (largest - smallest) || 1;
    const styles = getComputedStyle(chart);
    const muted = styles.getPropertyValue('--workspace-muted').trim();
    const accent = styles.getPropertyValue('--fw-lime').trim();
    const line = styles.getPropertyValue('--billing-chart-grid').trim();

    let width;
    let height;
    let coordinates = [];
    let active = null;
    plot.hidden = false;
    plot.tabIndex = 0;

    function draw() {
        const left = width < 480 ? 41 : 55;
        const top = 24;
        const right = width - 17;
        const bottom = height - 34;
        const usableHeight = bottom - top;
        const steps = 4;

        context.clearRect(0, 0, width, height);
        context.font = '11px Inter, system-ui, sans-serif';
        context.lineWidth = 1;
        context.textAlign = 'right';
        context.textBaseline = 'middle';
        context.fillStyle = muted;
        context.strokeStyle = line;

        for (let index = 0; index <= steps; index += 1) {
            const y = top + usableHeight * index / steps;
            context.beginPath();
            context.moveTo(left, y);
            context.lineTo(right, y);
            context.stroke();
            context.fillText(formatter.format(smallest + domain * (1 - index / steps)), left - 8, y);
        }

        coordinates = points.map((point, index) => [
            left + (right - left) * index / (points.length - 1),
            bottom - (point.balance - smallest) / domain * usableHeight,
        ]);
        context.textAlign = 'center';
        const labelCount = Math.min(points.length, Math.max(2, Math.floor((right - left) / 44)));

        for (let label = 0; label < labelCount; label += 1) {
            const index = Math.round(label * (points.length - 1) / (labelCount - 1));
            const x = Math.min(coordinates[index][0], width - context.measureText(points[index].month).width / 2 - 3);
            context.fillText(points[index].month, x, bottom + 18);
        }

        const trace = () => {
            context.beginPath();
            context.moveTo(...coordinates[0]);
            for (let index = 1; index < coordinates.length; index += 1) {
                const [previousX, previousY] = coordinates[index - 1];
                const [nextX, nextY] = coordinates[index];
                const middleX = (previousX + nextX) / 2;
                context.bezierCurveTo(middleX, previousY, middleX, nextY, nextX, nextY);
            }
        };
        const gradient = context.createLinearGradient(0, top, 0, bottom);
        gradient.addColorStop(0, accent + '50');
        gradient.addColorStop(1, accent + '08');

        trace();
        context.lineTo(right, bottom);
        context.lineTo(left, bottom);
        context.closePath();
        context.fillStyle = gradient;
        context.fill();

        trace();
        context.strokeStyle = accent;
        context.lineWidth = 2.5;
        context.lineJoin = 'round';
        context.stroke();

        const [x, y] = coordinates[active ?? coordinates.length - 1];
        if (active !== null) {
            context.strokeStyle = muted;
            context.lineWidth = 1;
            context.setLineDash([3, 4]);
            context.beginPath();
            context.moveTo(x, top);
            context.lineTo(x, bottom);
            context.stroke();
            context.setLineDash([]);
        }
        context.fillStyle = accent;
        context.beginPath();
        context.arc(x, y, 3.5, 0, 2 * Math.PI);
        context.fill();
    }

    function showPoint(index) {
        const point = points[index];
        tooltipDate.textContent = point.label;
        tooltipValue.textContent = point.formatted + ' ' + chart.dataset.financeChart;
        tooltip.hidden = false;
        const [x, y] = coordinates[index];
        const right = x + 8;
        const above = y - tooltip.offsetHeight - 10;
        tooltip.style.left = Math.max(4, right + tooltip.offsetWidth <= width - 4 ? right : x - tooltip.offsetWidth - 8) + 'px';
        tooltip.style.top = Math.max(4, Math.min(height - tooltip.offsetHeight - 4, above >= 4 ? above : y + 10)) + 'px';
    }

    function resize() {
        ({ width, height } = canvas.getBoundingClientRect());
        const resolution = Math.min(window.devicePixelRatio || 1, 2);
        canvas.width = Math.round(width * resolution);
        canvas.height = Math.round(height * resolution);
        context.setTransform(resolution, 0, 0, resolution, 0, 0);
        draw();
        showPoint(active ?? points.length - 1);
    }

    function inspectPoint(event) {
        const x = event.clientX - canvas.getBoundingClientRect().left;
        const first = coordinates[0][0];
        const last = coordinates.at(-1)[0];
        const index = first === last ? 0 : Math.max(0, Math.min(points.length - 1, Math.round((x - first) / (last - first) * (points.length - 1))));
        if (index === active) return;

        active = index;
        showPoint(active);
        draw();
    }

    canvas.addEventListener('pointermove', inspectPoint);
    canvas.addEventListener('pointerdown', inspectPoint);
    canvas.addEventListener('pointerleave', () => {
        if (document.activeElement === plot) return;

        active = null;
        draw();
        showPoint(points.length - 1);
    });
    plot.addEventListener('keydown', event => {
        const last = points.length - 1;
        const current = active ?? last;
        const destination = {
            ArrowLeft: Math.max(0, current - 1),
            ArrowRight: Math.min(last, current + 1),
            Home: 0,
            End: last,
        }[event.key];
        if (destination === undefined) return;

        event.preventDefault();
        active = destination;
        draw();
        showPoint(active);
        announcement.textContent = tooltipDate.textContent + ' · ' + tooltipValue.textContent;
    });

    resize();
    new ResizeObserver(resize).observe(plot);
})();
