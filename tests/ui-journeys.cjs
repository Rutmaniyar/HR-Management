// Development only. Run after release-workflows.php on the disposable local install.
const { chromium, firefox, webkit } = require('playwright');
const engine = process.env.OPENHR_BROWSER || 'chromium';
const assert = require('node:assert/strict');
(async () => {
  const browser = await ({chromium, firefox, webkit})[engine].launch(engine === 'chromium' ? {executablePath: process.env.CHROME || undefined} : {});
  const page = await browser.newPage({baseURL:'http://127.0.0.1:18918', hasTouch:true});
  page.setDefaultTimeout(12000);
  const errors = [];
  await page.addInitScript({path:require.resolve('axe-core/axe.min.js')});
  page.on('pageerror', e => errors.push(e.message));
  const visit = async path => {
    const response = await page.goto('/'+path);
    assert.equal(response.status(),200,path);
    assert.equal(new URL(page.url()).pathname,'/'+path);
    assert.match(response.headers()['cache-control'] || '', /no-store/, path);
    assert.ok(response.headers()['content-security-policy'], path);
  };
  try {
    await visit('login');
    await page.fill('[name=email]','admin@openhr.test');
    await page.fill('[name=password]',process.env.OPENHR_QA_PASSWORD);
    await page.getByRole('button',{name:'Sign in'}).click();
    await page.waitForSelector('.day-grid');
    const corrections = page.getByRole('link',{name:/Attendance corrections/});
    await corrections.click();
    await page.waitForURL(/attendance\?.*missing=1/);
    await page.waitForSelector('input[name=missing]:checked');
    const csv = async path => {
      const response = await page.request.get(path);
      assert.match(response.headers()['content-type'], /text\/csv/);
      return (await response.text()).split(/\r?\n/).filter(row=>/^PAGE\d+,/.test(row));
    };
    const filtered = await page.getByText('Export filtered CSV').getAttribute('href');
    assert.equal((await csv(filtered)).length,1);
    const all = filtered.replace('missing=1','missing=0');
    assert.equal((await csv(all)).length,5512);
    await page.goto(all.replace('/export?', '?'));
    await page.getByRole('link',{name:'Next',exact:true}).click();
    await page.waitForURL(/page=2/);
    assert.equal(await page.locator('tbody tr').count(),50);
    await page.goto('/employees?q=Repeated&status=onboarding&page=2');
    const records = page.locator('a[aria-label^="Open employee record"]');
    const ids = await records.evaluateAll(links=>links.map(link=>link.href));
    assert.equal(new Set(ids).size,25);
    await records.first().click();
    await page.waitForURL(ids[0]);
    const back = page.getByRole('link',{name:'Back to employees'});
    await back.click();
    await page.waitForURL(/employees\?.*page=2/);
    assert.equal(await page.locator('#directory-query').inputValue(),'Repeated');
    assert.equal(await page.locator('#directory-status').inputValue(),'onboarding');
    assert.deepEqual(await records.evaluateAll(links=>links.map(link=>link.href)),ids);
    for (const width of [1280,320,390]) {
      await page.setViewportSize({width,height:820});
      await page.emulateMedia({reducedMotion:width===390?'reduce':'no-preference'});
      for (const path of ['dashboard','employees','leave','attendance','payroll','profile','documents','reports','settings','notifications','feature-control']) {
        await visit(path);
        const overflow = await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth);
        if (overflow>1) errors.push(path+' overflow '+overflow+' at '+width);
        if (path==='reports') assert.match(await page.innerText('body'),/Wellbeing flags\s+50[1-4]/i);
        const findings = await page.evaluate(async()=> (await axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})).violations.map(v=>[v.id,v.nodes.length,v.nodes[0].target]));
        if (findings.length) errors.push([path,width,findings]);
      }
      const toggle = page.locator('.feature-switch input:enabled').first();
      await toggle.focus();
      await page.keyboard.press('Space');
      assert.ok(await page.locator('[id^=impact-]').filter({hasText:/Unsaved change|also enable/}).count());
      await page.keyboard.press('Space');
      await page.getByLabel('Account menu').click();
      await page.keyboard.press('ArrowDown');
      assert.equal(await page.locator(':focus').innerText(),'Profile');
      await page.keyboard.press('Escape');
      if (width<768) {
        await page.locator('.quick-find button').tap();
        assert.ok(await page.locator('#quick-find:focus').count());
        await page.keyboard.press('Escape');
        assert.ok(await page.locator('#quick-find').isHidden());
      }
      await visit('employees');
      await page.locator('a[aria-label^="Open employee record"]').first().click();
      await page.waitForURL(/\/employees\/\d+$/, {waitUntil:'load'});
      await page.waitForFunction(()=>window.bootstrap?.Tab.getInstance(document.getElementById('work-tab')) != null);
      await page.locator('#work-tab').focus();
      assert.deepEqual(await page.locator('[role=tab]').allTextContents(),['Work','Resume','Personal','Payroll','Documents','Activity log','Settings']);
      await page.keyboard.press('ArrowRight');
      await page.waitForSelector('#resume-tab[aria-selected=true]');
      await visit('documents');
      const button = page.locator('[data-hold-delete]').first();
      await button.click();
      const hold = page.locator('.remove-dialog .hold');
      await hold.tap();
      assert.equal(await hold.innerText(),'Hold for 1 second');
      await page.keyboard.press('Escape');
      await page.waitForSelector('dialog',{state:'hidden'});
      assert.ok(await button.isVisible());
      // Intercept after the real confirmation logic. No document is deleted.
      await button.evaluate(el=>{
        window.confirmed = 0;
        el.form.addEventListener('submit', e=>{ e.preventDefault(); window.confirmed++; });
      });
      await button.click();
      if (width===1280) {
        await hold.hover();
        await page.mouse.down();
        await page.getByText('Release to delete').waitFor();
        await page.mouse.up();
      } else {
        page.once('dialog',dialog=>dialog.accept());
        await page.getByText('Confirm without holding').click();
      }
      assert.equal(await page.evaluate(()=>window.confirmed),1);
      console.log('Journeys finished at '+width);
    }
    const cached = await page.evaluate(async()=> (await Promise.all((await caches.keys()).map(async key=>(await (await caches.open(key)).keys()).map(r=>r.url)))).flat());
    assert.ok(cached.length && cached.every(url=>!/(dashboard|employees|reports|documents|profile|notifications|login)/.test(url)));
    await page.getByLabel('Account menu').click();
    const [logout] = await Promise.all([
      page.waitForResponse(response=>new URL(response.url()).pathname==='/logout' && response.request().method()==='POST'),
      page.getByRole('button',{name:'Sign out'}).click()
    ]);
    assert.equal(logout.status(),302);
    await page.waitForURL('**/login');
    await page.goto('/dashboard');
    assert.equal(new URL(page.url()).pathname,'/login');
    assert.deepEqual(errors,[]);
    console.log('Browser, axe and sign-out privacy checks passed.');
  } finally {
    if (errors.length) console.error(JSON.stringify(errors));
    await browser.close();
  }
})().catch(e=>{ console.error(e.stack.slice(0,800)); process.exitCode=1; });
