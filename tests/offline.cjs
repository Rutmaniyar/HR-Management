// Exercise the real service worker in a disposable browser context.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

(async () => {
  const browser = await chromium.launch({executablePath:process.env.CHROME || undefined});
  try {
    const page = await browser.newPage({baseURL:'http://127.0.0.1:18918'});
    page.setDefaultTimeout(12000);
    await page.goto('/login');
    await page.waitForFunction(() => navigator.serviceWorker.controller !== null);
    await page.fill('[name=email]', 'admin@openhr.test');
    await page.fill('[name=password]', process.env.OPENHR_QA_PASSWORD);
    await page.getByRole('button',{name:'Sign in'}).click();
    await page.waitForSelector('.day-grid');
    await page.context().setOffline(true);
    try {
      const result = await page.evaluate(async () => {
        const cached = (await Promise.all((await caches.keys()).map(async key =>
          (await (await caches.open(key)).keys()).map(request=>new URL(request.url).pathname)))).flat();
        const asset = await fetch('/public/assets/css/app.css?test=offline');
        const privateRoutes = ['/dashboard','/employees','/documents','/notifications','/profile'];
        const accessible = await Promise.all(privateRoutes.map(url => fetch(url).then(r=>r.ok,()=>false)));
        return {cached, css:asset.ok && (await asset.text()).includes('.day-grid'), accessible};
      });
      assert.ok(result.cached.length && result.cached.every(path => path.startsWith('/public/assets/')));
      assert.ok(result.css);
      assert.ok(!result.accessible.some(Boolean));
    } finally {
      await page.context().setOffline(false);
    }
    await page.getByLabel('Account menu').click();
    await page.getByRole('button',{name:'Sign out'}).click();
    await page.waitForURL('**/login');
    await page.goBack();
    await page.waitForLoadState('load');
    assert.equal(await page.locator('.day-grid').count(),0,'Back navigation restored a signed-out dashboard');
    console.log('Offline shell, private route exclusion and signed-out back navigation passed.');
  } finally {
    await browser.close();
  }
})().catch(error => {console.error(error.message.slice(0,450));process.exitCode=1;});
