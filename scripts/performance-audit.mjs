import { spawn } from 'node:child_process';
import { mkdtemp, readFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { dirname, join, resolve as absolute } from 'node:path';
import { setTimeout as wait } from 'node:timers/promises';

const [origin = 'http://127.0.0.1:8000', profile = '4g', runs = '3', check] = process.argv.slice(2);
const profiles = {
  '4g': { latency: 150, downloadThroughput: 200_000, uploadThroughput: 93_750, connectionType: 'cellular4g' },
  '3g': { latency: 300, downloadThroughput: 50_000, uploadThroughput: 50_000, connectionType: 'cellular3g' },
};
const count = Number(runs);
if (!Object.hasOwn(profiles, profile) || !Number.isInteger(count) || count < 1 || count > 10) {
  throw new Error('Pass a server URL, 4g or 3g, and a run count from 1 to 10.');
}
if (check !== undefined && check !== '--check-public-assets') {
  throw new Error('The optional fourth argument is --check-public-assets.');
}

const chrome = process.env.CHROME_PATH ?? (process.platform === 'win32'
  ? 'C:/Program Files/Google/Chrome/Application/chrome.exe'
  : 'google-chrome');
const directory = await mkdtemp(join(tmpdir(), 'famewoven-performance-'));
const browser = spawn(chrome, [
  '--headless', '--no-first-run', '--no-default-browser-check',
  '--disable-background-networking', '--disable-extensions',
  '--remote-debugging-port=0', `--user-data-dir=${directory}`, 'about:blank',
], { stdio: 'ignore', windowsHide: true });
let launchError;
const closed = new Promise((resolve) => browser.once('close', resolve));
browser.on('error', (error) => { launchError = error; });

async function connect() {
  for (let attempt = 0; attempt < 150; attempt += 1) {
    if (launchError) throw launchError;
    if (browser.exitCode !== null) throw new Error('Chrome exited before opening its debugging port.');
    try {
      const [port] = (await readFile(join(directory, 'DevToolsActivePort'), 'utf8')).split('\n');
      const tabs = await fetch(`http://127.0.0.1:${port.trim()}/json/list`).then((response) => response.json());
      const tab = tabs.find(({ type }) => type === 'page');
      if (tab) return new WebSocket(tab.webSocketDebuggerUrl);
    } catch (error) {
      if (error.code && error.code !== 'ENOENT') throw error;
    }
    await wait(100);
  }
  throw new Error('Chrome debugging port did not start.');
}

const observe = `(() => {
  let lcp = 0;
  let cls = 0;
  let sessionStart = 0;
  let previousShift = 0;
  let sessionScore = 0;
  const paint = new PerformanceObserver(list => {
    for (const entry of list.getEntries()) lcp = entry.startTime;
  });
  paint.observe({ type: 'largest-contentful-paint', buffered: true });
  new PerformanceObserver(list => {
    for (const entry of list.getEntries()) {
      if (entry.hadRecentInput) continue;
      if (entry.startTime - previousShift >= 1000 || entry.startTime - sessionStart >= 5000) {
        sessionStart = entry.startTime;
        sessionScore = 0;
      }
      sessionScore += entry.value;
      previousShift = entry.startTime;
      cls = Math.max(cls, sessionScore);
    }
  }).observe({ type: 'layout-shift', buffered: true });
  window.performanceAudit = () => ({
    lcp: Math.round(lcp), cls: Number(cls.toFixed(3)),
    fcp: Math.round(performance.getEntriesByName('first-contentful-paint')[0]?.startTime ?? 0),
    ttfb: Math.round(performance.getEntriesByType('navigation')[0]?.responseStart ?? 0),
  });
})();`;

let socket;
try {
  socket = await connect();
  await new Promise((resolve, reject) => {
    socket.addEventListener('open', resolve, { once: true });
    socket.addEventListener('error', () => reject(new Error('Chrome WebSocket failed.')), { once: true });
  });

  let sequence = 0;
  const pending = new Map();
  let documentStatus;
  let transferred;
  let videoRequests;
  socket.addEventListener('message', ({ data }) => {
    const message = JSON.parse(data);
    const request = pending.get(message.id);
    if (request) {
      pending.delete(message.id);
      clearTimeout(request.timeout);
      if (message.error) request.reject(new Error(message.error.message));
      else request.resolve(message.result);
    }
    if (message.method === 'Network.responseReceived' && message.params.type === 'Document') {
      documentStatus = message.params.response.status;
    }
    if (message.method === 'Network.loadingFinished') transferred += message.params.encodedDataLength;
    if (message.method === 'Network.requestWillBeSent' && message.params.type === 'Media') videoRequests += 1;
  });
  const send = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++sequence;
    const timeout = setTimeout(() => {
      pending.delete(id);
      reject(new Error(`Chrome command timed out: ${method}`));
    }, 15000);
    pending.set(id, { resolve, reject, timeout });
    socket.send(JSON.stringify({ id, method, params }));
  });

  await send('Page.enable');
  await send('Network.enable');
  await send('Network.setCacheDisabled', { cacheDisabled: true });
  await send('Network.emulateNetworkConditions', { offline: false, ...profiles[profile] });
  await send('Emulation.setCPUThrottlingRate', { rate: 4 });
  await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 2, mobile: true });
  await send('Page.addScriptToEvaluateOnNewDocument', { source: observe });

  for (const path of ['/', '/about', '/contact']) {
    const samples = [];
    const url = new URL(path, origin);
    for (let index = 0; index < count; index += 1) {
      await send('Runtime.evaluate', { expression: 'sessionStorage.clear()' });
      await send('Network.clearBrowserCookies');
      documentStatus = undefined;
      transferred = 0;
      videoRequests = 0;
      const { errorText } = await send('Page.navigate', { url: url.href });
      await wait(12_000);
      if (errorText || documentStatus !== 200) throw new Error(`Navigation failed: ${url} (${errorText ?? documentStatus})`);
      const { result } = await send('Runtime.evaluate', { expression: 'window.performanceAudit()', returnByValue: true });
      if (!(result.value?.lcp > 0)) throw new Error(`Chrome did not record LCP for ${url}`);
      if (check === '--check-public-assets') {
        const { result: assets } = await send('Runtime.evaluate', {
          expression: `(() => {
            const resources = performance.getEntriesByType('resource');
            const appCss = resources.some(entry => new URL(entry.name).pathname.endsWith('/css/site.css'));
            const applied = getComputedStyle(document.querySelector('main')).position === 'relative';
            const motionScripts = ['/js/vendor/gsap.min.js', '/js/vendor/ScrollTrigger.min.js'];
            const motion = resources.filter(entry => motionScripts.some(script => new URL(entry.name).pathname.endsWith(script)));
            const loaded = performance.getEntriesByType('navigation')[0].loadEventEnd;
            return {
              appCss, applied,
              motionCount: motion.length,
              motionDeferred: loaded > 0 && motion.every(entry => entry.startTime >= loaded),
              motionActive: !!window.ScrollTrigger && window.ScrollTrigger.getAll().length > 0,
            };
          })()`,
          returnByValue: true,
        });
        if (!assets.value?.appCss || !assets.value.applied) {
          throw new Error(`Public CSS failed to apply on ${url}: ${JSON.stringify(assets.value ?? assets.description)}`);
        }
        if (path === '/' && (assets.value.motionCount !== 2 || !assets.value.motionDeferred || !assets.value.motionActive)) {
          throw new Error(`Home motion did not initialize after load: ${JSON.stringify(assets.value)}`);
        }
        if (path !== '/' && assets.value.motionCount !== 0) throw new Error(`Home motion loaded on ${url}`);
      }
      samples.push({ ...result.value, transferred, videoRequests });
    }
    const median = Object.fromEntries(Object.keys(samples[0]).map((key) => {
      const values = samples.map((sample) => sample[key]).sort((left, right) => left - right);
      return [key, (values[Math.floor((count - 1) / 2)] + values[Math.floor(count / 2)]) / 2];
    }));
    console.log(JSON.stringify({ path, profile, cpuSlowdown: 4, median, samples }));
  }
} finally {
  socket?.close();
  browser.kill();
  await closed;
  if (dirname(absolute(directory)) === absolute(tmpdir())) {
    await rm(directory, { recursive: true, force: true, maxRetries: 6, retryDelay: 400 });
  }
}
