import assert from 'node:assert/strict';
import { execFileSync, spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { existsSync, mkdtempSync, rmdirSync, unlinkSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { setTimeout as pause } from 'node:timers/promises';
import { chromium } from 'playwright-core';

const socket = createServer().listen(0, '127.0.0.1');
await once(socket, 'listening');
const port = socket.address().port;
socket.close();
const root = 'http://localhost:' + port;
const dir = mkdtempSync(join(tmpdir(), 'famewoven-login-'));
const db = join(dir, 'test.sqlite');
writeFileSync(db, '');
const env = {
  ...process.env, APP_ENV: 'testing', APP_DEBUG: 'false', APP_URL: root,
  APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
  APP_CONFIG_CACHE: join(dir, 'empty.php'), DB_CONNECTION: 'sqlite', DB_DATABASE: db, DB_URL: '',
  SESSION_DRIVER: 'database', CACHE_STORE: 'database', SESSION_BLOCK_STORE: 'database',
  SESSION_SECURE_COOKIE: 'false', SESSION_COOKIE: 'smoke_' + port, QUEUE_CONNECTION: 'sync',
  MAIL_MAILER: 'array', GOOGLE_AUTH_ENABLED: 'true', GOOGLE_CLIENT_ID: 'test.apps.googleusercontent.com',
  GOOGLE_CLIENT_SECRET: 'fixture-only', GOOGLE_REDIRECT_URI: root + '/auth/google/callback',
  AUTH_AUTHENTICATOR_ENROLLMENT: 'true', AUTH_PASSKEY_ENROLLMENT: 'true',
};
let server;
let browser;
try {
  execFileSync('php', ['-r', String.raw`
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (!$app->environment('testing') || config('database.default') !== 'sqlite'
      || config('database.connections.sqlite.database') !== getenv('DB_DATABASE')
      || config('database.connections.sqlite.url') || config('mail.default') !== 'array') {
        throw new RuntimeException('The browser check requires the isolated SQLite fixture.');
    }
    \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
    \App\Models\GodSettingPolicy::updateOrCreate(['policy_key' => 'page_availability'], [
        'category' => 'availability', 'value' => json_encode(['google_sign_in' => true]), 'version' => 1,
    ]);
    \App\Models\User::factory()->create(['role' => 'client', 'status' => 'active', 'email' => 'smoke@example.test']);
  `], { env, windowsHide: true });
  server = spawn('php', ['-S', '127.0.0.1:' + port, resolve('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
    { cwd: resolve('public'), env, windowsHide: true, stdio: 'ignore' });
  browser = await chromium.launch({ channel: 'chrome' });
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, locale: 'en-US' });
  page.setDefaultTimeout(20000);
  page.on('request', request => {
    if (request.method() === 'POST' && request.isNavigationRequest() && request.headers().origin !== root) {
      errors.push('Missing same-origin form submission on ' + new URL(request.url()).pathname);
    }
  });
  page.on('response', response => {
    if (response.status() >= 400) console.log(response.status(), new URL(response.url()).pathname);
  });
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.route('**/*', async route => {
    const target = new URL(route.request().url());
    if (target.origin === root && target.pathname === '/auth/google/client/redirect') {
      const start = await route.fetch({ maxRedirects: 0 });
      assert.equal(start.status(), 302);
      const provider = new URL(start.headers().location);
      assert.equal(provider.origin, 'https://accounts.google.com');
      assert.equal(provider.searchParams.get('redirect_uri'), root + '/auth/google/callback');
      assert.equal(provider.searchParams.get('code_challenge_method'), 'S256');
      const state = provider.searchParams.get('state');
      // Keep the test browser local even when Chromium follows redirects internally.
      return route.fulfill({ contentType: 'text/html', body:
        '<a href="' + root + '/auth/google/callback?error=access_denied&amp;state=' + state + '">Cancel</a>' });
    }
    if (target.origin === root) return route.continue();
    return route.abort();
  });
  const cdp = await page.context().newCDPSession(page);
  await cdp.send('WebAuthn.enable');
  await cdp.send('WebAuthn.addVirtualAuthenticator', { options: {
    protocol: 'ctap2', transport: 'internal', hasResidentKey: true, hasUserVerification: true,
    isUserVerified: true, automaticPresenceSimulation: true,
  } });
  for (const portal of ['admin', 'partner', 'influencer', 'client']) {
    const response = await page.goto(root + '/' + portal + '/login');
    assert.equal(response.status(), 200);
    assert.equal(await page.locator('html').getAttribute('lang'), 'en');
    assert.equal(await page.locator('input[name=password]').isVisible(), true);
    assert.equal(await page.getByRole('link', { name: 'Sign in with Google' }).isVisible(), true);
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
  }
  await page.getByRole('link', { name: 'Sign in with Google' }).click();
  await page.getByText('Cancel', { exact: true }).click();
  await page.getByText('Google authorization was cancelled or incomplete.').waitFor();
  console.log('Google request and cancellation verified.');
  const passwordLogin = async () => {
    await page.fill('[name=email]', 'smoke@example.test');
    await page.fill('[name=password]', 'password');
    await page.click('[data-submit-button]');
  };
  await passwordLogin();
  await page.waitForURL(root + '/client');
  console.log('Password login verified.');
  await page.goto(root + '/client/security');
  await page.selectOption('[name=operation]', 'passkey');
  await page.fill('[name=password]', 'password');
  await page.click('.method-form [type=submit]');
  await page.click('[data-passkey-action]');
  await page.getByText('Save your recovery codes', { exact: true }).first().waitFor();
  assert.equal(await page.locator('code').count(), 10);
  console.log('Passkey and recovery setup verified.');
  await page.getByText('I saved my codes').click();
  await page.selectOption('[name=operation]', 'authenticator');
  await page.fill('[name=password]', 'password');
  await page.click('[data-passkey-action]');
  await page.locator('[name=setup_code]').waitFor();
  assert.ok(await page.locator('img[alt="Authenticator setup QR code"]').evaluate(img => img.complete && img.naturalWidth > 0));
  const code = execFileSync('php', ['-r', String.raw`require 'vendor/autoload.php';
    echo \OTPHP\TOTP::createFromSecret(trim(stream_get_contents(STDIN)), new \Symfony\Component\Clock\NativeClock())->now();`],
    { env, windowsHide: true, input: await page.locator('code').textContent(), encoding: 'utf8' });
  await page.fill('[name=setup_code]', code);
  await page.click('button[type=submit], form.portal-form button');
  await page.waitForURL(root + '/client/security');
  await page.getByText('Authenticator app enabled.', { exact: false }).first().waitFor();
  await page.context().clearCookies();
  await page.goto(root + '/client/login');
  await passwordLogin();
  await page.waitForURL(root + '/auth/mfa');
  await page.click('[data-mfa-start]');
  await page.waitForURL(root + '/client');
  assert.deepEqual(errors, []);
  console.log('All portal logins rendered. Google cancellation, password login, passkey setup, local QR enrollment and passkey sign-in passed.');
} finally {
  await browser?.close();
  if (server && server.exitCode === null) {
    const ended = once(server, 'exit');
    server.kill();
    await ended;
    await pause(100);
  }
  for (const path of [db, db + '-wal', db + '-shm', db + '-journal']) {
    if (existsSync(path)) unlinkSync(path);
  }
  rmdirSync(dir);
}
