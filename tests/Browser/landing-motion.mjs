import assert from 'node:assert/strict';
import { resolve } from 'node:path';
import { withLocalSite, localResources } from './local-fixture.mjs';

// A fast resize can queue both an exit and a re-entry in one observer callback.
// Exercise that ordering separately from the real scrolling checks.
async function checkVisibilityBatches(browser) {
  const preview = await browser.newPage({ reducedMotion: 'no-preference' });
  try {
    await preview.setContent('<svg data-woven-ribbon="timeline" width="640" height="100"></svg><ol><li>Test</li></ol><div class="fw-foot-banner"><button class="fw-wave-toggle"></button></div>');
    await preview.evaluate(() => {
      const observers = [];
      window.IntersectionObserver = class {
        constructor(callback) { this.callback = callback; }
        observe(target) { observers.push({target, callback:this.callback}); }
      };
      window.reportVisibility = (...states) => {
        for (const {target,callback} of observers) callback(states.map(isIntersecting=>({target,isIntersecting})));
      };
    });
    for (const file of ['woven-ribbon','footer-light']) {
      await preview.addScriptTag({path:resolve('public/js/' + file + '.js')});
    }
    await preview.waitForFunction(() => document.querySelector('svg path[d]'));
    const state = await preview.evaluate(async () => {
      const path = document.querySelector('svg path');
      const running = () => document.querySelector('.fw-foot-banner').classList.contains('wave-running');
      const frames = async () => {
        const start = performance.now();
        do { await new Promise(resolve=>requestAnimationFrame(resolve)); } while (performance.now()-start < 220);
      };
      const initial = path.getAttribute('d');
      window.reportVisibility(false, true);
      await frames();
      const visible = path.getAttribute('d');
      const started = running();
      window.reportVisibility(true, false);
      await frames();
      return {ribbonStarted:visible !== initial, footerStarted:started, ribbonStopped:path.getAttribute('d') === visible, footerStopped:!running()};
    });
    assert.deepEqual(state, {ribbonStarted:true, footerStarted:true, ribbonStopped:true, footerStopped:true});
    console.log('Ribbon and footer follow the latest visibility change after rapid resizing.');
  } finally {
    await preview.close();
  }
}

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
          await track.press('ArrowRight');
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
          await page.waitForFunction(()=>document.querySelector('#story-timeline').scrollLeft===0);
          if (width === 1440) {
            const railStyle = await track.evaluate(el => {
              const style = getComputedStyle(el);
              return { cursor: style.cursor, userSelect: style.userSelect };
            });
            assert.notEqual(railStyle.cursor, 'grab');
            assert.notEqual(railStyle.cursor, 'grabbing');
            assert.notEqual(railStyle.userSelect, 'none');
            await track.blur();
          }
          if (width === 1024 || width === 820) {
            // Outside the pin, a horizontal gesture must leave page scroll alone.
            // Inside it, the page offset and rail intentionally move together.
            await page.locator(selector).evaluate(el => {
              const pin = parseFloat(getComputedStyle(el).top);
              window.scrollBy({top:el.parentElement.getBoundingClientRect().top - pin - 64,behavior:'instant'});
            });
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
            await page.waitForFunction(()=>document.querySelector('#story-timeline').scrollLeft===0);
          }
          console.log(width+'px horizontal timeline navigation passed.');
        } else {
          assert.equal(overflow,0);
          assert.equal(await track.getAttribute('tabindex'), null);
          assert.equal(await page.locator('.milestones-controls').count(), 0);
        }
      }
      if ([1440,390].includes(width)) {
        await page.mouse.move(0, 0);
        await page.waitForTimeout(200);
        if (name === 'timeline' && width === 390 && process.env.FW_SHOTS) {
          // Include the full vertical story in the preview after testing at phone height.
          const sectionHeight = (await page.locator(selector).boundingBox()).height;
          await page.setViewportSize({width,height:Math.ceil(sectionHeight) + 240});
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
    assert.ok(await panel.locator('li').count() >= 8);
    const start = await panel.evaluate(async el => {
      // Wait for the resize and the timeline's layout observer before measuring.
      await document.fonts.ready;
      await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
      // Approach the sticky boundary from 16px above, even after a resize.
      const path = el.closest('.milestones-path');
      const top = parseFloat(getComputedStyle(el).top) || 0;
      window.scrollBy({top:path.getBoundingClientRect().top - top - 16, behavior:'instant'});
      await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
      return {top, travel:path.offsetHeight - el.offsetHeight};
    });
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
      // Arm the sampler before sending the wheel event. A browser round trip
      // after scrolling can miss the first frames on a busy test machine.
      await panel.evaluate(el => {
        const rail = el.querySelector('#story-timeline');
        const xs = [rail.scrollLeft];
        window.wheelSamples = new Promise(resolve => {
          window.addEventListener('scroll', () => {
            let movedAt = performance.now();
            const sample = () => {
              if (rail.scrollLeft !== xs.at(-1)) movedAt = performance.now();
              xs.push(rail.scrollLeft);
              if (xs.length >= 6 && performance.now() - movedAt >= 90) resolve(xs);
              else requestAnimationFrame(sample);
            };
            requestAnimationFrame(sample);
          }, {once:true, passive:true});
        });
      });
      await page.mouse.wheel(0, delta);
      const samples = await page.evaluate(() => Promise.race([
        window.wheelSamples,
        new Promise((_,reject) => setTimeout(() => reject(new Error('Wheel scroll did not settle')), 5000))
      ]));
      for (let i = 1; i < samples.length; i++) {
        assert.ok((samples[i] - samples[i-1]) * delta >= 0, 'The rail must not bounce back');
      }
      return {...await read(), samples};
    };
    if (width < 768) {
      const before = await read();
      const after = await wheel(90);
      assert.equal(start.travel, 0);
      assert.equal(after.max, 0);
      assert.ok(after.top < before.top - 80);
      console.log(width + 'px phone scroll remained vertical.');
      return;
    }
    await page.waitForFunction(()=>document.querySelector('#story-timeline').scrollLeft===0);
    const first = await wheel(48);
    assert.ok(Math.abs(first.top - start.top) < 2, 'Panel should settle at the pin');
    assert.ok(first.left > 0 && first.left < 12, 'First 32px should ease into motion');
    const middle = await wheel(240);
    const step = await wheel(100);
    assert.ok(new Set(step.samples).size > 2, 'Wheel motion should use multiple frames');
    const speed = step.left - middle.left;
    assert.ok(speed >= 78 && speed <= 82, 'Expected about 80px of movement per 100px of wheel travel');
    assert.ok(Math.abs(step.top - start.top) < 2);
    const nearEnd = await wheel(start.travel - 32 - 240 - 100 - 32);
    assert.ok(Math.abs(nearEnd.top - start.top) < 2, 'Panel should stay pinned');
    assert.ok(nearEnd.max - nearEnd.left > 0 && nearEnd.max - nearEnd.left < 12, 'Last 32px should ease out');
    const last = await wheel(32);
    assert.ok(Math.abs(last.top - start.top) < 2 && last.left === last.max && last.lastVisible);
    await shot('pinned-' + width);
    const below = await wheel(120);
    assert.ok(Math.abs(below.top - last.top + 120) < 2 && below.left === last.left, 'Release must preserve vertical travel');
    const back = await wheel(-230);
    assert.ok(back.left < last.max && Math.abs(back.top - start.top) < 2, 'Reverse scrolling should retrace the timeline');
    if (width === 1440) {
      await page.locator('#story-timeline').press('ArrowRight');
      await page.waitForFunction(() => {
        const el = document.querySelector('#story-timeline');
        return el.scrollLeft + el.clientWidth >= el.scrollWidth - 2;
      }, null, {timeout:3000});
      assert.ok(Math.abs((await read()).top - start.top) < 2);
      const afterKey = await wheel(120);
      assert.ok(afterKey.left >= last.max - 1 && afterKey.top < start.top - 80);
      console.log('Keyboard navigation to vertical wheel handoff passed.');
    }
    const above = await wheel(-start.travel - 360);
    assert.ok(above.top > start.top && above.left === 0, 'Page should release above the first milestone');
    if (width === 1440) {
      // Advance before the section pins. The following wheel gesture
      // should continue from that card, with no rewind to the start.
      await page.locator('#story-timeline').press('ArrowRight');
      await page.waitForFunction(()=>document.querySelector('#story-timeline').scrollLeft > 350,null,{timeout:3000});
      const selected = await read();
      const enter = await wheel(Math.round(selected.top - start.top) + 60);
      assert.ok(Math.abs(enter.top - start.top) < 2 && enter.left >= selected.left);
      console.log('Pre-pin navigation kept the selected milestone.');
    }
    console.log(width + 'px wheel pin and release passed. Entry ' + first.left + 'px, middle ' + speed + 'px per 100px, exit ' + (nearEnd.max - nearEnd.left) + 'px.');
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
  // The ribbon suspends off screen and when the tab is hidden. Confirm actual
  // frame updates once it is visible, even on a busy browser test worker.
  await page.bringToFront();
  const ribbon = page.locator('[data-woven-ribbon=timeline]');
  await ribbon.evaluate(el => el.scrollIntoView({block:'center',behavior:'instant'}));
  const path = ribbon.locator('path').first();
  const d = await path.getAttribute('d');
  await page.waitForFunction(before => !document.hidden &&
    document.querySelector('[data-woven-ribbon=timeline] path').getAttribute('d') !== before, d, {timeout:3000});
  assert.equal(await page.locator('[data-weave-toggle]').count(), 0);
  assert.equal(await page.locator('.milestones-controls').count(), 0);
  await page.setViewportSize({width:1440,height:900});
  const fullScreen = await page.locator('.milestones').evaluate(el => {
    const rect = el.getBoundingClientRect();
    const railStyle = getComputedStyle(el.querySelector('#story-timeline'));
    return {
      left: Math.round(rect.left),
      width: Math.round(rect.width),
      height: Math.round(rect.height),
      innerWidth,
      innerHeight,
      scrollbarWidth: railStyle.scrollbarWidth,
    };
  });
  assert.equal(fullScreen.left, 0);
  assert.equal(fullScreen.width, fullScreen.innerWidth);
  assert.ok(fullScreen.height >= fullScreen.innerHeight);
  assert.equal(fullScreen.scrollbarWidth, 'none');
  for (const [width,height] of [[1440,900],[1366,768],[1024,700],[820,1180],[768,900],[390,844],[320,690]]) {
    await checkVerticalWheel(width,height);
  }
  await page.emulateMedia({reducedMotion:'reduce'});
  await page.setViewportSize({width:1024,height:768});
  const panel = page.locator('.milestones');
  await panel.evaluate(async el => {
    await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    el.scrollIntoView({block:'center',behavior:'instant'});
  });
  const before = (await panel.boundingBox()).y;
  await page.mouse.wheel(0, 160);
  await page.waitForFunction(y=>document.querySelector('.milestones').getBoundingClientRect().top < y-120,before,{timeout:3000});
  assert.equal(await page.locator('#story-timeline').evaluate(el=>el.scrollLeft),0);
  await page.locator('#story-timeline').press('ArrowRight');
  await page.waitForFunction(()=>document.querySelector('#story-timeline').scrollLeft>100,null,{timeout:3000});
  assert.ok(await page.locator('#story-timeline').evaluate(el=>el.scrollLeft>100));
  console.log('Reduced motion keeps manual navigation and ordinary vertical scrolling.');
  await page.emulateMedia({reducedMotion:'no-preference'});
  await visit('/collaboration');
  assert.deepEqual(errors,[]);
  console.log('Moving fabric, full-screen milestones, page selection and lift verified.');
  await checkVisibilityBatches(browser);
}, {sessionDriver:'file'});
