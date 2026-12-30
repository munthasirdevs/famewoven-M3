import assert from 'node:assert/strict';
import { resolve } from 'node:path';
import { localResources, withLocalSite } from './local-fixture.mjs';

await withLocalSite(async ({ browser, root }) => {
  const page = await browser.newPage({viewport:{width:1440,height:900}, reducedMotion:'reduce', locale:'en-US'});
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.route('**/*', localResources(root));
  page.setDefaultTimeout(60000);
  const scroll = y => page.evaluate(async offset => {
    window.scrollTo({top:offset,behavior:'instant'});
    await new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(done)));
  },y);
  const shot = async name => {
    if (process.env.FW_SHOTS) await page.screenshot({path:resolve(process.env.FW_SHOTS,name+'.jpg'), quality:88});
  };
  for (const kind of ['creator','brand']) {
    const path = kind === 'brand' ? '/collaboration?for=brands' : '/collaboration';
    const response = await page.goto(root+path);
    assert.equal(response.status(),200);
    await page.locator('#site-loader').waitFor({state:'hidden'});
    await page.evaluate(()=>document.fonts.ready);
    for (const [width,height] of [[1440,900],[1366,768],[1024,768],[820,1180],[768,1024],[390,844],[320,640]]) {
      await page.setViewportSize({width,height});
      await scroll(0);
      const lead = page.locator('.brief-lead');
      const form = page.locator('.brief-panel');
      const bounds = await form.boundingBox();
      const pos = await lead.evaluate(el=>getComputedStyle(el).position);
      if (width >= 1024) {
        assert.equal(pos,'sticky');
        const max = bounds.y + bounds.height - (await lead.boundingBox()).height - 115;
        const distance = Math.min(680,max);
        await scroll(distance);
        const box = await lead.boundingBox();
        console.log(kind,width,'scroll',Math.round(distance),'left column top', Math.round(box.y), 'bottom',Math.round(box.y+box.height));
        assert.ok(Math.abs(box.y-100) < 3 && box.y+box.height <= height, 'Left column should stay in view');
        if (width === 1366) await shot('sticky-'+kind);
      } else {
        assert.equal(pos,'static');
        const top = await lead.boundingBox();
        assert.ok(top.y+top.height <= bounds.y+1);
      }
      await scroll(100000);
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
      const footer=await page.locator('.fw-foot-banner').boundingBox();
      const top=await lead.boundingBox();
      assert.ok(top.y+top.height <= footer.y);
      assert.ok(await page.locator('.fw-wave-toggle').isHidden());
    }
    console.log(kind+' sticky and stacked layout, footer boundary and reduced motion passed.');
  }
  await page.emulateMedia({reducedMotion:'no-preference'});
  for(const [width,height] of [[1440,900],[390,844],[320,690]]) {
    await page.setViewportSize({width,height});
    await scroll(100000);
    const light = page.locator('.fw-foot-light svg').first();
    const toggle=page.locator('.fw-wave-toggle');
    await page.locator('.fw-foot-banner.wave-running').waitFor();
    const position = () => light.evaluate(el=>getComputedStyle(el).transform);
    const start=await position();
    await page.waitForTimeout(600);
    assert.notEqual(await position(),start);
    await toggle.click();
    await page.waitForTimeout(80);
    const paused = await position();
    await page.waitForTimeout(150);
    assert.equal(await position(), paused);
    await shot('footer-'+width);
    await toggle.click();
    await page.locator('.fw-foot-subscribe summary').click();
    await page.locator('#footer-email').waitFor();
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    await page.locator('.fw-foot-subscribe summary').click();
  }
  await page.locator('#cookie-page-link').click();
  await page.waitForURL(root+'/cookie-preferences');
  assert.deepEqual(errors,[]);
  console.log('Footer wave moves, pauses and resumes. Newsletter and cookie navigation passed.');
}, {sessionDriver:'file'});
