import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { resolve, sep } from 'node:path';
import { chromium } from 'playwright-core';

const pages = JSON.parse(execFileSync('php', ['-d', 'opcache.enable_cli=1', 'tests/Browser/render.php'], {
  env: {
    ...process.env, APP_ENV: 'testing', APP_URL: 'http://localhost', DB_CONNECTION: 'sqlite',
    APP_KEY: 'base64:' + randomBytes(32).toString('base64'), DB_DATABASE: ':memory:', DB_URL: '',
    SESSION_DRIVER: 'array', CACHE_STORE: 'array', MAIL_MAILER: 'array', QUEUE_CONNECTION: 'sync',
  },
  maxBuffer: 5000000,
}));
const browser = await chromium.launch(process.env.CHROME_EXECUTABLE
  ? { executablePath: process.env.CHROME_EXECUTABLE } : { channel: 'chrome' });
try {
  const page = await browser.newPage({ reducedMotion: 'reduce' });
  page.setDefaultTimeout(15000);
  const requests = [];
  let status = 500;
  let savedChoice = null;
  let persistCookie = true;
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.route('**/*', async route => {
    const req = route.request();
    const { hostname, pathname } = new URL(req.url());
    if (hostname !== 'localhost') return route.abort();
    if (pathname === '/privacy/analytics-preference') {
      if (req.method() === 'GET') return route.fulfill({ json: { choice: savedChoice, blocked: false } });
      const { choice } = req.postDataJSON();
      if (persistCookie) savedChoice = choice;
      return route.fulfill({ json: { choice, audit_recorded: true } });
    }
    if (pathname === '/privacy/analytics-delete') {
      savedChoice = 'essential';
      return route.fulfill({ json: { status: 'fulfilled', records_deleted: 0 } });
    }
    if (req.method() === 'POST') {
      if (['/contact', '/collaboration/creator'].includes(pathname)) {
        requests.push(req.postData());
        if (status === 0) return route.abort();
        return route.fulfill({ status, json: { success: status === 200, ticket: 'Example' } });
      }
      return route.abort();
    }
    if (pathname === '/collaboration' && new URL(req.url()).searchParams.get('for') === 'brands') {
      return route.fulfill({contentType:'text/html', body:pages['/collaboration?for=brands']});
    }
    if (pages[pathname]) return route.fulfill({ contentType: 'text/html', body: pages[pathname] });
    const file = resolve('public', '.' + pathname);
    if (file.startsWith(resolve('public') + sep) && /\.(css|js|woff2|webp|png|jpeg)$/.test(file)) {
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
  for (const [width, height] of [[320, 568], [390, 844], [568, 320], [768, 1024], [820, 1180], [1024, 768], [1100, 720], [1440, 900]]) {
    await page.setViewportSize({ width, height });
    await page.goto('http://localhost/');
    await page.locator('#cookie-open-details').waitFor({ state: 'visible' });
    if (width < 1024) {
      const icon = await page.locator('#header-pill #cookie-open-details').boundingBox();
      const logo = await page.locator('#header-pill img').first().boundingBox();
      const menu = await page.locator('#mobile-menu-toggle').boundingBox();
      assert.ok(icon.width >= 44 && logo.x + logo.width <= icon.x && icon.x + icon.width <= menu.x + 1);
    }
    if (process.env.FW_SHOTS) {
      await page.screenshot({path: resolve(process.env.FW_SHOTS, 'hero-'+width+'.jpg'), quality: 85});
    }
    assert.equal(await page.locator('#cookie-consent-modal, #scroll-progress, .cta-pill, #weave-thread-path').count(), 0);
    assert.equal(await page.locator('.weave-step-card').count(), 4);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'Overflow at ' + width);
    assert.equal(await page.locator('video, #brand-video-section, #problem-section, #vetting-section').count(), 0);
    await page.evaluate(() => document.fonts.ready);
    const clipped = await page.evaluate(() => [...document.querySelectorAll('.fw-block, .fw-footer>div, .fw-home :is(h2,h3,button,output), .fw-picks label')]
      .filter(el => el.scrollWidth > el.clientWidth + 2 && el.clientWidth > 0)
      .map(el => el.className + ' ' + el.textContent.trim().slice(0,22)));
    assert.deepEqual(clipped, [], 'Clipped content at ' + width + ': ' + clipped);
    assert.equal(await page.locator('#hero-ctas a').first().getAttribute('href'), '#pricing');
    assert.equal(new URL(await page.locator('#hero-ctas a').last().getAttribute('href')).pathname, '/work');
    await page.locator('#hero-ctas a').first().click();
    await page.waitForURL('**/#pricing');
    await page.locator('.fw-frequency label').last().click();
    await page.locator('.fw-picks').first().locator('label').last().click();
    await page.locator('.fw-picks').last().locator('label').last().click();
    await page.locator('#distribution').press('ArrowRight');
    assert.equal(await page.locator('#creator-count').textContent(), '5 creators');
    assert.equal(await page.locator('#estimate-total').textContent(), '$4,050');
    assert.equal(await page.locator('#estimate-period').textContent(), 'per month');
    await page.locator('#launch-planner button').click({trial: true});
    if (process.env.FW_SHOTS) {
      for (const [name,selector] of Object.entries({planner: '#pricing', system: '#weave-system-section', audience: '#final-cta', footer: '.fw-footer', studies:'#featured-work'})) {
        const el = page.locator(selector);
        await el.evaluate(node => node.scrollIntoView({ block: 'center', behavior: 'instant' }));
        await page.waitForTimeout(130);
        await page.screenshot({path: resolve(process.env.FW_SHOTS, name+'-'+width+'.jpg'), quality: 82});
      }
    }
    const links = page.locator('#hero-ctas a');
    assert.equal(await links.count(), 2);
    for (const link of await links.all()) {
      await link.evaluate(el => el.scrollIntoView({block: 'center', behavior: 'instant'}));
      await link.click({ trial: true });
    }
    await page.evaluate(() => window.scrollTo({top: 0, behavior: 'instant'}));
    await page.locator('#cookie-open-details').click();
    await page.waitForURL('http://localhost/cookie-preferences');
    assert.equal(await page.locator('#cookie-open-details').count(), 0);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    await page.locator('#cookie-page-save').click({ trial: true });
  }
  console.log('Home actions, launch planner, mobile layouts and cookie preferences passed at eight sizes.');
  await page.setViewportSize({width: 390, height: 844});
  const feedback = page.locator('#cookie-page-feedback');
  for (const choice of ['essential', 'analytics']) {
    await page.locator('input[value="' + choice + '"]').check();
    await page.locator('#cookie-page-save').click();
    await page.getByText('Your preferences have been saved.', { exact: true }).waitFor();
    assert.equal(savedChoice, choice);
  }
  await page.locator('#cookie-page-erase').click();
  await page.locator('#cookie-erase-feedback').filter({ hasText: 'erased' }).waitFor();
  assert.equal(await page.locator('[name=cookie-page-choice]:checked').inputValue(), 'essential');
  persistCookie = false;
  await page.locator('input[value=analytics]').check();
  await page.locator('#cookie-page-save').click();
  await page.locator('#cookie-page-feedback[data-state=error]').waitFor();
  assert.match(await feedback.textContent(), /could not be confirmed/);
  assert.equal(await page.locator('[name=cookie-page-choice]:checked').inputValue(), 'essential');
  console.log('Save confirmation requires a matching readback. Erasure returns to essential only.');
  await page.setViewportSize({width:1440,height:900});
  await page.goto('http://localhost/services');
  const trigger = page.locator('#nav-services-trigger');
  const menu = page.locator('#services-mega-menu');
  assert.ok(await menu.locator('a[href$="/work/heygen"]').getByText('Featured campaign').count());
  await trigger.hover();
  assert.equal(await trigger.getAttribute('aria-expanded'), 'true');
  await trigger.click();
  await page.mouse.move(40, 700);
  await page.waitForTimeout(300);
  assert.equal(await trigger.getAttribute('aria-expanded'), 'true');
  await page.keyboard.press('Escape');
  assert.equal(await trigger.getAttribute('aria-expanded'), 'false');
  assert.equal(await menu.evaluate(el=>el.inert), true);
  await trigger.press('ArrowDown');
  assert.ok(await menu.evaluate(el=>el.contains(document.activeElement)));
  await page.keyboard.press('Escape');
  for (const [path, name] of [['services','services'],['work','work'],['collaboration','creators'],['collaboration?for=brands','brands'],['insights','insights'],['contact','contact']]) {
    await page.goto('http://localhost/' + path);
    await page.evaluate(()=>document.fonts.ready);
    for (const [width,height] of [[320,568],[390,844],[568,320],[768,1024],[820,1180],[1024,768],[1440,900]]) {
      await page.setViewportSize({width,height});
      await page.evaluate(()=>new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(done))));
      const clipped = await page.evaluate(() => [...document.querySelectorAll('h1,h2,h3,main button,.brief-field,.fw-btn,.brief-switch,.work-feature,.studio-line,.fw-signature,#header-pill')]
        .filter(el=>el.clientWidth && el.scrollWidth > el.clientWidth+2)
        .map(el=>el.tagName + ' ' + el.className + ' ' + el.textContent.trim().slice(0,22)));
      assert.deepEqual(clipped, [], name+' '+width+'px clipped content: '+clipped);
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);
      if (process.env.FW_SHOTS && [390,1440].includes(width)) {
        await page.screenshot({path:resolve(process.env.FW_SHOTS,'new-'+name+'-'+width+'.jpg'),quality:84});
        if (name === 'brands') {
          await page.evaluate(()=>window.scrollTo({top:document.body.scrollHeight,behavior:'instant'}));
          await page.waitForTimeout(380);
          await page.screenshot({path:resolve(process.env.FW_SHOTS,'new-footer-'+width+'.jpg'),quality:84});
          await page.evaluate(()=>window.scrollTo({top:0,behavior:'instant'}));
        }
      }
    }
    if (name === 'contact') {
      const phone = page.locator('main a[href^="tel:"]');
      assert.match(await phone.getAttribute('href'), /^tel:\+?\d+$/);
      await phone.click({trial:true});
    } else if (name === 'creators') {
      const preferred = page.locator('[name=preferred_contact]');
      const custom = page.locator('[name=preferred_contact_other]');
      await preferred.selectOption('Other');
      assert.ok(await custom.isVisible());
      assert.equal(await custom.evaluate(el => el.required && !el.disabled), true);
      await preferred.selectOption('Email');
      assert.ok(await custom.isDisabled());
    } else if (name === 'services') {
      assert.equal(await page.locator('.service-card').count(),14);
      await page.locator('[data-filter="launch"]').click();
      assert.equal(await page.locator('.service-card:visible').count(),4);
    } else if (name === 'work') {
      await page.getByLabel('Next campaign').click();
      assert.equal(await page.locator('.work-feature:visible h2').textContent(),'HeyGen');
      await page.getByLabel('Previous campaign').click();
      assert.equal(await page.locator('.work-feature:visible h2').textContent(),'ImagineArt');
      await page.locator('[data-filter="video"]').click();
      assert.equal(await page.locator('.case-study-card:visible').count(),2);
    }
  }
  console.log('Six redesigned views at seven sizes, navigation, work gallery and service filters passed.');
  await page.goto('http://localhost/insights');
  for (const [filter, expected] of [['strategy', 2], ['whitelisting', 1], ['attribution', 2], ['all', 5]]) {
    await page.locator('[data-filter="' + filter + '"]').click();
    assert.equal(await page.locator('.insight-card:visible').count(), expected);
  }
  await page.goBack();
  assert.equal(await page.locator('.insight-card:visible').count(), 2);
  for (const [path, id, prefix] of [['contact', 'strategy-call-form', 'strategy-call'], ['collaboration', 'creator-apply-form', 'creator-form']]) {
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
  const details = Object.keys(pages).filter(path => /^\/(services|insights|work)\//.test(path));
  assert.ok(details.length >= 27);
  for (const path of details) {
    await page.goto('http://localhost' + path);
    await page.evaluate(()=>document.fonts.ready);
    for (const [width,height] of [[320,568],[390,844],[568,320],[768,1024],[1024,768],[1440,900]]) {
      await page.setViewportSize({width,height});
      const clipped = await page.evaluate(() => {
        const results = [...document.querySelectorAll('main h1, main h2, main button, .fw-signature')]
          .filter(el=>el.clientWidth && el.scrollWidth>el.clientWidth+2)
          .map(el=>el.textContent.trim().slice(0,40));
        if (document.documentElement.scrollWidth>innerWidth+1) results.push('page overflow');
        return results;
      });
      assert.deepEqual(clipped, [], path + ' ' + width + 'px: ' + clipped);
    }
  }
  console.log(details.length+' service, case study and insight detail pages passed at six sizes.');
  assert.deepEqual(errors, []);
  console.log('Insight categories and Back work. Each inquiry action sent one POST and retained its ID across simulated errors.');
} finally {
  await browser.close();
}
