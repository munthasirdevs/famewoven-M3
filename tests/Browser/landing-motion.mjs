import assert from 'node:assert/strict';
import { resolve } from 'node:path';
import { withLocalSite, localResources } from './local-fixture.mjs';

await withLocalSite(async ({browser,root}) => {
  const page = await browser.newPage({viewport:{width:1440,height:900}, locale:'en-US', reducedMotion:'no-preference'});
  page.setDefaultTimeout(75000);
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  const resources = localResources(root);
  let slow = false;
  await page.route('**/*', async route => {
    if (slow && route.request().url().endsWith('/images/namelogo.webp')) {
      await new Promise(done=>setTimeout(done,3300));
    }
    return resources(route);
  });
  await page.addInitScript(()=>{
    const stats=window.loaderStats={};
    addEventListener('load',()=>stats.loaded=performance.now());
    document.addEventListener('famewoven:ready',()=>stats.closed=performance.now());
    const observer = new MutationObserver(()=>{
      const el = document.querySelector('#site-loader');
      if (!el || el.hidden) return;
      stats.started ??= performance.now();
      if (el.classList.contains('site-loader--leaving')) {
        stats.end=performance.now();
        stats.percentage=el.querySelector('.site-loader__percent').textContent;
        stats.effect=getComputedStyle(el).animationName;
        observer.disconnect();
      }
    });
    observer.observe(document,{attributes:true,childList:true,subtree:true,attributeFilter:['class','hidden']});
  });
  const shot = async name => {
    if (process.env.FW_SHOTS) await page.screenshot({path:resolve(process.env.FW_SHOTS,name+'.jpg'),quality:87});
  };
  async function visit(path) {
    const response=await page.goto(root+path,{waitUntil:'domcontentloaded'});
    assert.equal(response.status(),200);
    if (path==='/' || path==='/contact') {
      const fabric=page.locator('[data-woven-ribbon=intro] path').first();
      await fabric.waitFor({state:'attached'});
      if (path==='/') await shot('woven-intro');
      if(slow){
        const before=await fabric.getAttribute('d');
        await page.waitForTimeout(250);
        assert.notEqual(await fabric.getAttribute('d'),before);
      }
      await page.locator('#site-loader').waitFor({state:'hidden'});
      const s=await page.evaluate(()=>window.loaderStats);
      console.log(path, JSON.stringify(s));
      assert.ok(s.end-s.started >= 1990);
      assert.ok(s.end>=s.loaded);
      assert.equal(s.percentage,'100%');
      assert.equal(s.effect,'fw-lift');
      if (slow) assert.ok(s.end-s.started>3100);
    } else assert.equal(await page.locator('#site-loader').count(),0);
  }
  async function widths(selector,name) {
    for (const width of [1440,1024,820,768,390,320]) {
      await page.setViewportSize({width,height:width>1000?900:844});
      await page.evaluate(async selector=>{
        await document.fonts.ready;
        document.querySelector(selector).scrollIntoView({block:'center',behavior:'instant'});
      },selector);
      await page.waitForTimeout(180);
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
      const clipped=await page.locator(selector).evaluate(el=>[...el.querySelectorAll('input,textarea,select,h2,button,li')].filter(n=>n.offsetWidth && !n.closest('.milestones-scroll') && (n.getBoundingClientRect().right>innerWidth+1 || n.getBoundingClientRect().left< -1)).map(n=>n.tagName));
      assert.deepEqual(clipped,[]);
      if (selector === '.milestones') {
        const track=page.locator('#story-timeline');
        const overflow=await track.evaluate(el=>el.scrollWidth - el.clientWidth);
        if (width >= 768) {
          assert.ok(overflow > 50);
          await page.getByRole('button',{name:'Next milestone'}).click();
          await page.waitForFunction(()=>document.querySelector('#story-timeline').scrollLeft>20);
          await track.press('End');
          await page.waitForFunction(()=>{const el=document.querySelector('#story-timeline');return el.scrollLeft+el.clientWidth>=el.scrollWidth-2;});
          if (width === 820 && process.env.FW_SHOTS) {
            await track.blur();
            await page.mouse.move(0,0);
            await page.waitForTimeout(250);
            await page.locator(selector).screenshot({path:resolve(process.env.FW_SHOTS,'timeline-820-end.jpg'),quality:87});
          }
          await track.press('Home');
          await page.waitForFunction(()=>document.querySelector('#story-timeline').scrollLeft<2);
          if (width === 1440) {
            const box = await track.boundingBox();
            await page.mouse.move(box.x + 640, box.y + 65);
            await page.mouse.down();
            await page.mouse.move(box.x + 280, box.y + 65, {steps:10});
            await page.mouse.up();
            assert.ok(await track.evaluate(el=>el.scrollLeft>100));
            await track.evaluate(el=>el.scrollTo({left:0,behavior:'instant'}));
            await track.blur();
          }
          if (width === 1024 || width === 820) {
            const box = await track.boundingBox();
            const x = Math.round(box.x + box.width * .8);
            const y = Math.round(box.y + box.height * .5);
            const top = await page.evaluate(() => scrollY);
            if (width === 1024) {
              await page.mouse.move(x, y);
              await page.mouse.wheel(340, 0);
            } else {
              const cdp = await page.context().newCDPSession(page);
              await cdp.send('Emulation.setTouchEmulationEnabled', { enabled:true });
              const touch = (type, offset) => cdp.send('Input.dispatchTouchEvent', {
                type, touchPoints:type === 'touchEnd' ? [] : [{x:x - offset, y}]
              });
              await touch('touchStart', 0);
              for (let i = 1; i <= 10; ++i) {
                await touch('touchMove', i * 30);
                await page.waitForTimeout(25);
              }
              await touch('touchEnd');
              await cdp.send('Emulation.setTouchEmulationEnabled', { enabled:false });
              await cdp.detach();
            }
            await page.waitForFunction(()=>document.querySelector('#story-timeline').scrollLeft>100,null,{timeout:5000});
            assert.equal(await page.evaluate(() => scrollY), top);
            console.log(width === 1024 ? 'Horizontal wheel passed.' : 'Tablet swipe passed.');
            await track.press('Home');
            await page.waitForFunction(()=>document.querySelector('#story-timeline').scrollLeft<2);
          }
          console.log(width+'px horizontal timeline navigation passed.');
        } else {
          assert.equal(overflow,0);
          assert.equal(await track.getAttribute('tabindex'), null);
          assert.ok(await page.locator('[data-timeline-step]').first().isHidden());
        }
      }
      if ([1440,390].includes(width)) {
        await page.mouse.move(0, 0);
        await page.waitForTimeout(200);
        if (name === 'timeline' && width === 390 && process.env.FW_SHOTS) {
          // Include the full vertical story in the preview after testing at phone height.
          await page.setViewportSize({width,height:1250});
          await page.locator(selector).evaluate(el=>el.scrollIntoView({block:'center',behavior:'instant'}));
          await page.waitForTimeout(450);
          await page.locator(selector).screenshot({path:resolve(process.env.FW_SHOTS,'timeline-390.jpg'),quality:87});
        } else await shot(name+'-'+width);
      }
    }
    console.log(name + ' passed at six viewport widths.');
  }
  async function checkVerticalWheel(width, height) {
    await page.setViewportSize({width, height});
    const panel = page.locator('.milestones');
    await panel.evaluate(el => {
      window.scrollBy({top:el.getBoundingClientRect().top - innerHeight * .34, behavior:'instant'});
    });
    // The pointer can be outside the ribbon or even in the page margin.
    await page.mouse.move(8, Math.round(height / 2));
    const read = () => panel.evaluate(el => {
      const rail = el.querySelector('#story-timeline');
      const last = rail.querySelector('li:last-child').getBoundingClientRect();
      return {
        top:el.getBoundingClientRect().top,
        left:rail.scrollLeft,
        max:rail.scrollWidth - rail.clientWidth,
        lastVisible:last.right <= innerWidth && last.bottom <= innerHeight,
      };
    });
    const wheel = async delta => {
      const y = await page.evaluate(() => scrollY);
      await page.mouse.wheel(0, delta);
      await page.waitForFunction(before => scrollY !== before, y, {timeout:3000});
      await page.evaluate(() => new Promise(resolve => requestAnimationFrame(resolve)));
      return read();
    };
    const start = await read();
    const first = await wheel(90);
    if (width < 768) {
      assert.equal(first.left, 0);
      assert.ok(first.top < start.top - 50);
      console.log(width + 'px phone scroll remained vertical.');
      return;
    }
    assert.equal(first.left, 0);
    let state = first;
    for (let i = 0; i < 8 && state.left === 0; i++) state = await wheel(90);
    assert.ok(state.left > 0 && state.left < state.max, 'Vertical wheel should advance the timeline');
    const pinnedTop = state.top;
    for (let i = 0; i < 18 && state.left < state.max - 1; i++) {
      const previous = state.left;
      state = await wheel(Math.min(90, state.max - previous));
      assert.ok(state.left > previous, 'The rail must move forward on every wheel step');
      if (state.left < state.max - 1) assert.ok(Math.abs(state.top - pinnedTop) < 2, 'Section moved before the end');
    }
    assert.ok(state.left >= state.max - 1 && state.lastVisible, 'Last milestone must be fully visible');
    await shot('pinned-' + width);
    const below = await wheel(120);
    assert.ok(below.top < state.top - 80, 'Page should resume after the last milestone');
    const back = await wheel(-230);
    assert.ok(back.left < state.max && Math.abs(back.top - pinnedTop) < 2, 'Reverse scrolling should retrace the timeline');
    const above = await wheel(-2000);
    assert.ok(above.top > pinnedTop && above.left === 0, 'Page should release above the first milestone');
    console.log(width + 'px wheel pin, last milestone, release and reverse passed.');
  }

  await visit('/');
  await widths('#launch-inquiry','inquiry');
  const form=page.locator('#strategy-call-form');
  for(const [key,value] of Object.entries({name:'Browser Tester',company_name:'Launch Test',email:'tester@example.test',phone:'+1 555 0100',details:'We are launching a tool for illustrators.'})) {
    await form.locator('[name='+key+']').fill(value);
  }
  await form.locator('input[value="Under $2K"]').check();
  await form.locator('[name=goal]').selectOption('brand-awareness');
  const sent = page.waitForResponse(r=>r.request().method()==='POST' && r.url()===root+'/contact');
  await form.locator('button[type=submit]').click();
  assert.equal((await sent).status(),200);
  await page.locator('#strategy-call-success').waitFor();
  assert.match(await page.locator('#strategy-call-ticket').textContent(), /FW-STRATEGY-/);
  console.log('Homepage inquiry produced a real local receipt.');
  slow=true;
  await visit('/contact');
  slow=false;
  await visit('/about');
  await widths('.milestones','timeline');
  const path=page.locator('[data-woven-ribbon=timeline] path').first();
  const d = await path.getAttribute('d');
  await page.waitForTimeout(320);
  assert.notEqual(await path.getAttribute('d'),d);
  await page.locator('[data-weave-toggle]').click();
  await page.waitForTimeout(100);
  const stopped=await path.getAttribute('d');
  await page.waitForTimeout(300);
  assert.equal(await path.getAttribute('d'),stopped);
  for (const [width,height] of [[1440,900],[1366,768],[1024,700],[820,1180],[768,900],[390,844],[320,690]]) {
    await checkVerticalWheel(width,height);
  }
  await visit('/collaboration');
  assert.deepEqual(errors,[]);
  console.log('Moving fabric, pause control, page selection and lift verified.');
}, {sessionDriver:'file'});
