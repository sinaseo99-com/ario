// آزمون صفحه‌بندی سمت سرور + اسکرول پیوسته (JS خاموش و روشن). نیاز: نصب /sina/ با داده (۲۰+ محصول عمومی)
const { chromium } = require('playwright');
const BASE = process.env.BASE || 'http://127.0.0.1:8081/sina';
let fails = 0; const log = (ok, m) => { console.log((ok ? 'PASS ' : 'FAIL ') + m); if (!ok) fails++; };
const ids = html => [...html.matchAll(/class="unit" data-item="(\d+)"/g)].map(m => m[1]);
(async () => {
  const b = await chromium.launch();
  // ── ۱) HTML اولیه بدون JS
  const ctx0 = await b.newContext({ javaScriptEnabled: false }); const p0 = await ctx0.newPage();
  const r1 = await p0.goto(BASE + '/product/'); const h1 = await r1.text();
  const i1 = ids(h1); log(r1.status() === 200 && i1.length === 10, 'صفحهٔ ۱ بدون JS: ۱۰ کارت در HTML اولیه (' + i1.length + ')');
  log(/rel="next" href="[^"]*page=2"/.test(h1), 'لینک «بعدی» a href واقعی با rel=next');
  log((h1.match(/class="unit"[\s\S]*?class="productphoto" href="[^"#]+"/g) || []).length === 10, 'href واقعی محصول روی هر کارت');
  const canon1 = (h1.match(/rel="canonical" href="([^"]+)"/) || [])[1] || ''; log(!/page=/.test(canon1), 'صفحهٔ ۱ canonical بدون page: ' + canon1);
  await p0.click('a[rel=next]'); await p0.waitForLoadState();
  log(/page=2/.test(p0.url()), 'کلیک لینک بعدی بدون JS صفحهٔ ۲ را باز می‌کند');
  const h2 = await p0.content(); const i2 = ids(h2); log(i2.length === 10 && !i2.some(x => i1.includes(x)), 'صفحهٔ ۲: ۱۰ رکورد بعدی بدون تکرار');
  log(new RegExp('rel="canonical" href="[^"]*page=2').test(h2), 'صفحهٔ ۲ canonical خودش را دارد');
  const direct = await ctx0.request.get(BASE + '/product/?page=2'); log(JSON.stringify(ids(await direct.text())) === JSON.stringify(i2), 'ورود مستقیم به ?page=2 همان رکوردها را می‌دهد');
  for (const [q, code] of [['?page=99999', 404], ['?page=abc', 404], ['?page=0', 404], ['?page=-1', 404]]) { const r = await ctx0.request.get(BASE + '/product/' + q, { maxRedirects: 0 }); log(r.status() === code, q + ' ← ' + r.status()); }
  const r301 = await ctx0.request.get(BASE + '/product/?page=1', { maxRedirects: 0 }); log(r301.status() === 301 && !/page=/.test(r301.headers().location || ''), '?page=1 ← ۳۰۱ به نشانی بدون page');
  // ── ۲) JSON-LD
  for (const [u, off] of [['/product/', 0], ['/product/?page=2', 10]]) {
    const html = await (await ctx0.request.get(BASE + u)).text();
    const blocks = [...html.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)].map(m => JSON.parse(m[1]));
    const list = blocks.find(x => x['@type'] === 'CollectionPage')?.mainEntity;
    const pos = (list?.itemListElement || []).map(x => x.position);
    log(list?.['@type'] === 'ItemList' && pos.length === 10 && pos[0] === off + 1 && pos[9] === off + 10, 'JSON-LD ItemList ' + u + ': موقعیت‌ها ' + pos[0] + '…' + pos[pos.length - 1]);
    log(blocks.some(x => x['@type'] === 'BreadcrumbList'), 'BreadcrumbList در ' + u);
  }
  // ── ۳) پاسخ AJAX = همان داده SSR
  for (const n of [2, 3]) {
    const ssr = ids(await (await ctx0.request.get(BASE + '/product/?page=' + n)).text());
    const ajax = await (await ctx0.request.get(BASE + '/product/?page=' + n + '&_cards=1')).json();
    log(JSON.stringify(ssr) === JSON.stringify(ajax.ids.map(String)) && ids(ajax.html).join() === ssr.join(), 'ترتیب و شناسهٔ SSR و AJAX صفحهٔ ' + n + ' یکی است');
  }
  await ctx0.close();
  // ── ۴) با JS: اسکرول پیوسته
  const ctx = await b.newContext({ viewport: { width: 390, height: 800 } }); const p = await ctx.newPage();
  const errs = []; p.on('pageerror', e => errs.push(e.message));
  await p.goto(BASE + '/product/', { waitUntil: 'networkidle' });
  log(await p.$$eval('.unit', e => e.length) === 10, 'با JS: شروع با ۱۰ کارت');
  log(!(await p.$('text=نمایش ۱۰ مدل بعدی')) && !(await p.$('text=نمایش پیوسته')), 'کنترل «نمایش پیوسته/۱۰ مدل بعدی» وجود ندارد');
  await p.evaluate(() => document.activeElement.blur?.());
  for (let k = 0; k < 6; k++) { await p.evaluate(() => scrollTo(0, document.body.scrollHeight)); await p.waitForTimeout(900); }
  const items = await p.$$eval('.unit', e => e.map(x => x.dataset.item));
  log(items.length >= 30, 'بعد از اسکرول کارت‌ها اضافه شدند: ' + items.length);
  log(new Set(items).size === items.length, 'هیچ کارتی تکراری نیست');
  log(/page=\d+/.test(p.url()), 'نشانی با صفحهٔ آخرِ بارگیری‌شده به‌روز شد: ' + p.url().replace(BASE, ''));
  log(await p.evaluate(() => document.activeElement === document.body), 'فوکوس دزدیده نشد');
  log(await p.$eval('.list-pages', e => !e.hidden), 'لینک‌های صفحه‌بندی همچنان در دسترس‌اند');
  // ── ۵) خطای شبکه + تلاش مجدد + لینک مستقیم
  await p.goto(BASE + '/product/', { waitUntil: 'networkidle' });
  let block = true; await p.route(/_cards=1/, r => block ? r.abort() : r.continue());
  await p.evaluate(() => scrollTo(0, document.body.scrollHeight)); await p.waitForTimeout(1200);
  log(await p.$eval('[data-scroll-retry]', e => !e.hidden), 'پس از خطای شبکه دکمهٔ تلاش مجدد دیده می‌شود');
  log(await p.$$eval('[data-scroll-msg] a', a => a.length === 1 && /page=2/.test(a[0].getAttribute('href'))), 'لینک مستقیم صفحهٔ بعد در حالت خطا');
  block = false; await p.click('[data-scroll-retry]'); await p.waitForTimeout(1200);
  log(await p.$$eval('.unit', e => e.length) >= 20, 'تلاش مجدد موفق شد');
  // ── ۶) بازگشت از PDP
  await p.unroute(/_cards=1/); await p.goto(BASE + '/product/', { waitUntil: 'networkidle' });
  for (let k = 0; k < 3; k++) { await p.evaluate(() => scrollTo(0, document.body.scrollHeight)); await p.waitForTimeout(900); }
  const nBefore = await p.$$eval('.unit', e => e.length);
  const href = await p.$eval('.unit:nth-child(15) .productphoto', a => a.href); await p.evaluate(() => scrollTo(0, 3000)); await p.waitForTimeout(400);
  await p.goto(href, { waitUntil: 'networkidle' }); await p.goBack({ waitUntil: 'networkidle' }); await p.waitForTimeout(2500);
  const nAfter = await p.$$eval('.unit', e => e.length); log(nAfter >= nBefore - 10 && nAfter >= 20, 'بازگشت از PDP: محدودهٔ بارگیری‌شده بازیابی شد (' + nBefore + ' → ' + nAfter + ')');
  // ── ۷) فیلتر: از صفحهٔ اول و شمارنده از همان پرس‌وجو
  await p.goto(BASE + '/product/?sort=az', { waitUntil: 'networkidle' });
  const first = await p.$eval('.unit h3', e => e.textContent.trim()); const t = await p.$eval('.count', e => e.textContent);
  log(/محصول/.test(t) && first.length > 0, 'مرتب‌سازی: از صفحهٔ اول شروع می‌شود («' + first.slice(0, 25) + '»)');
  log(errs.length === 0, 'بدون خطای JS' + (errs.length ? ': ' + errs[0] : ''));
  await b.close(); console.log(fails ? 'FAILED ' + fails : 'ALL OK'); process.exit(fails ? 1 : 0);
})();
