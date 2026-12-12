// صفحه‌بندی و اسکرول پیوسته روی پایگاه با ۲۰+ محصول: ترتیب، بدون تکرار/جاافتادگی، فیلتر، بازگشت، پایان، خزنده = انسان
const { chromium } = require('playwright');
const BASE = process.env.BASE || 'http://127.0.0.1:8081/sina';
let bad = 0; const T = (ok, m) => { console.log((ok ? '  OK  ' : '  FAIL ') + m); if (!ok) bad++; };
const ids = h => [...h.matchAll(/class="unit" data-item="(\d+)"/g)].map(m => m[1]);
(async () => {
  const b = await chromium.launch();
  const UA_BOT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', UA_H = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/120 Safari/537.36';
  const get = async (u, ua) => (await (await b.newContext({ userAgent: ua, javaScriptEnabled: false })).request.get(BASE + u, { headers: { 'User-Agent': ua } })).text();
  const total = +(await get('/product/', UA_H)).match(/([\d٠-٩۰-۹][\d٠-٩۰-۹,]*)\s*محصول/)?.[1].replace(/[٠-٩۰-۹]/g, d => '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹'.indexOf(d) % 10) || 0;
  const pages = Math.ceil(total / 10); T(total > 20, `پایگاه آزمون بیش از ۲۰ محصول دارد (${total} محصول، ${pages} صفحه)`);
  // ۱) خزنده و انسان یک HTML می‌گیرند (بدون JS)
  for (const u of ['/product/', '/product/?page=2']) { const [x, y] = [await get(u, UA_BOT), await get(u, UA_H)]; T(JSON.stringify(ids(x)) === JSON.stringify(ids(y)) && ids(x).length === 10, `خزنده = انسان برای ${u}: ${ids(x).length} کارت یکسان`); }
  // ۲) صفحهٔ ۲ بدون JS از لینک HTML
  const nojs = await (await b.newContext({ javaScriptEnabled: false })).newPage(); await nojs.goto(BASE + '/product/'); await Promise.all([nojs.waitForLoadState(), nojs.click('a[rel=next]')]);
  const p2 = ids(await nojs.content()), p1 = ids(await get('/product/', UA_H)); T(p2.length === 10 && !p2.some(i => p1.includes(i)) && /page=2/.test(nojs.url()), 'JS خاموش: پیوند «بعدی» ۱۰ محصول بعدی را باز کرد');
  // ۳) ترتیب سرور کل فهرست (ground truth)
  const truth = []; for (let n = 1; n <= pages; n++) truth.push(...ids(await get('/product/' + (n > 1 ? '?page=' + n : ''), UA_H)));
  T(truth.length === total && new Set(truth).size === total, `مجموع صفحه‌های سروری ${truth.length} = ${total} و بدون تکرار`);
  // ۴) JS روشن: اسکرول تا پایان
  const c = await b.newContext({ viewport: { width: 1280, height: 900 } }); const p = await c.newPage(); let fetches = 0; p.on('request', r => { if (r.url().includes('_cards=1')) fetches++; });
  await p.goto(BASE + '/product/'); await p.waitForSelector('.units .unit');
  for (let i = 0; i < pages + 8; i++) { await p.evaluate(() => window.scrollTo(0, document.body.scrollHeight)); await p.waitForTimeout(500); if (await p.locator('[data-scroll-msg]').textContent().then(t => /همهٔ مدل/.test(t)).catch(() => false)) break; }
  const got = await p.$$eval('.units .unit', els => els.map(e => e.dataset.item)); T(JSON.stringify(got) === JSON.stringify(truth), `بارگذاری خودکار: ${got.length} کارت، ترتیب دقیقاً برابر ترتیب سرور (بدون تکرار/جاافتادگی)`);
  T(/همهٔ مدل‌ها نمایش داده شد/.test(await p.locator('[data-scroll-msg]').textContent()), 'پایان نتایج: پیام «همهٔ مدل‌ها نمایش داده شد»');
  const f0 = fetches; await p.evaluate(() => window.scrollTo(0, 0)); await p.evaluate(() => window.scrollTo(0, document.body.scrollHeight)); await p.waitForTimeout(1200); T(fetches === f0, 'پس از پایان، درخواست اضافه ارسال نمی‌شود (' + fetches + ')');
  // ۵) تغییر فیلتر (برند) ← فهرست تازه، نه ادامهٔ قبلی
  const brand = await p.$$eval('a[href*="filter_brand="]', as => (as[0] ? new URL(as[0].href).searchParams.get('filter_brand') : ''));
  const fb = brand || 'AES'; await p.goto(BASE + '/product/?filter_brand=' + encodeURIComponent(fb)); await p.waitForSelector('.units .unit');
  const fTruth = []; for (let n = 1; n < 40; n++) { const h = await get('/product/?filter_brand=' + encodeURIComponent(fb) + (n > 1 ? '&page=' + n : ''), UA_H); const i = ids(h); if (!i.length) break; fTruth.push(...i); if (!/rel="next"/.test(h)) break; }
  for (let i = 0; i < 10; i++) { await p.evaluate(() => window.scrollTo(0, document.body.scrollHeight)); await p.waitForTimeout(450); }
  const fGot = await p.$$eval('.units .unit', els => els.map(e => e.dataset.item)); T(fTruth.length > 0 && fTruth.length < total && JSON.stringify(fGot) === JSON.stringify(fTruth), `فیلتر برند «${fb}»: ${fGot.length} کارت فقط از همان فیلتر، برابر ترتیب سرور`);
  // ۶) بازگشت مرورگر: فهرست پایه ← فیلتر ← back
  await p.goto(BASE + '/product/'); await p.waitForSelector('.units .unit'); await p.goto(BASE + '/product/?filter_brand=' + encodeURIComponent(fb)); await p.goBack(); await p.waitForSelector('.units .unit');
  T(/\/product\/$/.test(p.url()) && (await p.$$eval('.units .unit', e => e.length)) === 10, 'بازگشت مرورگر: فهرست پیش از فیلتر با ۱۰ کارت اولیه');
  // ۷) بازگشت از صفحهٔ محصول پس از ۳ صفحه
  for (let i = 0; i < 4; i++) { await p.evaluate(() => window.scrollTo(0, document.body.scrollHeight)); await p.waitForTimeout(600); }
  const n1 = await p.$$eval('.units .unit', e => e.length); await Promise.all([p.waitForLoadState(), p.locator('.units .unit .productphoto').nth(5).click()]); await p.goBack(); await p.waitForSelector('.units .unit'); await p.waitForTimeout(2500);
  const n2 = await p.$$eval('.units .unit', e => e.length); T(n1 >= 30 && n2 >= n1 - 10, `بازگشت از محصول: ${n2} کارت بازیابی شد (پیش از رفتن ${n1})`);
  console.log(bad ? 'FAILED ' + bad : 'ALL OK'); await b.close(); process.exit(bad ? 1 : 0);
})().catch(e => { console.log('CRASH', e.message.split('\n')[0]); process.exit(1); });
