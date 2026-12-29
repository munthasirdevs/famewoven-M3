import { execFileSync, spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { mkdirSync, mkdtempSync, realpathSync, rmSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { basename, dirname, join, resolve, sep } from 'node:path';
import { setTimeout as pause } from 'node:timers/promises';
import { chromium } from 'playwright-core';

// Serve the production assets from disk. The single PHP worker handles the real
// pages and all session, consent and inquiry requests on both local origins.
export const localResources = origin => route => {
  const url = new URL(route.request().url());
  if (url.origin !== origin) return route.abort();
  const asset = resolve('public', '.' + url.pathname);
  if (/^\/(css|images|js|fonts)\/[a-zA-Z_0-9./-]+\.(css|js|webp|woff2|png|jpeg)$/.test(url.pathname)
    && asset.startsWith(resolve('public') + sep)) return route.fulfill({ path:asset });
  return route.continue();
};

// Use a random loopback port while APP_URL retains the default development port.
export async function withLocalSite(test, { records = false, sessionDriver = 'database' } = {}) {
  const socket = createServer().listen(0, '127.0.0.1');
  await once(socket, 'listening');
  const port = socket.address().port;
  socket.close();
  const root = 'http://127.0.0.1:' + port;
  const tempRoot = realpathSync(tmpdir());
  const dir = mkdtempSync(join(tempRoot, 'famewoven-browser-'));
  for (const subdir of ['framework/views', 'framework/sessions', 'logs']) {
    mkdirSync(join(dir, subdir), {recursive: true});
  }
  const db = join(dir, 'test.sqlite');
  writeFileSync(db, '');
  const password = randomBytes(20).toString('hex');
  const env = {
    ...process.env, APP_ENV: 'local', APP_DEBUG: 'false', APP_URL: 'http://localhost:8000', APP_TRUSTED_ORIGINS: '',
    BCRYPT_ROUNDS: '4', FW_BROWSER_FIXTURE_PASSWORD: password, FW_BROWSER_RECORDS: records ? '1' : '0',
    APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
    APP_CONFIG_CACHE: join(dir, 'empty.php'), DB_CONNECTION: 'sqlite', DB_DATABASE: db, DB_URL: '',
    SESSION_DRIVER: sessionDriver, CACHE_STORE: 'database', SESSION_BLOCK_STORE: 'database',
    LARAVEL_STORAGE_PATH: dir, VIEW_COMPILED_PATH: join(dir, 'framework/views'),
    SESSION_SECURE_COOKIE: 'false', SESSION_COOKIE: 'smoke_' + port, QUEUE_CONNECTION: 'sync',
    MAIL_MAILER: 'array', GOOGLE_AUTH_ENABLED: 'false',
  };
  let server;
  let browser;
  try {
    const bootstrap = execFileSync('php', ['-d', 'opcache.enable_cli=1', '-r', String.raw`
      require 'vendor/autoload.php';
      $app = require 'bootstrap/app.php';
      $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
      if (!$app->environment('local') || config('database.default') !== 'sqlite'
        || config('database.connections.sqlite.database') !== getenv('DB_DATABASE')
        || config('database.connections.sqlite.url') || config('mail.default') !== 'array') {
          throw new RuntimeException('The browser check requires the isolated SQLite fixture.');
      }
      \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
      foreach (['admin', 'client', 'business_partner', 'influencer', 'staff'] as $role) {
          $users[$role] = \App\Models\User::factory()->create([
              'name' => 'Browser Fixture', 'email' => $role.'@example.test',
              'role' => $role, 'status' => 'active', 'password' => password_hash(getenv('FW_BROWSER_FIXTURE_PASSWORD'), PASSWORD_BCRYPT, ['cost' => 4]),
              'staff_pages' => $role === 'staff' ? ['clients'] : null,
          ]);
      }
      $examples = getenv('FW_BROWSER_RECORDS') === '1' ? require 'tests/Browser/records.php' : [];
      echo json_encode(['staffId' => $users['staff']->id, 'examples' => $examples], JSON_THROW_ON_ERROR);
    `], { env, windowsHide: true, encoding: 'utf8' }).trim();
    const {staffId, examples} = JSON.parse(bootstrap);
    server = spawn('php', ['-d', 'opcache.enable_cli=1', '-d', 'opcache.validate_timestamps=0', '-S', '127.0.0.1:' + port, resolve('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
      { cwd: resolve('public'), env, windowsHide: true, stdio: 'ignore' });
    // Process creation can complete before PHP binds the port on a cold start.
    // Probe a local static file so the first page still has a fresh session.
    const deadline = Date.now() + 60000;
    while (true) {
      if (server.exitCode !== null) throw new Error('The isolated PHP test server exited before startup.');
      const response = await fetch(root + '/css/fonts.css', {
        method: 'HEAD', redirect: 'manual', signal: AbortSignal.timeout(3000),
      }).catch(() => null);
      if (response?.ok) break;
      if (Date.now() >= deadline) throw new Error('The local test server did not become ready.');
      await pause(200);
    }
    browser = await chromium.launch({ channel: 'chrome' });
    await test({browser, root, password, staffId, examples, sessionCookie: env.SESSION_COOKIE});
  } finally {
    await browser?.close();
    if (server && server.exitCode === null) {
      const ended = once(server, 'exit');
      server.kill();
      await ended;
      await pause(100);
    }
    if (realpathSync(dir) !== dir || dirname(dir) !== tempRoot || !basename(dir).startsWith('famewoven-browser-')) {
      throw new Error('Temporary browser directory changed during the test.');
    }
    rmSync(dir, {recursive: true, maxRetries: 3});
  }
}
