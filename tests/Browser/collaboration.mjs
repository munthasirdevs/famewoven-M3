import assert from 'node:assert/strict';
import { withLocalSite } from './local-fixture.mjs';

await withLocalSite(async ({browser, root}) => {
  const page = await browser.newPage({viewport:{width:390,height:844}, isMobile:true, hasTouch:true, locale:'en-US'});
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  page.setDefaultTimeout(45000);
  await page.route('**/*', route => new URL(route.request().url()).origin === root ? route.continue() : route.abort());
  await page.goto(root + '/creators', {waitUntil:'domcontentloaded'});
  assert.equal(page.url(),root + '/collaboration');
  assert.equal(await page.locator('#site-loader').count(), 0);
  const examples = [
    ['creator','influencer',{handle:'@sample',follower_count:'1200', profile_link:'https://x.com/sample',rate_dedicated_post:'430'}],
    ['brand','client',{company_name:'Sample company',phone:'5550100',details:'We make drawing software for design teams.'}],
  ];
  for (const [kind,portal,extra] of examples) {
    if (kind === 'brand') {
      await page.goto(root+'/');
      await page.locator('#final-cta a').first().click();
      await page.waitForURL(root + '/collaboration?for=brands');
    }
    const form = page.locator('[data-collaboration-form]');
    assert.equal(await form.getAttribute('action'), root+'/collaboration/'+kind);
    assert.equal(await page.locator('.brief-lead .fw-link').getAttribute('href'), root+'/'+portal+'/login');
    const name = 'Browser ' + kind;
    const email = kind+'-applicant@example.test';
    for (const [field,value] of Object.entries({name,email,...extra})) await form.locator('[name="'+field+'"]').fill(value);
    if (kind === 'creator') {
      await form.locator('[name=preferred_contact]').selectOption('Other');
      await form.locator('[name=preferred_contact_other]').fill('Signal');
      await form.locator('[value=AI]').check();
    }
    assert.equal(await form.evaluate(el=>el.reportValidity()), true);
    const sent = page.waitForResponse(r=>r.request().method()==='POST' && r.url()===root+'/collaboration/'+kind);
    await form.locator('[type=submit]').click();
    const response = await sent;
    assert.equal(response.status(),200);
    await page.waitForURL(root+'/'+portal+'/signup');
    assert.equal(await page.locator('[name=name]').inputValue(), name);
    assert.equal(await page.locator('[name=email]').inputValue(), email);
    assert.ok(await page.locator('.portal-context').isVisible());
    await page.locator('.portal-button').click();
    await page.locator('.portal-notice').waitFor();
    assert.match(await page.locator('.portal-notice').textContent(),/email with the next step/);
    await page.locator('.portal-meta a').click();
    await page.waitForURL(root+'/'+portal+'/login');
    assert.ok(await page.locator('[data-portal-login]').isVisible());
    console.log(kind+' application, signup prefill, verification request and login links passed.');
  }
  assert.deepEqual(errors,[]);
}, {sessionDriver:'file'});
