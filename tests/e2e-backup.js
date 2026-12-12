// بکاپ و بازیابی از پنل: ساخت، اعتبارسنجی، تغییر داده، بازیابی، بازگشت داده
const { chromium } = require('playwright'); const cp = require('child_process');
const BASE = process.env.BASE || 'http://127.0.0.1:8081/sina', DB = process.env.DB || 'ario_test';
const sql = q => cp.execFileSync('mysql', ['--default-character-set=utf8mb4', DB, '-N', '-e', q], { encoding: 'utf8' }).trim();
let bad = 0; const T = (ok, m) => { console.log((ok ? '  OK  ' : '  FAIL ') + m); if (!ok) bad++; };
(async () => {
  const b = await chromium.launch(); const a = await (await b.newContext()).newPage(); a.on('dialog', d => d.accept());
  await a.goto(BASE + '/admin/login'); await a.fill('[name=username]', 'admin'); await a.fill('[name=password]', process.env.ADMIN_PASS || 'Adm1n-Secret-77'); await Promise.all([a.waitForURL('**/admin/**'), a.click('button.primary')]);
  await a.goto(BASE + '/admin/backups'); await Promise.all([a.waitForNavigation(), a.click('button[value=backup]')]);
  const n = sql("select count(*) from ario_backups where state='ok'"); T(+n >= 1, 'بکاپ ساخته و معتبر ثبت شد (' + n + ')');
  const marker = 'BK-' + Date.now(); sql(`update ario_settings set v='${marker}' where k='site_name'`);
  const id = sql("select max(id) from ario_backups where state='ok'");
  const row = a.locator('tr', { hasText: 'manual' }).first();
  const f = a.locator(`form:has(button[value=restore][name=act]), form:has(button[value=restore])`).first();
  await a.goto(BASE + '/admin/backups'); const rb = a.locator('button[value=restore]').first();
  T(await rb.count() > 0, 'دکمهٔ بازیابی هست');
  if (await rb.count()) { await Promise.all([a.waitForNavigation(), rb.click()]); }
  const after = sql("select v from ario_settings where k='site_name'"); T(after !== marker, 'پس از بازیابی، تغییرِ بعد از بکاپ برگشت (' + after + ')');
  await a.goto(BASE + '/admin/'); T((await a.title()) !== '' && !(await a.content()).includes('خطا'), 'پنل پس از بازیابی بالا است');
  await b.close(); console.log(bad ? 'FAILED ' + bad : 'ALL OK'); process.exit(bad ? 1 : 0);
})().catch(e => { console.log('CRASH', e.message); process.exit(1); });
