import { onCLS, onINP, onLCP, onTTFB } from 'web-vitals';

export function collectVitals({ endpoint, page, token }) {
    const connection = navigator.connection;
    const network = ['wifi', 'ethernet'].includes(connection?.type)
        ? connection.type
        : connection?.effectiveType ?? 'unknown';

    function report({ name, value }) {
        const body = new URLSearchParams({ _token: token, page, metric: name, value, network });
        if (!navigator.sendBeacon?.(endpoint, body)) {
            fetch(endpoint, { method: 'POST', body, keepalive: true, credentials: 'same-origin' }).catch(() => {});
        }
    }

    onCLS(report);
    onINP(report);
    onLCP(report);
    onTTFB(report);
}
