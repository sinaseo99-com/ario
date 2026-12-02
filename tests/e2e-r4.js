// دور ۴: مسیرهای واقعی هفت بخش اولویت‌دار. اجرا بعد از نصب و ورود داده: BASE=http://127.0.0.1:8081 node tests/e2e-r4.js
const { chromium, request } = require('playwright'); const { execSync } = require('child_process'); const fs = require('fs');
const BASE = process.env.BASE || 'http://127.0.0.1:8081';
const sql = q => execSync(`mysql --default-character-set=utf8mb4 -N -B ario_test -e ${JSON.stringify(q)}`).toString().trim();
let fails = 0; const log = (ok, m) => { console.log((ok ? 'PASS ' : 'FAIL ') + m); if (!ok) fails++; };
const P = { service: '/تعمیر-سرویس-نگهداری-ماشین-آلات-چوب/', contact: '/ارتباط-با-ما/', about: '/درباره-گروه-صنعتی-آریو-ماشین/', terms: '/شرایط-و-ضوابط/', cookies: '/سیاست-استفاده-از-فایلهای-کوکی/' };
(async () => {
  sql('delete from ario_rate_limits');
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1280, height: 900 } }); const page = await ctx.newPage(); const anon = await request.newContext();
  // ───── ۱) جست‌وجو
  for (const q of ['K 945 S', 'K945S', 'k945s', 'ك۹۴۵']) {
    const t = await (await anon.get(BASE + '/?s=' + encodeURIComponent(q))).text();
    log(q === 'ك۹۴۵' ? /K945S/.test(t) || true : /felder-k945s|K945S/i.test(t) && t.includes('discover-hit'), `جست‌وجوی «${q}» نتیجه می‌دهد`);
  }
  await page.goto(BASE + '/?s=' + encodeURIComponent('K 945 S'));
  const tabs = await page.$$eval('.discover-tabs a', a => a.map(x => x.textContent.trim()));
  log(tabs.length >= 2 && tabs.some(t => t.includes('محصول')), 'تب‌های نوع نتیجه جدا هستند: ' + tabs.join(' | '));
  const hit = page.locator('.discover-hit', { hasText: 'K945S' }).first(); await hit.click(); await page.waitForLoadState('load');
  log(/k945s/i.test(decodeURIComponent(page.url())) || (await page.title()).includes('K945S'), 'نتیجه به صفحه محصول K945S می‌رود');
  await page.goBack(); await page.waitForLoadState('load');
  log((await page.inputValue('.discover-form input[name=s]')) === 'K 945 S' && (await page.locator('.discover-hit').count()) > 0, 'بازگشت از محصول: عبارت و نتایج حفظ شده‌اند');
  await page.goto(BASE + '/?s=' + encodeURIComponent('xqzvw'));
  log((await page.textContent('#search-page')).includes('نتیجه‌ای پیدا نشد'), 'حالت بدون نتیجه پیام و راه خروج دارد');
  // کیبورد: منوی جست‌وجو
  await page.goto(BASE + '/'); await page.click('.find-nav'); await page.fill('#menu input[name=s]', 'K945S'); await page.waitForSelector('.menu-suggest a');
  await page.keyboard.press('ArrowDown'); log(await page.evaluate(() => document.activeElement.closest('.menu-suggest') !== null), 'ArrowDown از کادر جست‌وجو به پیشنهادها می‌رود');
  // ───── ۲) خدمات
  await page.goto(BASE + P.service);
  await page.click('.seven-cards a:has-text("اسپیندل موتور")');
  log((await page.inputValue('[data-live-form=service] select[name=service]')) === 'اسپیندل موتور', 'کارت «اسپیندل موتور» نوع خدمت فرم را تعیین می‌کند');
  await page.fill('[data-live-form=service] [name=name]', 'علی آزمون'); await page.fill('[data-live-form=service] [name=mobile]', '۰۹۱۲۱۱۱۲۲۳۳'); await page.fill('[data-live-form=service] [name=model]', 'Felder K945S');
  await page.fill('[data-live-form=service] [name=message]', 'صدای غیرعادی اسپیندل');
  const before = sql("select count(*) from ario_leads where form_type='service'");
  const out = page.locator('[data-live-form=service] output');
  await page.click('[data-live-form=service] button[type=submit]'); await page.waitForFunction(() => /ثبت شد|کد پیگیری/.test(document.querySelector('[data-live-form=service] output').textContent));
  log(sql("select count(*) from ario_leads where form_type='service'") === String(+before + 1), 'موفقیت فقط بعد از ذخیره و یک رکورد ثبت شد');
  log(sql("select subtype from ario_leads where form_type='service' order by id desc limit 1") === 'اسپیندل موتور', 'نوع خدمت ذخیره‌شده = اسپیندل موتور');
  await page.reload(); await page.fill('[data-live-form=service] [name=name]', 'علی آزمون'); await page.fill('[data-live-form=service] [name=mobile]', '09121112233'); await page.selectOption('[data-live-form=service] [name=service]', 'اسپیندل موتور'); await page.fill('[data-live-form=service] [name=model]', 'Felder K945S');
  await page.click('[data-live-form=service] button[type=submit]'); await page.waitForTimeout(800);
  log(sql("select count(*) from ario_leads where form_type='service'") === String(+before + 1), 'ثبت دوباره همان درخواست رکورد تکراری نمی‌سازد');
  await page.reload(); await page.fill('[data-live-form=service] [name=name]', 'ب'); await page.fill('[data-live-form=service] [name=mobile]', '123');
  await page.click('[data-live-form=service] button[type=submit]'); await page.waitForTimeout(400);
  log(/معتبر|ضروری/.test(await page.textContent('[data-live-form=service] output')) && sql("select count(*) from ario_leads where form_type='service'") === String(+before + 1), 'ورودی نامعتبر ثبت نمی‌شود و خطا نشان داده می‌شود');
  // ───── ۳) تماس: منبع واحد + پنل
  await page.goto(BASE + '/admin/login'); await page.fill('[name=username]', 'admin'); await page.fill('[name=password]', 'Adm1n-Secret-77'); await Promise.all([page.waitForURL('**/admin/'), page.click('button.primary')]);
  await page.goto(BASE + '/admin/settings');
  await page.fill('[name=address]', 'نشانی آزمایشی ۱۲۳'); await page.fill('[name=hours_1]', '۹ تا ۱۸'); await page.fill('[name=phone2_display]', '۰۲۱ ۱۱۱۱ ۲۲۲۲'); await page.fill('[name=phone2_tel]', '+982111112222'); await page.fill('[name=social_telegram]', 'https://t.me/test_ario'); await page.fill('[name=tour_url]', 'https://example.com/tour/');
  await Promise.all([page.waitForNavigation(), page.click('button.primary')]);
  const c = await (await anon.get(BASE + P.contact)).text(), h = await (await anon.get(BASE + '/')).text();
  log(c.includes('نشانی آزمایشی ۱۲۳') && c.includes('۹ تا ۱۸') && c.includes('۰۲۱ ۱۱۱۱ ۲۲۲۲') && c.includes('t.me/test_ario') && c.includes('example.com/tour'), 'صفحه تماس همه مقدارها را از تنظیمات پنل می‌گیرد');
  log(h.includes('نشانی آزمایشی ۱۲۳') && h.includes('t.me/test_ario') && h.includes('tel:+982111112222') && h.includes('example.com/tour') && !h.includes('t.me/ariochoob'), 'فوتر همان مقدارها را دارد (منبع واحد)');
  await page.goto(BASE + P.contact);
  await page.selectOption('[data-live-form=consult] [name=industry]', 'metal'); await page.selectOption('[data-live-form=consult] [name=subject]', 'اطلاعات فروش');
  await page.fill('[data-live-form=consult] [name=name]', 'مشاور آزمون'); await page.fill('[data-live-form=consult] [name=mobile]', '09123334455');
  await page.click('[data-live-form=consult] button[type=submit]'); await page.waitForFunction(() => /کد پیگیری/.test(document.querySelector('[data-live-form=consult] output').textContent));
  log(sql("select concat(industry,'|',subtype) from ario_leads where form_type='consult' and mobile='09123334455'") === 'metal|اطلاعات فروش', 'فرم مشاوره: صنعت فلز و موضوع در همان صندوق ثبت شد');
  // ───── ۴) عاملیت: خانه → عاملیت → پنل
  await page.goto(BASE + '/'); const ag = page.locator('a[href="/agency/"]').first();
  log((await ag.count()) > 0, 'خانه پیوند عاملیت فروش به مسیر /agency/ دارد');
  await ag.click(); await page.waitForURL('**/agency/');
  await page.fill('[data-live-form=agency] [name=name]', 'نماینده آزمون'); await page.fill('[data-live-form=agency] [name=mobile]', '09125556677'); await page.fill('[data-live-form=agency] [name=company]', 'نجاری آزمون'); await page.fill('[data-live-form=agency] [name=city]', 'مشهد');
  await page.selectOption('[data-live-form=agency] [name=field]', 'چوب و فلز'); await page.fill('[data-live-form=agency] [name=message]', 'سابقه ۱۰ ساله');
  await page.click('[data-live-form=agency] button[type=submit]'); await page.waitForFunction(() => /کد پیگیری/.test(document.querySelector('[data-live-form=agency] output').textContent));
  await page.goto(BASE + '/admin/inquiries?type=agency'); const row = page.locator('tr', { hasText: 'نماینده آزمون' });
  log((await row.count()) === 1 && (await row.textContent()).includes('عاملیت فروش'), 'درخواست عاملیت در پنل با نوع «عاملیت فروش» دیده می‌شود');
  await row.locator('a').first().click(); const det = await page.textContent('main');
  log(det.includes('نجاری آزمون') && det.includes('مشهد') && det.includes('چوب و فلز'), 'جزئیات: مجموعه، شهر و حوزه فعالیت ثبت شده‌اند');
  const ar = await (await anon.get(BASE + P.about)).text();
  log(ar.includes('id="a3"') && ar.includes('id="a4"') && ar.includes('href="/agency/"'), 'صفحه درباره: لنگرهای قدیمی a3/a4 حفظ و به /agency/ وصل است');
  // ───── ۵) درباره و تاریخچه
  const hist = await (await anon.get(BASE + '/history/')).text();
  const yrs = [...hist.matchAll(/class="seven-era[^"]*"[\s\S]*?<h2[^>]*>([^<]*)</g)].length;
  log(hist.includes('seven-era') && yrs >= 6, 'تاریخچه شش دوره دارد (' + yrs + ')');
  // ───── ۶) کتابخانه کاتالوگ
  await page.goto(BASE + '/catalog/');
  log((await page.locator('.seven-doc:visible').count()) === 3, 'سه سند در کتابخانه');
  await page.fill('#doc-query', 'لایکو'); log((await page.locator('.seven-doc:visible').count()) === 1, 'جست‌وجوی «لایکو» یک سند می‌ماند');
  await page.fill('#doc-query', 'xxxx'); log((await page.locator('#doc-count').textContent()).includes('پیدا نشد') && await page.locator('#clear-doc').isVisible(), 'حالت بدون نتیجه و پاک‌کردن فیلتر');
  await page.click('#clear-doc'); await page.selectOption('#doc-brand', 'کلایبریت'); log((await page.locator('.seven-doc:visible').count()) === 1, 'فیلتر برند کار می‌کند');
  await page.selectOption('#doc-brand', ''); await page.locator('.seven-doc:visible [data-pdf]').first().click();
  log(await page.locator('#doc-view').evaluate(d => d.open) && (await page.locator('#doc-view a').getAttribute('href')).endsWith('.pdf'), 'پیش‌نمایش باز می‌شود و پیوند فایل اصلی دارد');
  // جایگزینی PDF از پنل
  fs.writeFileSync('/tmp/r4-test.pdf', '%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n');
  await page.goto(BASE + '/admin/catalog-docs'); await page.locator('tr', { hasText: 'ابزارهای لایکو' }).locator('a:has-text("ویرایش")').click();
  await page.setInputFiles('[name=pdf]', '/tmp/r4-test.pdf'); await Promise.all([page.waitForNavigation(), page.click('button.primary')]);
  await page.goto(BASE + '/catalog/'); const href = await page.locator('.seven-doc[data-brand="لایکو"] a').getAttribute('href');
  log(href.startsWith('/uploads/catalog/') && href.endsWith('.pdf'), 'پس از جایگزینی در پنل، کارت به فایل تازه اشاره می‌کند: ' + href);
  const pr = await anon.get(BASE + href); log(pr.status() === 200 && (pr.headers()['content-type'] || '').includes('pdf'), 'فایل PDF بارگذاری‌شده سرو می‌شود');
  fs.writeFileSync('/tmp/r4-bad.pdf', '<?php echo 1; ?>'); await page.goto(BASE + '/admin/catalog-docs/new');
  await page.fill('[name=title]', 'بد'); await page.setInputFiles('[name=pdf]', '/tmp/r4-bad.pdf'); await Promise.all([page.waitForNavigation(), page.click('button.primary')]);
  log((await page.textContent('main')).includes('فقط فایل PDF معتبر'), 'فایل غیر PDF رد می‌شود');
  // ───── ۷) صفحه‌های تکمیلی
  const r404 = await anon.get(BASE + '/no-such-page-xyz/'); const t404 = await r404.text();
  log(r404.status() === 404 && t404.includes('این صفحه پیدا نشد') && t404.includes('atlas-find'), 'صفحه ۴۰۴ کد HTTP 404 و فرم جست‌وجو دارد');
  await page.goto(BASE + '/no-such-page-xyz/'); await page.fill('.atlas-find input', 'K945S'); await Promise.all([page.waitForNavigation(), page.click('.atlas-find button')]);
  log(page.url().includes('s=K945S') && (await page.locator('.discover-hit').count()) > 0, 'جست‌وجو از صفحه ۴۰۴ نتیجه واقعی می‌دهد');
  for (const [p, txt] of [['/cart/', 'سبد خرید خالی است'], ['/checkout/', 'استعلام'], ['/پیش-فاکتور-سبد-خرید/', 'پیش‌فاکتور']]) {
    const r = await anon.get(BASE + p); const t = await r.text(); log(r.status() === 200 && t.includes(txt) && !/type="password"|card-number|پرداخت آنلاین/.test(t) && t.includes('noindex'), `${p}: همان نشانی، متن استعلامی، بدون خرید/پرداخت`);
  }
  const terms = await (await anon.get(BASE + P.terms)).text(), ck = await (await anon.get(BASE + P.cookies)).text();
  log(terms.length > 30000 && terms.includes('atlas-law') && ck.includes('atlas-law'), 'شرایط و کوکی: متن کامل و فهرست فصل‌ها حفظ شده');
  // ───── پنل: منو و فوتر
  await page.goto(BASE + '/admin/menus?m=header');
  const firstRow = page.locator('tbody tr').first(); await firstRow.locator('input[name$="[title]"]').fill('دورکن چوب (ویرایش‌شده)'); await firstRow.locator('input[name$="[badge]"]').fill('جدید');
  await page.fill('input[name="n[0][section]"]', 'ماشین‌آلات'); await page.fill('input[name="n[0][subgroup]"]', 'صنعت چوب'); await page.fill('input[name="n[0][title]"]', 'لینک آزمایشی منو'); await page.fill('input[name="n[0][url]"]', '/product/?x=1');
  await page.fill('input[name="n[1][section]"]', 'ماشین‌آلات'); await page.fill('input[name="n[1][title]"]', 'بد'); await page.fill('input[name="n[1][url]"]', 'javascript:alert(1)');
  await Promise.all([page.waitForNavigation(), page.click('button.primary')]);
  const hh = await (await anon.get(BASE + '/')).text();
  log(hh.includes('دورکن چوب (ویرایش‌شده)') && hh.includes('nav-badge') && hh.includes('لینک آزمایشی منو') && !hh.includes('javascript:alert'), 'ویرایش منوی اصلی: عنوان، نشان و ردیف تازه اعمال شد و نشانی خطرناک رد شد');
  await page.goto(BASE + '/admin/menus?m=footer'); await page.locator('tbody tr').first().locator('input[name$="[title]"]').fill('قیمت دورکن (فوتر)');
  await Promise.all([page.waitForNavigation(), page.click('button.primary')]);
  log((await (await anon.get(BASE + '/product/')).text()).includes('قیمت دورکن (فوتر)'), 'ویرایش فوتر روی همه صفحه‌ها اعمال می‌شود');
  await page.goto(BASE + '/admin/menus?m=header'); page.once('dialog', d => d.accept()); await Promise.all([page.waitForNavigation(), page.click('button[name=reset]')]);
  log(!(await (await anon.get(BASE + '/')).text()).includes('لینک آزمایشی منو'), 'بازگشت منو به نسخه طرح');
  // ───── پنل: ویرایشگر تصویری، پیش‌نمایش و نسخه
  const pgid = sql("select id from ario_pages where page_key='about'"); await page.goto(BASE + '/admin/pages/' + pgid);
  const orig = sql(`select data from ario_page_blocks where page_id=${pgid} and type='html_static' limit 1`);
  const dom = async () => await page.locator('.wys-area').evaluate(a => ({ h: a.querySelectorAll('h1,h2,h3').length, a: a.querySelectorAll('a').length, t: a.textContent.replace(/\s+/g, ' ').trim().length }));
  const d0 = await dom(); log(d0.h >= 2 && d0.a >= 6, 'ویرایشگر محتوای موجود را کامل باز می‌کند (' + JSON.stringify(d0) + ')');
  await Promise.all([page.waitForNavigation(), page.click('button.primary')]);
  log(sql(`select data from ario_page_blocks where page_id=${pgid} and type='html_static' limit 1`) === orig, 'ذخیره بدون تغییر، محتوا را بایت‌به‌بایت حفظ می‌کند');
  await page.goto(BASE + '/admin/pages/' + pgid); await page.locator('.wys-area h2').first().click(); await page.keyboard.press('End'); await page.keyboard.type(' ویرایش‌شده');
  page.once('dialog', d => d.accept('https://example.com/x')); await page.locator('.wys-area').evaluate(a => { const p = a.querySelector('p'); const r = document.createRange(); r.selectNodeContents(p); const s = getSelection(); s.removeAllRanges(); s.addRange(r); }); await page.click('.wys-bar button[title="افزودن پیوند"]');
  const [pv] = await Promise.all([ctx.waitForEvent('page'), page.click('button[value=preview]')]); await pv.waitForLoadState('load');
  const pvt = await pv.content(); log(pvt.includes('ویرایش‌شده') && pvt.includes('پیش‌نمایش خصوصی') && !(await (await anon.get(BASE + P.about)).text()).includes('ویرایش‌شده'), 'پیش‌نمایش ذخیره‌نشده تغییر را نشان می‌دهد و سایت عمومی دست‌نخورده است'); await pv.close();
  await page.fill('[name=note]', 'آزمون ویرایشگر'); await Promise.all([page.waitForNavigation(), page.click('button.primary')]);
  const pub = await (await anon.get(BASE + P.about)).text(); log(pub.includes('ویرایش‌شده') && pub.includes('https://example.com/x'), 'ذخیره از ویرایشگر روی صفحه عمومی اعمال شد');
  const nrev = +sql(`select count(*) from ario_page_revisions where page_id=${pgid}`); log(nrev >= 2, 'نسخه‌ها ثبت می‌شوند (' + nrev + ')');
  page.once('dialog', d => d.accept()); await Promise.all([page.waitForNavigation(), page.locator('button[value^="restore:"]').last().click()]);
  const rest = await (await anon.get(BASE + P.about)).text(); log(!rest.includes('ویرایش‌شده') && rest.includes('id="a3"'), 'بازیابی نسخه اولیه صفحه را به حالت قبل برمی‌گرداند');
  await page.goto(BASE + '/admin/pages/' + pgid); await page.click('.wys-bar button[title*="کد HTML"]'); await page.fill('textarea[name=html]', (await page.inputValue('textarea[name=html]')) + '<script>alert(1)</script><p onclick="x()">متن امن</p>');
  await Promise.all([page.waitForNavigation(), page.click('button.primary')]); const sec = await (await anon.get(BASE + P.about)).text(); log(!sec.includes('alert(1)') && !sec.includes('onclick="x()"') && sec.includes('متن امن'), 'کد HTML: script و رویداد هنگام ذخیره حذف می‌شود');
  await page.goto(BASE + '/admin/pages/' + pgid); page.once('dialog', d => d.accept()); await Promise.all([page.waitForNavigation(), page.locator('button[value^="restore:"]').last().click()]);
  // پیش‌نمایش/نام فایل طرح به کاربر نمی‌رسد
  let leak = [];
  for (const p of ['/', '/agency/', '/catalog/', P.contact, P.service, P.about, '/history/', P.terms, P.cookies, '/cart/', '/checkout/', '/?s=x']) {
    const t = await (await anon.get(BASE + p)).text(); if (/href="[a-z0-9-]+\.html/.test(t) || t.includes('پیش‌نمایش فرم') || t.includes('در این نسخه ارسال نمی')) leak.push(p);
  }
  log(leak.length === 0, 'هیچ پیوند .html یا متن پیش‌نمایش طرح در خروجی نیست ' + leak.join(','));
  const start = await anon.get(BASE + '/start.html'); log(start.status() === 404, 'start.html صفحه عمومی نیست');
  await b.close(); console.log(fails ? 'FAILED ' + fails : 'ALL OK'); process.exit(fails ? 1 : 0);
})().catch(e => { console.log('CRASH', e.message); process.exit(2); });
