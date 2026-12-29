import assert from 'node:assert/strict';
import { localResources, withLocalSite } from './local-fixture.mjs';

await withLocalSite(async ({browser, root, sessionCookie}) => {
  const page=await browser.newPage({locale:'en-US',viewport:{width:390,height:844},isMobile:true,hasTouch:true});
  page.setDefaultTimeout(60000);
  page.on('requestfailed', request => {
    if (request.method() === 'POST' || request.url().includes('/privacy/')) console.log('Request failed',new URL(request.url()).pathname,request.failure()?.errorText);
  });
  const errors=[];
  page.on('pageerror',e=>errors.push(e.message));
  let expirations=0;
  page.on('response', res => {
    if (res.url().includes('/privacy/') && res.status() === 419) expirations++;
    if (res.request().method() === 'POST') console.log('Submitted',new URL(res.url()).pathname,res.status());
  });
  await page.route('**/*', localResources(root));
  await page.addInitScript(()=>{
    window.intro=[];
    const observer=new MutationObserver(()=>{
      const el=document.getElementById('site-loader');
      if(!el||!el.querySelector('.site-loader__percent'))return;
      if(!el.hidden){
        const percent=parseInt(el.querySelector('.site-loader__percent').textContent);
        if(window.intro.at(-1)?.[1]!==percent) window.intro.push([performance.now(),percent]);
      } else if(window.intro.length) observer.disconnect();
    });
    observer.observe(document,{subtree:true,childList:true,attributes:true,attributeFilter:['hidden']});
  });
  const ready=async()=>await page.waitForFunction(()=>!document.querySelector('#cookie-page-save').disabled);
  const go=async p=>{const res=await page.goto(root+p,{waitUntil:'domcontentloaded'});assert.ok(res.ok(),String(res.status()))};
  const save=async choice=>{
    await page.locator('input[value="'+choice+'"]').check();
    await page.locator('#cookie-page-save').click();
    await ready();
    const msg=await page.locator('#cookie-page-feedback').textContent();
    console.log(choice,msg);
    assert.ok(msg.includes('have been saved'));
    await page.reload({waitUntil:'domcontentloaded'});
    assert.equal(await page.locator('input[name=cookie-page-choice]:checked').inputValue(),choice);
  };
  await go('/');

  await page.locator('#site-loader').waitFor({state:'hidden'});
  const timing=await page.evaluate(()=>[intro[0],intro.at(-1),intro.every((v,i)=>!i||intro[i-1][1]<v[1]),intro.length]);
  console.log('Loader:',timing);
  assert.equal(timing[1][1],100);assert(timing[2]);
  await page.waitForTimeout(1200);
  await page.evaluate(()=>window.scrollTo({top:430,behavior:'instant'}));
  await page.waitForTimeout(500);
  assert.ok(await page.locator('#main-header').evaluate(h=>h.getBoundingClientRect().bottom<1));
  await page.evaluate(()=>window.scrollTo({top:0,behavior:'instant'}));
  await page.waitForTimeout(500);
  await page.locator('#mobile-menu-toggle').click();
  await page.locator('#mobile-menu-close').click();
  await page.locator('#mobile-drawer').waitFor({state:'hidden'});
  await page.locator('#cookie-open-details').click();
  await page.waitForURL(root+'/cookie-preferences');
  assert.equal(await page.locator('#site-loader').isVisible(),false);
  // A second Laravel app on the same host can shadow the shared token with a path cookie.
  await page.context().addCookies([{name:'XSRF-TOKEN', value:'other_app_token',domain:'127.0.0.1',path:'/cookie-preferences'}]);
  await save('essential');
  await go('/');
  assert.equal(await page.locator('#cookie-open-details').count(),0);
  await page.locator('#cookie-page-link').click();
  await page.waitForURL(root+'/cookie-preferences');
  await page.context().clearCookies({name:sessionCookie});
  await save('analytics');
  assert.equal(expirations,1, 'An expired session should recover after one refresh');
  await go('/');
  assert.equal(await page.locator('#cookie-open-details').count(),0);
  await go('/cookie-preferences');
  await save('essential');
  await save('analytics');
  await page.context().clearCookies({ name: sessionCookie });
  await page.locator('#cookie-page-erase').click();
  await ready();
  assert.equal(expirations,2);
  assert.match(await page.locator('#cookie-erase-feedback').textContent(), /erased|no analytics records/i);
  await page.reload({waitUntil:'domcontentloaded'});
  assert.equal(await page.locator('input[name=cookie-page-choice]:checked').inputValue(),'essential');
  await page.route('**/privacy/analytics-preference', async route=>route.request().method()==='POST'?route.fulfill({json:{choice:'analytics',audit_recorded:true}}):route.continue());
  await page.locator('input[value="analytics"]').check();
  await page.locator('#cookie-page-save').click();
  await ready();
  assert.equal(await page.locator('#cookie-page-feedback').getAttribute('data-state'),'error');
  console.log('Unconfirmed cookie triggers an error instead of a false success.');
  await page.unroute('**/privacy/analytics-preference');
  await page.setExtraHTTPHeaders({'DNT':'1'});
  await go('/cookie-preferences');
  assert.ok(await page.locator('input[value="analytics"]').isDisabled());
  assert.deepEqual(errors,[]);
  console.log('All consent, mobile menu, scroll and loader checks passed.');

  await go('/');
  await page.emulateMedia({reducedMotion:'reduce'});
  await page.locator('.fw-frequency label').last().click();
  await page.locator('.fw-picks').first().locator('label').last().click();
  await page.locator('#distribution').press('ArrowRight');
  await page.locator('#launch-planner button').click();
  await page.waitForURL('**/contact?**');
  assert.equal(await page.locator('[name=service]').inputValue(), 'launch-campaigns');
  assert.equal(await page.locator('[name=budget]').inputValue(), '$2K to $5K');
  assert.match(await page.locator('[name=details]').inputValue(), /5 creators.*\$3,450 per month/);
  const form = page.locator('#strategy-call-form');
  for (const [name, value] of Object.entries({
    name:'Example Team', company_name:'Test launch', email:'team@example.test', phone:'+1 202 555 0100',
  })) await form.locator('[name="'+name+'"]').fill(value);
  assert.deepEqual(await form.evaluate(el => [...el.querySelectorAll(':invalid')].map(field => field.name)), []);
  const receipt = page.waitForResponse(r => r.url() === root + '/contact' && r.request().method() === 'POST');
  await form.locator('button[type=submit]').click();
  const result = await receipt;
  const payload = await result.json().catch(() => ({}));
  assert.equal(result.status(), 200, 'Quote status ' + result.status() + '. Invalid fields ' + Object.keys(payload.errors || {}).join(', '));
  assert.equal(payload.success, true);
  await page.locator('#strategy-call-success').waitFor({state:'visible'});
  assert.deepEqual(errors,[]);
  console.log('The complete estimate-to-quote submission passed.');

  // Local Artisan users may open either hostname, and each needs its own saved choice.
  const desktop = await browser.newPage({viewport: {width: 1440, height: 900}, reducedMotion: 'reduce'});
  const local = root.replace('127.0.0.1', 'localhost');
  await desktop.route('**/*', localResources(local));
  await desktop.goto(local + '/cookie-preferences');
  await desktop.locator('input[value=analytics]').check();
  await desktop.context().clearCookies();
  await desktop.locator('#cookie-page-save').click();
  await desktop.getByText('Your preferences have been saved.', {exact: true}).waitFor();
  await desktop.reload();
  assert.ok(await desktop.locator('input[value=analytics]').isChecked());
  await desktop.locator('input[value=essential]').check();
  await desktop.locator('#cookie-page-save').click();
  await desktop.getByText('Your preferences have been saved.', {exact: true}).waitFor();
  await desktop.reload();
  assert.ok(await desktop.locator('input[value=essential]').isChecked());
  console.log('Both choices survived reload on localhost after clearing all cookies.');
}, {sessionDriver: 'file'});
