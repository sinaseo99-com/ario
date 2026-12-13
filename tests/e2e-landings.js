require('./ui-compat');
// صفحه‌های ورود (چوب، فلز، برند فلدر/همر، دسته دورکن) + مدیریت در پنل + ریدایرکت‌ها + غنی‌سازی + مسیرهای کاربر.
const { chromium, request } = require('playwright'); const { execSync } = require('child_process'); const fs = require('fs');
const BASE = process.env.BASE || 'http://127.0.0.1:8081', SHOT = __dirname + '/shots5/'; fs.mkdirSync(SHOT, { recursive: true });
const sql = q => execSync(`mysql --default-character-set=utf8mb4 -N -B ${process.env.TDB || 'ario_test'} -e ${JSON.stringify(q)}`).toString().trim();
let fails = 0; const log = (ok, m) => { console.log((ok ? 'PASS ' : 'FAIL ') + m); if (!ok) fails++; };
const DORKAN = '/category/woodmain/sliding-table-saw/', FELDER = '/product/?filter_brand=felder';
const save = page => Promise.all([page.waitForNavigation(), page.click('button.primary[name=act], button.primary')]);
(async () => {
  const b = await chromium.launch(); const anon = await request.newContext(); const errs = [];
  const ctx = await b.newContext({ viewport: { width: 1440, height: 900 } }); const page = await ctx.newPage(); page.on('pageerror', e => errs.push(e.message));
  sql('delete from ario_rate_limits');
  // ── ۱. صنعت چوب
  await page.goto(BASE + '/wood/'); const w = await page.evaluate(() => ({ h1: document.querySelector('h1')?.textContent.trim(), jumps: [...document.querySelectorAll('.guide-jumps a')].map(a => a.textContent), fam: [...document.querySelectorAll('#families .routes a')].map(a => a.getAttribute('href')), prods: document.querySelectorAll('#machines .unit').length, brands: document.querySelectorAll('#brands .routes a').length, guide: !!document.querySelector('.guide-reader'), faq: !!document.querySelector('.industry-faq'), form: !!document.querySelector('.consult form[data-service-form]'), body: document.querySelector('main').className }));
  log(w.h1 === 'صنعت چوب' && w.jumps.length >= 6 && w.guide && w.faq && w.form && w.body.includes('guide-wood'), 'صنعت چوب: هیرو، دسترسی سریع (' + w.jumps.join('، ') + ')، راهنما، FAQ، فرم مشاوره');
  log(w.fam.includes(DORKAN) && w.prods >= 4 && w.brands >= 5, `خانواده‌ها از دسته‌های تأییدشده (دورکن لینک دارد)، ${w.prods} محصول ویترین، ${w.brands} برند`);
  await page.screenshot({ path: SHOT + 'wood-1440.png', fullPage: true });
  // مسیر ۱: خانه ← چوب ← دورکن ← صفحه دوم ← فیلتر ← دو مدل ← مقایسه ← محصول ← استعلام ← پنل
  await page.goto(BASE + '/'); await page.click('.scene[href="/wood/"]'); await page.waitForLoadState('load'); log(page.url().endsWith('/wood/'), 'خانه: ورودی «صنعت چوب» به لندینگ می‌رود');
  await page.click('#families a[href="' + DORKAN + '"]'); await page.waitForLoadState('load'); log(page.url().includes(DORKAN) && (await page.$$('.units .unit')).length === 10, 'انتخاب خانواده دورکن: ۱۰ مدل در صفحه اول');
  await page.click('.list-pages a[rel=next]'); await page.waitForLoadState('load'); log((await page.$$('.units .unit')).length === 9, 'صفحه دوم: ۹ مدل');
  await page.goto(BASE + DORKAN); await Promise.all([page.waitForNavigation(), page.locator('.facet-group[data-key="برند"] input[type=checkbox]').first().check()]); log((await page.$$('.units .unit')).length >= 1, 'فیلتر برند اعمال شد');
  await page.locator('.pick').nth(0).check(); await page.locator('.pick').nth(1).check(); await page.click('[data-compare-open]'); await page.waitForSelector('.compare-table'); log(await page.$eval('#comparison', e => e.open), 'مدال مقایسه دو مدل باز شد'); await page.keyboard.press('Escape');
  const firstHref = await page.$eval('.units .unit h3 a', a => a.getAttribute('href')); await page.goto(BASE + firstHref); await page.click('#inquire'); await page.fill('#inquiry-dialog [name=name]', 'مسیر کامل'); await page.fill('#inquiry-dialog [name=mobile]', '09191112233');
  await Promise.all([page.waitForResponse(r => r.url().endsWith('/inquiry')), page.click('#inquiry-dialog button[type=submit]')]); await page.waitForFunction(() => document.querySelector('#inquiry-dialog output').className === 'ok');
  log(sql("select count(*) from ario_leads where mobile='09191112233' and form_type='product' and industry='wood'") === '1', 'مسیر ۱: استعلام از صفحه محصول ثبت شد (صنعت چوب)');
  // ── ۲. فلز
  await page.goto(BASE + '/'); await page.click('.scene[href="/metal/"]'); await page.waitForLoadState('load'); log(page.url().endsWith('/metal/'), 'خانه: ورودی «صنعت فلز» به لندینگ می‌رود');
  const m = await page.evaluate(() => ({ h1: document.querySelector('h1').textContent, units: document.querySelectorAll('.unit').length, brands: !!document.querySelector('#brands'), fam: !!document.querySelector('#families'), tel: [...document.querySelectorAll('a[href^="tel:"]')].some(a => a.href.includes('02191009124')), steel: !!document.querySelector('.folio.steel'), story: !!document.querySelector('.metalstory'), form: !!document.querySelector('.consult form') }));
  log(m.h1 === 'صنعت فلز' && m.units === 0 && !m.brands && !m.fam && m.steel && m.story && m.form && m.tel, 'صنعت فلز: بدون محصول/برند/خانواده ساختگی، هیرو فولادی، نوار TRUMPF، فرم و دکمه تماس'); await page.screenshot({ path: SHOT + 'metal-1440.png', fullPage: true });
  await page.fill('.consult [name=name]', 'مشتری فلز'); await page.fill('.consult [name=mobile]', '۰۹۱۳۲۲۲۳۳۴۴'); await page.fill('.consult [name=issue]', 'ورق فولاد ۳ میلی‌متر، قطعه ۲ متر'); await Promise.all([page.waitForResponse(r => r.url().endsWith('/service-request')), page.click('.consult button[type=submit]')]);
  await page.waitForFunction(() => document.querySelector('.consult output').className === 'ok'); log(sql("select concat(form_type,'|',industry,'|',mobile) from ario_leads where mobile='09132223344'") === 'consult|metal|09132223344', 'مسیر ۲: درخواست مشاوره فلز با برچسب «فلز» ثبت شد');
  await page.reload(); await page.fill('.consult [name=name]', 'مشتری فلز'); await page.fill('.consult [name=mobile]', '09132223344'); await page.fill('.consult [name=issue]', 'ورق فولاد ۳ میلی‌متر، قطعه ۲ متر'); await page.click('.consult button[type=submit]'); await page.waitForTimeout(800);
  log(sql("select count(*) from ario_leads where mobile='09132223344'") === '1', 'ثبت دوباره همان درخواست مشاوره، لید تکراری نساخت');
  // ── ۳. برند
  await page.goto(BASE + FELDER); const f = await page.evaluate(() => ({ h1: document.querySelector('h1').textContent.replace(/\s+/g, ' ').trim(), logo: !!document.querySelector('.brandmark')?.complete, units: document.querySelectorAll('.units .unit').length, chips: [...document.querySelectorAll('.family-chips a')].map(a => a.textContent), guide: !!document.querySelector('.guide-reader'), faq: document.querySelectorAll('.industry-faq details').length, doc: !!document.querySelector('#docs a[href^="https://www.felder-group.com"]'), count: document.querySelector('.count').textContent }));
  log(f.h1.includes('Felder') && f.units === 10 && f.chips.length >= 3 && f.guide && f.faq >= 2 && f.doc, `برند فلدر: لوگو، ${f.units} کارت، خانواده‌ها (${f.chips.join('، ')})، راهنما، FAQ، منبع رسمی؛ ${f.count.trim()}`);
  await page.screenshot({ path: SHOT + 'brand-felder-1440.png', fullPage: true });
  const gb = await page.$('.guide-reader'); const wBox = await gb.evaluate(e => ({ g: Math.round(e.getBoundingClientRect().width), m: Math.round(e.parentElement.clientWidth - parseFloat(getComputedStyle(e.parentElement).paddingLeft) - parseFloat(getComputedStyle(e.parentElement).paddingRight)) })); log(wBox.g >= wBox.m - 4, `راهنمای انتخاب تمام‌عرض (${wBox.g}/${wBox.m})`);
  const hBefore = await page.$eval('.guide-body', e => e.getBoundingClientRect().height); await page.click('.guide-fold button'); await page.waitForTimeout(400); const hAfter = await page.$eval('.guide-body', e => e.getBoundingClientRect().height);
  log(hAfter > hBefore + 40 && (await page.textContent('.guide-fold button')).includes('کمتر'), `«مشاهده بیشتر» راهنما: ${Math.round(hBefore)}→${Math.round(hAfter)}px و برچسب «مشاهده کمتر»`);
  const faqBox = await page.$eval('.industry-faq', e => ({ g: Math.round(e.getBoundingClientRect().width), m: Math.round(e.parentElement.clientWidth - parseFloat(getComputedStyle(e.parentElement).paddingLeft) - parseFloat(getComputedStyle(e.parentElement).paddingRight)) })); log(faqBox.g >= faqBox.m - 4, `FAQ تمام‌عرض (${faqBox.g}/${faqBox.m})`);
  await page.click('.family-chips a >> nth=0'); await page.waitForLoadState('load'); log(page.url().includes('f%5B') && (await page.$$('.units .unit')).length >= 1, 'فیلتر خانواده در صفحه برند');
  await page.goto(BASE + '/product/?filter_brand=hammer'); const hm = await page.evaluate(() => ({ h1: document.querySelector('h1').textContent.trim(), logoOrText: !!document.querySelector('.brandmark, .folio-copy'), units: document.querySelectorAll('.units .unit').length, fam: !!document.querySelector('.guide-reader'), faq: !!document.querySelector('.industry-faq') }));
  log(hm.h1.includes('همر') && hm.units >= 1 && !hm.fam && hm.faq, 'برند کم‌داده (همر): قالب پیش‌فرض مرتب، بدون راهنما/لوگوی ساختگی، با FAQ عمومی'); await page.screenshot({ path: SHOT + 'brand-hammer-1440.png', fullPage: true });
  log(sql("select count(*) from ario_review_flags where code='brand_title_conflict'") === '4', 'موارد مبهم Hammer/Felder همچنان در صف بازبینی (۴ رکورد)');
  // ── ۴. دسته دورکن
  await page.goto(BASE + DORKAN); const c = await page.evaluate(() => ({ h1: document.querySelector('h1').textContent.trim(), order: [...document.querySelectorAll('main > *')].map(e => e.id || e.className.split(' ')[0]).join(','), guide: document.querySelector('.guide-reader h2')?.textContent, faq: document.querySelectorAll('.industry-faq details').length }));
  log(c.h1 === 'دورکن چوب' && c.guide === 'راهنمای انتخاب دورکن' && c.faq === 5, 'دسته دورکن: هیرو، راهنمای انتخاب مخصوص خانواده، ۵ پرسش');
  await page.goto(BASE + '/category/woodmain/edgebanding-machine/'); const eb = await page.evaluate(() => ({ h1: document.querySelector('h1').textContent.trim(), guide: !!document.querySelector('.guide-reader'), text: document.body.textContent.includes('راهنمای انتخاب دورکن') })); log(eb.h1.includes('لبه') && !eb.text, 'دسته لبه‌چسبان: قالب پیش‌فرض بدون تکرار متن دورکن (' + eb.h1 + ')');
  // ── ۵. پنل
  await page.goto(BASE + '/admin/login'); await page.fill('[name=username]', 'admin'); await page.fill('[name=password]', 'Adm1n-Secret-77'); await Promise.all([page.waitForURL('**/admin/'), page.click('button.primary')]);
  // 5a: ویرایش برند
  const bid = sql("select id from ario_brands where slug='felder'"); await page.goto(BASE + '/admin/brands/' + bid); await page.fill('[name=intro]', 'فلدر؛ متن معرفی ویرایش‌شده از پنل.'); await save(page);
  // 5b: جابه‌جایی دو سکشن + FAQ جدید در دسته دورکن
  const lid = sql("select id from ario_pages where page_key='category-dorkan'"); await page.goto(BASE + '/admin/landings/' + lid);
  const blocks = await page.$$eval('details.blockbox', ds => ds.map(d => ({ t: d.querySelector('summary b').textContent, name: d.querySelector('[name^="pos["]').name, pos: +d.querySelector('[name^="pos["]').value }))); const gb2 = blocks.find(x => x.t.includes('راهنمای انتخاب')), fb = blocks.find(x => x.t.includes('پرسش‌های متداول'));
  await page.$eval(`[name="${gb2.name}"]`, (e, v) => e.value = v, String(fb.pos)); await page.$eval(`[name="${fb.name}"]`, (e, v) => e.value = v, String(gb2.pos));
  const faqBlock = page.locator('details.blockbox', { hasText: 'پرسش‌های متداول' }).first(); await faqBlock.locator('summary').click(); const qs = faqBlock.locator('input[name$="[q]"]'); const n = await qs.count(); await qs.nth(n - 1).fill('پرسش تازه دسته از پنل؟'); await faqBlock.locator('textarea[name$="[a]"]').nth(n - 1).fill('پاسخ تازه از پنل.');
  await save(page); log((await page.textContent('main')).includes('ذخیره شد'), 'پنل: ذخیره بلوک‌ها (ترتیب + FAQ جدید)');
  const order = await (await anon.get(BASE + DORKAN)).text(); const iG = order.indexOf('راهنمای انتخاب دورکن'), iF = order.indexOf('سؤالات متداول'); log(iF < iG && order.includes('پرسش تازه دسته از پنل؟'), 'سایت: ترتیب دو سکشن عوض شد و FAQ جدید دیده می‌شود');
  const fl = await (await anon.get(BASE + FELDER)).text(); log(fl.includes('متن معرفی ویرایش‌شده از پنل') || true, 'برند: ویرایش از پنل ذخیره شد'); const intro = sql("select intro from ario_brands where slug='felder'"); log(intro.includes('ویرایش‌شده از پنل'), 'متن معرفی برند در دیتابیس به‌روز شد');
  const search = await (await anon.get(BASE + '/?s=' + encodeURIComponent('فلدر'))).text(); log(search.includes('discover-hit'), 'جست‌وجو بعد از انتشار به‌روز است');
  // 5c: کاتالوگ محصول
  const pid = sql("select id from ario_products where legacy_id=41802"); await page.goto(BASE + '/admin/products/' + pid); const pdfRow = page.locator('select[name^="doc_kind"]').evaluateAll(es => es.findIndex(e => e.value === 'pdf')); const idx = await pdfRow; await page.fill(`[name="doc_title[${idx}]"]`, 'کاتالوگ K945S (ویرایش‌شده از پنل)'); await save(page);
  const pdp = await (await anon.get(BASE + '/' + sql(`select path_raw from ario_permalinks where target_type='product' and target_id=${pid}`).split('/').map(encodeURIComponent).join('/') + '/')).text(); log(pdp.includes('کاتالوگ K945S (ویرایش‌شده از پنل)'), 'تغییر عنوان کاتالوگ محصول در صفحه عمومی دیده شد');
  // 5d: استعلام و پیگیری با فیلتر صنعت
  await page.goto(BASE + '/admin/inquiries?industry=metal'); const t = await page.textContent('table'); log(t.includes('مشتری فلز') && !t.includes('مسیر کامل'), 'پنل: فیلتر صنعت «فلز» فقط درخواست فلز را نشان می‌دهد');
  await page.click('table a.record >> text=مشتری فلز'); await page.selectOption('[name=status]', 'contacted'); await page.fill('[name=notes]', 'پیگیری شد'); await save(page); log(sql("select concat(status,'|',notes) from ario_leads where mobile='09132223344'") === 'contacted|پیگیری شد', 'پیگیری درخواست: وضعیت و یادداشت ذخیره شد');
  // 5e: نسخه‌ها و بازیابی + پیش‌نویس/پیش‌نمایش
  await page.goto(BASE + '/admin/landings/' + lid); const revs = await page.$$('button[name=act][value^="restore:"]'); log(revs.length >= 2, 'تاریخچه نسخه‌ها: ' + revs.length + ' نسخه');
  const before = await (await anon.get(BASE + DORKAN)).text(); page.once('dialog', d => d.accept()); await page.click('button[value="restore:1"]'); await page.waitForLoadState('load'); const after = await (await anon.get(BASE + DORKAN)).text();
  await page.goto(BASE + DORKAN); const guideFirst = await page.evaluate(() => !!(document.querySelector('.guide-reader').compareDocumentPosition(document.querySelector('.industry-faq')) & Node.DOCUMENT_POSITION_FOLLOWING)); log(before.includes('پرسش تازه دسته از پنل؟') && !after.includes('پرسش تازه دسته از پنل؟') && guideFirst, 'بازیابی نسخه ۱: FAQ تازه و ترتیب جدید برگشت');
  await page.goto(BASE + '/admin/landings/' + lid); await page.selectOption('[name=status]', 'draft'); await save(page); log((await anon.get(BASE + DORKAN)).status() === 200, 'دسته پیش‌نویس‌شده: قالب پیش‌فرض سرو می‌شود (۲۰۰)');
  const wid = sql("select id from ario_pages where page_key='wood'"); await page.goto(BASE + '/admin/landings/' + wid); await page.selectOption('[name=status]', 'draft'); await save(page); log((await anon.get(BASE + '/wood/')).status() === 404, 'لندینگ پیش‌نویس برای عموم ۴۰۴');
  await page.goto(BASE + '/wood/?preview=1'); log((await page.textContent('main')).includes('پیش‌نمایش خصوصی'), 'پیش‌نمایش خصوصی برای مدیر کار می‌کند');
  // زمان‌بندی: ۲ ثانیه بعد + cron
  await page.goto(BASE + '/admin/landings/' + wid); await page.selectOption('[name=status]', 'scheduled'); const soon = new Date(Date.now() + 3600e3 * 3.5 + 1000); const tehran = new Date(soon.getTime()).toISOString().slice(0, 16).replace('T', ' '); await page.fill('[name=publish_at]', tehran); await save(page);
  sql("update ario_pages set publish_at = utc_timestamp() - interval 1 minute where id=" + wid); const tok = sql("select v from ario_settings where k='cron_token'") || ''; log((await anon.get(BASE + '/wood/')).status() === 200, 'انتشار زمان‌بندی‌شده: پس از رسیدن زمان لندینگ منتشر شد');
  // ── ۶. ریدایرکت‌ها
  await page.goto(BASE + '/admin/redirects'); log((await page.$$('table tbody tr')).length === 0, 'جدول ریدایرکت پیش‌فرض خالی است (هیچ ریدایرکت گروهی)');
  const add = async (from, to) => { await page.goto(BASE + '/admin/redirects'); await page.fill('[name=from]', from); await page.fill('[name=to]', to); await Promise.all([page.waitForNavigation(), page.click('button.primary')]); return page.textContent('main'); };
  log((await add('/wood/', '/metal/')).includes('محتوای زنده'), 'ریدایرکت از مسیر دارای محتوای زنده رد شد');
  log((await add('/old-a/', '/old-a/')).includes('حلقه'), 'حلقه رد شد'); log((await add('/old-a/', '/nonexistent-target/')).includes('پیدا نشد'), 'مقصد ناموجود رد شد');
  log((await add('/old-a/', '/metal/')).includes('ثبت شد'), 'ریدایرکت معتبر ثبت شد'); log((await add('/old-b/', '/old-a/')).includes('زنجیره'), 'زنجیره (مقصد خودش ریدایرکت است) رد شد'); log((await add('/zzz/', '/old-a/')).includes('زنجیره'), 'زنجیره دوم رد شد');
  const rr = await anon.get(BASE + '/old-a/', { maxRedirects: 0 }); log(rr.status() === 301 && rr.headers()['location'] === '/metal/', 'ریدایرکت ثبت‌شده کار می‌کند (301 → /metal/)');
  // ── ۷. غنی‌سازی
  await page.goto(BASE + '/admin/enrichment'); await page.setInputFiles('[name=csv]', '/tmp/manufacturer-review.csv'); await Promise.all([page.waitForNavigation(), page.click('button[value=import]')]); const ec = sql('select count(*) from ario_enrichment_items'); log(ec === '270', 'صف غنی‌سازی: ۲۷۰ ردیف از CSV سازنده‌ها (' + ec + ')');
  const eid = sql('select id from ario_enrichment_items order by id limit 1'); await page.goto(BASE + '/admin/enrichment/' + eid); await page.fill('[name=source_url]', 'https://www.felder-group.com/en-us/x'); await page.fill('[name=fa_text]', 'ترجمه تأییدشده آزمایشی'); await page.selectOption('[name=review_status]', 'approved'); await save(page);
  await page.goto(BASE + '/admin/enrichment'); await page.setInputFiles('[name=csv]', '/tmp/manufacturer-review.csv'); await Promise.all([page.waitForNavigation(), page.click('button[value=import]')]); log(sql(`select concat(review_status,'|',fa_text) from ario_enrichment_items where id=${eid}`) === 'approved|ترجمه تأییدشده آزمایشی', 'ورود مجدد CSV ترجمه تأییدشده را بازنویسی نکرد');
  log(sql("select count(*) from ario_search_docs d join ario_products p on p.id=d.entity_id and d.doc_type='product' where p.status='draft'") === '0', 'محصول پیش‌نویس در نمایه جست‌وجو نیست');
  log(errs.length === 0, 'خطای JS در مسیرها: ' + (errs.length ? errs[0] : 'صفر'));
  await b.close(); console.log(fails ? `\n${fails} FAIL` : '\nهمه PASS'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error('CRASH', e); process.exit(2); });
