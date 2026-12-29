import assert from 'node:assert/strict';
import { localResources, withLocalSite } from './local-fixture.mjs';

const sizes = [[320,568], [390,844], [568,320], [768,1024], [1024,768], [1440,900]];
const issues = [];
let visits = 0;

await withLocalSite(async ({browser, root, password, staffId, examples}) => {
  const page = await browser.newPage({ locale: 'en-US', reducedMotion: 'reduce' });
  page.setDefaultTimeout(30000);
  page.on('pageerror', error => issues.push(new URL(page.url()).pathname + ' ' + error.message));
  await page.route('**/*', localResources(root));

  async function visit(path, label = path) {
    try {
      const response = await page.goto(root + path);
      assert.equal(response.status(), 200);
      assert.ok(new URL(page.url()).pathname === path.split('?')[0], 'Unexpected redirect on ' + label);
      await page.evaluate(() => document.fonts.ready);
      for (const [width, height] of sizes) {
        await page.setViewportSize({width, height});
        const flags = await page.evaluate(async () => {
          await new Promise(done => requestAnimationFrame(() => requestAnimationFrame(done)));
          const flags = [];
          const overflow = document.documentElement.scrollWidth - innerWidth;
          if (overflow > 1) flags.push('page exceeds width by ' + overflow + 'px');
          if (/[\u0980-\u09ff]/u.test(document.body.innerText)) flags.push('non-English content');
          if (location.pathname === '/' && document.querySelector('canvas,video')) flags.push('removed media');
          const icon = document.querySelector('#cookie-open-details');
          const menu = document.querySelector('#mobile-menu-toggle');
          if (icon && menu && menu.getBoundingClientRect().width) {
            const logo = document.querySelector('#header-pill img').getBoundingClientRect();
            const bounds = icon.getBoundingClientRect();
            if (bounds.left < logo.right - 1 || bounds.right > menu.getBoundingClientRect().left + 1) flags.push('cookie button overlap');
          }
          for (const node of document.querySelectorAll('button, .hero-action, .fw-btn, .fw-link, .legal-button, .portal-button, .fw-home h2')) {
            if (node.clientWidth && node.scrollWidth > node.clientWidth + 3 && getComputedStyle(node).overflowX === 'hidden') {
              flags.push('clipped control ' + node.textContent.trim().slice(0, 34));
            }
          }
          return flags;
        });
        for (const flag of flags) issues.push(label + ' at ' + width + 'px ' + flag);
      }
      visits++;
      console.log('Checked', label);
    } catch (error) {
      issues.push(label + ' ' + error.message.replaceAll(path, label).slice(0, 160));
    }
  }

  async function login(portal, role) {
    await page.context().clearCookies();
    await page.goto(root + '/' + portal + '/login');
    await page.locator('input[name=email]').fill(role + '@example.test');
    await page.locator('input[name=password]').fill(password);
    await page.locator('[data-portal-login] button[type=submit]').click();
    await page.waitForURL(root + '/' + (portal === 'admin' ? 'admin/dashboard' : portal));
  }

  const sitemap = await page.request.get(root + '/sitemap.xml');
  assert.ok(sitemap.ok());
  const paths = new Set([...((await sitemap.text()).matchAll(/<loc>(.*?)<\/loc>/g))].map(match => new URL(match[1]).pathname));
  assert.ok(paths.size >= 30);
  for (const path of ['/collaboration?for=brands', '/cookie-preferences', '/privacy', '/terms', '/forgot-password', '/admin/login',
    '/client/login', '/client/signup', '/partner/login', '/partner/signup', '/influencer/login', '/influencer/signup']) paths.add(path);
  for (const path of paths) await visit(path);
  await visit('/reset-password/' + examples.reset + '?email=client%40example.test', 'Password reset');
  await visit('/onboarding/' + examples.invitation, 'Client verification');
  await visit('/invoices/shared/' + examples.share, 'Shared invoice');

  for (const portal of ['client','partner','influencer']) {
    await login(portal, portal === 'partner' ? 'business_partner' : portal);
    await visit('/' + portal);
    await visit('/' + portal + '/security');
    if (portal === 'client') {
      await visit('/client/work');
      await visit('/client/invoices');
      await visit('/client/work/tasks/' + examples.task);
      await visit('/client/invoices/' + examples.invoice);
    }
  }

  await login('admin', 'admin');
  await page.goto(root + '/admin/god-mode');
  const master = page.locator('#control-master button');
  if (await master.getAttribute('aria-checked') === 'false') await master.click();
  await page.locator('#control-master button[aria-checked=true]').waitFor();
  for (const section of ['god-mode', 'dashboard', 'staff/' + staffId + '/access-review', 'staff', 'staff/invite',
    'users', 'clients', 'creators', 'subscribers', 'traffic', 'traffic/visitors', 'logs/activity', 'logs/login-history',
    'logs/system', 'onboarding', 'notifications', 'settings', 'governance/runbook', 'profile', 'security', 'work',
    'work/tasks', 'work/notifications', 'work/presence/settings', 'work/projects/create', 'finance', 'finance/income',
    'finance/expenses', 'finance/pending', 'finance/reports', 'finance/journals', 'finance/periods', 'finance/bank',
    'invoices', 'invoices/create', 'invoice-templates', 'invoice-templates/standard/edit', 'invoice-drafts',
    'clients/access', 'clients/partner-access', 'creators/access', 'strategy-calls', 'strategy-calls/' + examples.call,
    'creators/' + examples.creator, 'work/projects/' + examples.project, 'work/projects/' + examples.project + '/tasks/create',
    'work/tasks/' + examples.task, 'work/tasks/' + examples.task + '/subtasks/create', 'work/tasks/' + examples.task + '/schedule',
    'work/tasks?view=board', 'work/tasks?view=calendar', 'work/tasks?view=mine',
    'invoices/' + examples.invoice, 'invoices/create?entry_type=expense', 'invoice-drafts/' + examples.draft + '/edit',
    'invoice-drafts/' + examples.draft + '/preview', 'invoice-drafts/' + examples.draft + '/conflicts/' + examples.conflict,
    'god-settings/reauth']) {
    await visit('/admin/' + section);
  }
  await page.locator('#god-reauth-password').fill(password);
  await page.locator('form:has(#god-reauth-password) button[type=submit]').click();
  await page.waitForURL(root + '/admin/god-settings');
  await visit('/admin/god-settings');

  const template = '/admin/invoice-templates/standard';
  await page.goto(root + template + '/edit');
  await page.locator('#template-terms').fill('Payment is due within 14 days.');
  await page.getByRole('button', {name: 'Preview revision'}).click();
  await page.waitForURL(root + template + '/preview/*');
  await visit(new URL(page.url()).pathname, 'Invoice template preview');
  await page.getByRole('button', {name: 'Publish revision'}).click();
  await page.waitForURL(root + template + '/revisions/*');
  await visit(new URL(page.url()).pathname, 'Invoice template revision');

  await login('admin', 'staff');
  for (const section of ['dashboard', 'clients', 'profile', 'security']) await visit('/admin/' + section);
  for (const section of ['god-mode', 'creators', 'finance']) {
    assert.equal((await page.request.get(root + '/admin/' + section)).status(), 403);
  }
}, { records: true });

console.log(visits + ' page visits, ' + sizes.length + ' sizes each. ' + issues.length + ' issues.');
for (const issue of issues) console.log('Issue', issue);
assert.deepEqual(issues, []);
