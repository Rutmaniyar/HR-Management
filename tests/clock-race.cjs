// Two independent PHP HTTP processes, two distinct employee sessions, one disposable database.
const { chromium } = require('playwright');
const { execFileSync } = require('node:child_process');
const assert = require('node:assert/strict');
const password = require('node:crypto').randomBytes(24).toString('hex');
function sql(code) {
  return execFileSync('php',['-r',String.raw`
    $cfg = require "config/database.php";
    if ($cfg["host"]!=="127.0.0.1" || $cfg["port"]!=33918 || !preg_match("/^openhr_pilot[0-9]+$/D",$cfg["database"])) exit(2);
    require "app/bootstrap.php";
    $pdo = App\Core\Database::connection();
    $employee = $pdo->query("SELECT id FROM employees WHERE employee_number=\"DEMO001\"")->fetchColumn();
    if (!$employee) exit(3);
  `+code],{input:password,encoding:'utf8'}).trim();
}
(async()=>{
  const browser = await chromium.launch({executablePath:process.env.CHROME});
  try {
    sql(String.raw`
      $pdo->prepare("UPDATE users u JOIN employees e ON e.user_id=u.id SET u.password_hash=? WHERE e.id=$employee")->execute([password_hash(stream_get_contents(STDIN),PASSWORD_DEFAULT)]);
      $pdo->exec("UPDATE system_settings SET setting_value=\"required\" WHERE setting_key=\"attendance_geolocation\"");
    `);
    const pages = await Promise.all([18918,18919].map(async port=>{
      const page = await browser.newPage({baseURL:'http://127.0.0.1:'+port});
      page.setDefaultTimeout(5000);
      await page.goto('/login');
      await page.fill('[name=email]','avery.brooks@example.com');
      await page.fill('[name=password]',password);
      await page.getByRole('button',{name:'Sign in'}).click();
      await page.waitForSelector('[data-geo-form=required]');
      return page;
    }));
    const p = pages[0];
    const count = ()=>Number(sql('echo $pdo->query("SELECT COUNT(*) FROM attendance_records WHERE employee_id=$employee AND clock_out_at IS NULL AND deleted_at IS NULL AND missing_checkout=0")->fetchColumn();'));
    assert.equal(count(),0);
    await p.evaluate(()=>navigator.geolocation.getCurrentPosition = (_,fail)=>{ window.deny = fail; });
    const clock = p.locator('[data-geo-form] button');
    await clock.click();
    assert.match(await p.innerText('.geo-status'),/Checking location/);
    await p.evaluate(()=>window.deny({code:1}));
    assert.match(await p.innerText('.geo-status'),/No clock-in saved/);
    assert.equal(count(),0);
    const post = async (page,action)=>{
      const token = await page.locator('input[name=_csrf]').first().inputValue();
      const response = await page.request.post(new URL('/attendance/'+action,page.url()).href,{
        form:{_csrf:token,latitude:'51.5',longitude:'0.2',location_accuracy:'10'},maxRedirects:0});
      assert.equal(response.status(),302);
      assert.doesNotMatch(response.headers().location,/login/);
    };
    await Promise.all(pages.map(page=>post(page,'clock-in')));
    assert.equal(count(),1);
    await post(p,'clock-out');
    assert.equal(count(),0);
    sql(String.raw`$pdo->exec("UPDATE system_settings SET setting_value=\"optional\" WHERE setting_key=\"attendance_geolocation\"");`);
    await p.goto('/dashboard');
    await p.evaluate(()=>Object.defineProperty(navigator,'geolocation',{value:undefined}));
    await clock.click();
    await p.waitForSelector('form[action$="clock-out"]');
    assert.equal(count(),1);
    await post(p,'clock-out');
    assert.equal(count(),0);
    console.log('Required location wait, denial, simultaneous clock-ins, clock-out and optional location passed.');
  } finally { await browser.close(); }
})().catch(e=>{console.error(e.message.slice(0,400));process.exitCode=1;});
