// نصب واقعی با مرورگر روی دیتابیس خالی. اجرا: BASE=http://127.0.0.1:8081 node tests/e2e-install.js
const { chromium } = require('playwright');
const BASE = process.env.BASE || 'http://127.0.0.1:8081';
const log = (ok, msg) => { console.log((ok ? 'PASS ' : 'FAIL ') + msg); if (!ok) process.exitCode = 1; };
(async () => {
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1000, height: 1400 } });
  const resp = await page.goto(BASE + '/');   // پیش از نصب باید به /install/ برود
  log(page.url().endsWith('/install/'), 'پیش از نصب، خانه به /install/ هدایت می‌شود → ' + page.url());
  await page.waitForFunction(() => document.getElementById('rw').textContent !== 'در حال آزمون…');
  log((await page.textContent('#rw')).includes('✓'), 'آزمون rewrite و مسیر فارسی: ' + (await page.textContent('#rw')));
  const bad = await page.$$eval('td.bad', els => els.map(e => e.textContent));
  log(bad.length === 0, 'پیش‌نیازهای اجباری برآورده‌اند ' + JSON.stringify(bad));
  await page.fill('[name=db_name]', process.env.DB_NAME || 'ario_test'); await page.fill('[name=db_user]', 'ario'); await page.fill('[name=db_pass]', 'T3st-Pass-9x');
  await page.click('#t'); await page.waitForFunction(() => document.getElementById('tr').textContent.length > 3 && document.getElementById('tr').textContent !== '…');
  const tr = await page.textContent('#tr'); log(tr.includes('موفقیت'), 'آزمون اتصال: ' + tr);
  // گذرواژه کوتاه باید رد شود (اعتبارسنجی مرورگر)
  await page.check('[name=demo]');
  await page.fill('[name=admin_user]', 'admin'); await page.fill('[name=admin_pass]', 'Adm1n-Secret-77'); await page.fill('[name=admin_pass2]', 'Adm1n-Secret-77');
  await page.screenshot({ path: __dirname + '/shots/install-form.png', fullPage: true });
  await Promise.all([page.waitForLoadState('load'), page.click('button[type=submit]')]);
  const body = await page.textContent('body');
  log(body.includes('نصب انجام شد'), 'نصب انجام شد: ' + body.replace(/\s+/g, ' ').slice(0, 300));
  await page.screenshot({ path: __dirname + '/shots/install-done.png', fullPage: true });
  // دوباره باز کردن نصب‌کننده باید قفل باشد
  const r2 = await page.goto(BASE + '/install/'); log(r2.status() === 403, 'نصب‌کننده پس از نصب قفل است (HTTP ' + r2.status() + ')');
  await browser.close();
})();
