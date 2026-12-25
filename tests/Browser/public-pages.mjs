import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { resolve, sep } from 'node:path';
import { chromium } from 'playwright-core';

const pages = JSON.parse(execFileSync('php', ['tests/Browser/render.php'], {
  env: {
    ...process.env, APP_ENV: 'testing', APP_URL: 'http://localhost', DB_CONNECTION: 'sqlite',
    APP_KEY: 'base64:' + randomBytes(32).toString('base64'), DB_DATABASE: ':memory:', DB_URL: '',
    SESSION_DRIVER: 'array', CACHE_STORE: 'array', MAIL_MAILER: 'array', QUEUE_CONNECTION: 'sync',
  },
  maxBuffer: 5000000,
}));
const browser = await chromium.launch(process.env.DOCUMENT_PDF_BROWSER
  ? { executablePath: process.env.DOCUMENT_PDF_BROWSER } : { channel: 'chrome' });
try {
  const page = await browser.newPage({ reducedMotion: 'reduce' });
  page.setDefaultTimeout(5000);
  const requests = [];
  let status = 500;
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.route('**/*', async route => {
    const req = route.request();
    const { hostname, pathname } = new URL(req.url());
    if (hostname !== 'localhost') return route.abort();
    if (req.method() === 'POST') {
      if (pathname.startsWith('/privacy/')) return route.fulfill({ json: { choice: 'essential' } });
      if (['/contact', '/creators'].includes(pathname)) {
        requests.push(req.postData());
        if (status === 0) return route.abort();
        return route.fulfill({ status, json: { success: status === 200, ticket: 'Example' } });
      }
      return route.abort();
    }
    if (pages[pathname]) return route.fulfill({ contentType: 'text/html', body: pages[pathname] });
    const file = resolve('public', '.' + pathname);
    if (file.startsWith(resolve('public') + sep) && /\.(css|js|woff2)$/.test(file)) {
      return route.fulfill({ path: file });
    }
    return route.abort();
  });
  await page.goto('http://localhost/about');
  await page.evaluate(() => document.fonts.ready);
  for (const width of [320, 360, 375, 390, 412, 430, 568, 600, 768, 1024]) {
    await page.setViewportSize({ width, height: 800 });
    for (const scale of [100, 200]) {
      const fits = await page.evaluate(percent => {
        document.documentElement.style.fontSize = percent + '%';
        return [...document.querySelectorAll('.about-hero__line')].every(line => line.scrollWidth <= line.clientWidth + 1);
      }, scale);
      assert.ok(fits, 'About heading overflow at ' + width + ' / ' + scale);
    }
  }
  console.log('About heading fits 10 widths at both text scales.');
  for (const [width, height] of [[320, 568], [390, 844], [568, 320], [1024, 768], [1100, 720], [1440, 900]]) {
    await page.setViewportSize({ width, height });
    await page.goto('http://localhost/');
    await page.locator('#cookie-consent-banner').waitFor({ state: 'visible' });
    await page.locator('#cookie-open-details').click();
    await page.locator('#cookie-consent-modal').waitFor({ state: 'visible' });
    await page.keyboard.press('Escape');
    await page.locator('#cookie-consent-modal').waitFor({ state: 'hidden' });
    for (const pending of [true, false]) {
      if (!pending) {
        await page.locator('#cookie-essential-only').click();
        await page.locator('#cookie-consent-banner').waitFor({ state: 'hidden' });
      }
      const links = page.locator('#hero-ctas a');
      assert.equal(await links.count(), 2);
      for (const link of await links.all()) {
        await link.evaluate(el => el.scrollIntoView({block: 'center', behavior: 'instant'}));
        await link.click({ trial: true });
      }
    }
  }
  console.log('Both home actions are reachable before and after consent at six sizes.');
  await page.goto('http://localhost/insights');
  for (const [filter, expected] of [['strategy', 2], ['whitelisting', 1], ['attribution', 2], ['all', 5]]) {
    await page.locator('[data-filter="' + filter + '"]').click();
    assert.equal(await page.locator('.insight-card:visible').count(), expected);
  }
  await page.goBack();
  assert.equal(await page.locator('.insight-card:visible').count(), 2);
  for (const [path, id, prefix] of [['contact', 'strategy-call-form', 'strategy-call'], ['creators', 'creator-apply-form', 'creator-form']]) {
    await page.goto('http://localhost/' + path);
    const form = page.locator('#' + id);
    for (status of [422, 429, 419, 500, 0, 200]) {
      const before = requests.length;
      await form.evaluate(el => { el.noValidate = true; el.requestSubmit(); });
      await page.locator('#' + prefix + (status === 200 ? '-success' : '-errors')).waitFor({ state: 'visible' });
      assert.equal(requests.length, before + 1);
    }
    const ids = requests.slice(-6).map(body => body.match(/name="submission_id"\s+([\w-]+)/)[1]);
    assert.equal(new Set(ids).size, 1);
  }
  assert.deepEqual(errors, []);
  console.log('Insight categories and Back work. Each inquiry action sent one POST and retained its ID across simulated errors.');
} finally {
  await browser.close();
}
