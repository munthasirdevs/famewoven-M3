import assert from 'node:assert/strict';
import { resolve } from 'node:path';
import { localResources, withLocalSite } from './local-fixture.mjs';

await withLocalSite(async ({ browser, root, password }) => {
  const page = await browser.newPage({ viewport: { width:390, height:844 }, reducedMotion:'reduce', locale:'en-US' });
  page.setDefaultTimeout(90000);
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.route('**/*', localResources(root));
  const go = async path => {
    const response = await page.goto(root + path);
    assert.equal(response.status(), 200, path);
    assert.equal(page.url(), root + path);
  };
  const input = name => page.locator('[name="' + name + '"]');
  const submit = () => page.locator('[data-portal-login] [type=submit]').click();
  const views = async (name) => {
    for (const [width, height] of [[1440,900],[1024,768],[820,1180],[768,1024],[320,690],[390,844]]) {
      await page.setViewportSize({width, height});
      await page.evaluate(() => document.fonts.ready);
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
      assert.ok(overflow <= 1, name + ' overflows by ' + overflow + ' at ' + width);
      if (process.env.FW_SHOTS && [1440,390].includes(width)) {
        await page.screenshot({path:resolve(process.env.FW_SHOTS,name+'-'+width+'.jpg'),quality:82});
      }
    }
    console.log(name + ' passed at six viewport widths.');
  };
  async function checkRates() {
    const rows = page.locator('[data-rate]');
    assert.equal(await rows.count(), 4);
    for (const row of await rows.all()) {
      const price = row.locator('[type=number]');
      const slider = row.locator('[type=range]');
      await price.fill('1025.73');
      assert.equal(await slider.inputValue(), '1025.73');
      await slider.press('ArrowLeft');
      assert.equal(await price.inputValue(), '1025.72');
      await slider.press('ArrowRight');
      assert.equal(await price.inputValue(), '1025.73');
      await slider.click();
      assert.ok(Number(await price.inputValue()) > 0);
      assert.equal(await slider.inputValue(), await price.inputValue());
      await row.locator('[data-clear-rate]').click();
      assert.equal(await price.inputValue(), '');
      assert.equal(await slider.inputValue(), '0');
    }
    await input('rate_currency').fill('EUR');
    assert.equal(await page.locator('[data-currency]').first().innerText(), 'EUR');
    console.log('All four rates passed exact typing, slider clicks, keyboard steps and clearing.');
  }
  await go('/collaboration');
  await page.locator('#site-loader').waitFor({state:'hidden'});
  await views('application');
  await checkRates();
  if (process.env.FW_SHOTS) {
    await input('rate_thread').fill('485.25');
    await page.locator('#creator-rates').evaluate(el => el.scrollIntoView({block:'start', behavior:'instant'}));
    await page.screenshot({path:resolve(process.env.FW_SHOTS,'rates-390.jpg'),quality:87});
  }
  await go('/influencer/login');
  assert.equal(await page.locator('.google-login').count(),0);
  await input('email').fill('influencer@example.test');
  await input('password').fill(password);
  await submit();
  await page.waitForURL(root + '/influencer');
  await input('handle').fill('@studio');
  await input('follower_count').fill('3278');
  await input('availability').selectOption('Open now');
  await checkRates();
  await input('rate_thread').fill('1345.78');
  await input('rate_repost').fill('0');
  await page.locator('.creator-editor button[type=submit]').click();
  await page.waitForSelector('.creator-welcome h2');
  await page.reload();
  assert.equal(await input('rate_thread').inputValue(),'1345.78');
  assert.equal(await input('rate_repost').inputValue(),'0.00');
  assert.equal(await input('rate_quote_post').inputValue(),'');
  assert.equal(await input('availability').inputValue(),'Open now');
  await views('creator-dashboard');
  await page.context().clearCookies();
  await go('/admin/login');
  await views('admin-login');
  assert.equal(await page.locator('.google-login').count(),0);
  await input('email').fill('admin@example.test');
  await input('password').fill('intentionally incorrect');
  await page.getByRole('button', {name:'Show password'}).click();
  assert.equal(await input('password').getAttribute('type'),'text');
  await page.getByRole('button', {name:'Hide password'}).click();
  assert.equal(await input('password').getAttribute('type'),'password');
  await input('remember').check();
  await submit();
  await page.locator('#portal-errors').waitFor();
  assert.equal(await input('password').inputValue(),'');
  assert.equal(await input('email').inputValue(),'admin@example.test');
  assert.ok(await input('remember').isChecked());
  await input('password').fill(password);
  await input('password').press('Enter');
  await page.waitForURL(root + '/admin/dashboard');
  console.log('Admin error, retry, password visibility, remember choice and keyboard login passed.');
  const inspect = async (name, expected) => {
    const chart = page.locator('[data-series="'+name+'"]');
    const tip = page.locator('#chart-readout');
    await chart.hover();
    await tip.waitFor({timeout:5000});
    for (const text of expected) assert.ok((await tip.textContent()).includes(text));
    await chart.press('Home');
    assert.equal(await chart.getAttribute('aria-valuenow'), '1');
    await chart.press('End');
    assert.equal(await chart.getAttribute('aria-valuenow'), await chart.getAttribute('aria-valuemax'));
    const rect = await tip.boundingBox();
    assert.ok(rect.x >= 0 && rect.x + rect.width <= page.viewportSize().width);
    await page.keyboard.press('Escape');
    assert.ok(await tip.isHidden());
    console.log(name + ' hover and keyboard details passed.');
  };
  await inspect('activity', ['Pipeline','Creator applications','Brand inquiries','Verified visits']);
  await page.setViewportSize({width:1440,height:900});
  const spark = page.locator('[data-spark-values]').first();
  assert.equal(JSON.parse(await spark.getAttribute('data-spark-values')).length, 7);
  await spark.hover();
  await page.locator('#chart-readout').waitFor({timeout:5000});
  console.log('Summary chart hover passed.');
  await go('/admin/traffic');
  await inspect('traffic',['Recorded events','Distinct visitor tokens']);
  await go('/admin/finance?currency=USD&range=1m');
  const tooltip = page.locator('#chart-readout');
  for (const [title,amount] of [['Income','300.00'],['Expenses','50.00']]) {
    const pie = page.locator('[data-pie="'+title+'"]');
    await pie.hover();
    await pie.press('Home');
    await tooltip.waitFor({timeout:5000});
    const text = await tooltip.innerText();
    assert.ok(text.includes(title) && text.includes(amount+' USD') && text.includes('Share of total'), text);
    if (title==='Income') {
      await pie.press('ArrowRight');
      assert.ok((await tooltip.innerText()).includes('100.00 USD'));
    }
  }
  await page.locator('[data-finance-plot] canvas').hover();
  await page.locator('[data-finance-plot]').press('End');
  assert.ok((await page.locator('[data-finance-tooltip-value]').innerText()).includes('USD'));
  console.log('Income and expense amounts, monthly share and cash balance hover passed.');
  await go('/admin/god-mode');
  assert.equal(await page.locator('#control-google button').getAttribute('aria-checked'),'false');
  assert.deepEqual(errors, []);
  console.log('No page exceptions. Google starts disabled.');
}, {sessionDriver:'file', records:true});
