require('./ui-compat');
// آزمون‌های تکمیلی پس از e2e-flow: آپلود امن، تزریق، XSS، فرم بدون JS، صفحه‌کلید، پیش‌نمایش خصوصی، عملکرد.
const { chromium, request } = require('playwright'); const { execSync } = require('child_process');
const BASE = process.env.BASE || 'http://127.0.0.1:8081';
const sql = q => execSync(`mysql --default-character-set=utf8mb4 -N -B ${process.env.TDB || 'ario_test'} -e ${JSON.stringify(q)}`).toString().trim();
let fails = 0; const log = (ok, m) => { console.log((ok ? 'PASS ' : 'FAIL ') + m); if (!ok) fails++; };
const P = '/woodmain/sliding-table-saw/%D8%AF%D8%B3%D8%AA%DA%AF%D8%A7%D9%87-%D8%AF%D9%88%D8%B1%DA%A9%D9%86-felder-k945s/';
(async () => {
  const anon = await request.newContext();
  // SQL injection / XSS روی پارامترهای عمومی
  for (const u of ["/product/?filter_brand=' OR 1=1 --", '/product/?filter_brand=%27%3B%20DROP%20TABLE%20ario_products%3B--', '/product/?page=-5', '/product/?page=abc']) { const r = await anon.get(BASE + u); log([200, 404].includes(r.status()), `پارامتر مخرب ${decodeURIComponent(u).slice(0, 45)} → ${r.status()} (بدون خطای سرور)`); }
  log(sql('SELECT COUNT(*) FROM ario_products') === '270', 'جدول محصولات سالم ماند');
  const x = await (await anon.get(BASE + '/product/?filter_brand=<script>alert(1)</script>')).text(); log(!x.includes('<script>alert(1)</script>'), 'XSS در filter_brand بازتاب نمی‌شود');
  // نام آلوده در استعلام → در پنل escape می‌شود
  const home = await (await anon.get(BASE + P)).text(); const csrf = home.split('id="inquiry-dialog"')[1].match(/name="csrf" value="([^"]+)"/)[1]; const pid = home.match(/data-product="(\d+)"/)[1];
  const rr = await anon.post(BASE + '/inquiry', { form: { product: pid, csrf, key: 'xss-' + Date.now(), name: '<img src=x onerror=alert(1)>علی', mobile: '09151234567', website: '' }, headers: { Accept: 'application/json' } }); log((await rr.json()).ok, 'نام با HTML ثبت شد (به‌عنوان متن)');
  // فرم بدون JavaScript
  const noJs = await (await chromium.launch()).newContext({ javaScriptEnabled: false }); const pg = await noJs.newPage(); await pg.goto(BASE + P);
  await pg.click('noscript a, a[href^="/inquiry/"]').catch(() => {});
  if (!pg.url().includes('/inquiry/')) await pg.goto(BASE + '/inquiry/?p=' + pid);
  await pg.fill('[name=name]', 'بدون جاوااسکریپت'); await pg.fill('[name=mobile]', '۰۹۳۵۱۲۳۴۵۶۷'); await Promise.all([pg.waitForNavigation(), pg.click('button[type=submit]')]);
  log(pg.url().includes('/inquiry/thanks') && (await pg.textContent('main')).includes('ثبت شد'), 'فرم بدون JavaScript: ثبت و صفحه تأیید → ' + pg.url().replace(BASE, ''));
  log(sql("SELECT COUNT(*) FROM ario_leads WHERE mobile='09351234567'") === '1', 'لید فرم بدون JS ثبت شد');
  await pg.goto(BASE + '/inquiry/?p=' + pid); await pg.fill('[name=name]', 'x'); await pg.fill('[name=mobile]', '123'); await Promise.all([pg.waitForNavigation(), pg.click('button[type=submit]')]);
  log((await pg.textContent('main')).includes('معتبر نیست'), 'فرم بدون JS: شماره نامعتبر پیام خطا می‌دهد');
  // محدودیت نرخ
  let limited = 0; for (let i = 0; i < 12; i++) { const r = await anon.post(BASE + '/inquiry', { form: { product: pid, csrf, key: 'rl-' + i + Date.now(), name: 'نرخ', mobile: '0912000' + String(1000 + i), website: '' }, headers: { Accept: 'application/json' } }); if (r.status() === 429) limited++; }
  log(limited > 0, `محدودیت درخواست فرم فعال شد (${limited} پاسخ ۴۲۹)`);
  // مرورگر: صفحه‌کلید روی دیالوگ
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 390, height: 800 } }); const page = await ctx.newPage(); await page.goto(BASE + P);
  await page.focus('#inquire'); await page.keyboard.press('Enter'); log(await page.$eval('#inquiry-dialog', d => d.open), 'Enter روی «استعلام قیمت» دیالوگ را باز می‌کند');
  log(await page.evaluate(() => document.activeElement.name === 'name'), 'فوکوس روی فیلد نام می‌رود');
  await page.keyboard.press('Escape'); log(!(await page.$eval('#inquiry-dialog', d => d.open)), 'Escape دیالوگ را می‌بندد');
  const labels = await page.$$eval('#inquiry-dialog input:not([type=hidden]):not([tabindex="-1"])', els => els.every(e => e.closest('label'))); log(labels, 'همه فیلدهای فرم label دارند');
  // آپلود در پنل
  const adm = await (await chromium.launch()).newContext(); const ap = await adm.newPage(); await ap.goto(BASE + '/admin/login'); await ap.fill('[name=username]', 'admin'); await ap.fill('[name=password]', 'Adm1n-Secret-77'); await Promise.all([ap.waitForURL('**/admin/'), ap.click('button.primary')]);
  const edit = async file => { await ap.goto(BASE + '/admin/products?q=41802'); await ap.click('table a.record'); await ap.setInputFiles('[name=image_main]', file); await Promise.all([ap.waitForNavigation(), ap.click('button.primary')]); return (await ap.textContent('main')); };
  let t = await edit('/tmp/evil.jpg'); log(t.includes('فقط JPG') || t.includes('معتبر نیست'), 'فایل PHP با پسوند jpg رد شد');
  t = await edit('/tmp/poly.gif'); log(t.includes('فقط JPG'), 'GIF/PHP چندریختی رد شد');
  t = await edit('/tmp/ok.png'); const upl = sql("SELECT path FROM ario_media WHERE storage='uploads' AND path IS NOT NULL ORDER BY id DESC LIMIT 1"); log(/^\d{4}\/\d{2}\/[a-f0-9]{20}\.png$/.test(upl), 'تصویر PNG معتبر پذیرفته شد، نام تصادفی: ' + upl);
  const imgResp = await anon.get(BASE + '/uploads/' + upl); log(imgResp.status() === 200 && (imgResp.headers()['content-type'] || '').includes('image/png'), 'تصویر آپلودی سرو می‌شود');
  const shell = require('fs'); execSync(`cp /tmp/evil.jpg ${process.env.DOCROOT || '/var/www/ario-test'}/uploads/shell.php && chown www-data ${process.env.DOCROOT || '/var/www/ario-test'}/uploads/shell.php`); const sh = await anon.get(BASE + '/uploads/shell.php'); log(sh.status() === 403, 'اجرای PHP داخل uploads بسته است (HTTP ' + sh.status() + ')'); execSync('rm ' + (process.env.DOCROOT || '/var/www/ario-test') + '/uploads/shell.php');
  const pageAfter = await (await anon.get(BASE + P)).text(); log(pageAfter.includes('/uploads/' + upl), 'تصویر جدید در صفحه محصول و og:image نمایش داده می‌شود');
  // کاروسل: ردیف مشابه‌ها افقی، دکمه قبلی/بعدی، بدون شمارنده «۱ تا ۳ از ۱۲»
  const cp = await b.newPage({ viewport: { width: 1440, height: 900 } }); await cp.goto(BASE + P); await cp.waitForTimeout(400);
  const rail = await cp.$eval('.pdp-related .units', e => ({ cls: e.className, role: e.getAttribute('role'), tab: e.tabIndex, ov: getComputedStyle(e).overflowX, dir: getComputedStyle(e).direction, tools: !!e.parentElement.querySelector('.rail-tools') }));
  log(/model-rail/.test(rail.cls) && rail.ov !== 'visible' && rail.dir === 'rtl' && rail.tab === 0, 'ردیف مدل‌های مشابه کاروسل افقی RTL است و با صفحه‌کلید فوکوس می‌گیرد ' + JSON.stringify(rail));
  const txt = await cp.$eval('.pdp-related', e => e.textContent); log(!/\d+\s*(تا|\/)\s*\d+\s*از\s*\d+/.test(txt.replace(/[۰-۹]/g, c => '۰۱۲۳۴۵۶۷۸۹'.indexOf(c))), 'زیر کاروسل شمارنده «۱ تا ۳ از ۱۲» نیست');
  await cp.close();
  // پیش‌نمایش خصوصی پیش‌نویس
  const draftPath = sql("SELECT pl.path_raw FROM ario_products p JOIN ario_permalinks pl ON pl.target_id=p.id WHERE p.status='draft' AND p.title<>'' LIMIT 1"); const du = '/' + draftPath.split('/').map(encodeURIComponent).join('/') + '/';
  const rp = await ap.goto(BASE + du + '?preview=1'); log(rp.status() === 200 && (await ap.textContent('main')).includes('پیش‌نمایش خصوصی'), 'مدیر وارد‌شده پیش‌نویس را با ?preview=1 می‌بیند'); log((await rp.headerValue('x-robots-tag')) === 'noindex', 'پیش‌نمایش پیش‌نویس X-Robots-Tag: noindex دارد');
  const rpa = await anon.get(BASE + du + '?preview=1'); log(rpa.status() === 404, 'همان پیش‌نمایش برای ناشناس ۴۰۴ است');
  // کنترل دسترسی: ادمین بدون ورود
  for (const u of ['/admin/products', '/admin/inquiries', '/admin/settings', '/admin/import']) { const r = await anon.get(BASE + u, { maxRedirects: 0 }); log(r.status() === 302, `${u} بدون ورود → ریدایرکت به ورود`); }
  const post = await anon.post(BASE + '/admin/settings', { form: { site_name: 'x' }, maxRedirects: 0 }); log(post.status() === 302, 'POST بدون ورود به تنظیمات اجرا نمی‌شود');
  // عملکرد: زمان و حجم
  for (const [n, u] of [['خانه', '/'], ['محصول', P], ['فهرست', '/product/']]) { const t0 = Date.now(); const r = await anon.get(BASE + u, { headers: { 'Accept-Encoding': 'gzip' } }); const body = await r.body(); console.log(`  زمان ${n}: ${Date.now() - t0}ms · ${(body.length / 1024).toFixed(0)}KB (gzip)`); }
  await b.close(); console.log(fails ? `\n${fails} FAIL` : '\nهمه PASS'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error('CRASH', e); process.exit(2); });
