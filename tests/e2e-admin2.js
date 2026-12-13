require('./ui-compat');
// پنل: ویرایش محتوای غنی محصول، دیدگاه/پرسش با بازبینی، ویرایش صفحه CMS، بی‌اعتبارسازی کش، پیکربندی در لید.
const { chromium, request } = require('playwright'); const { execSync } = require('child_process');
const BASE = process.env.BASE || 'http://127.0.0.1:8081';
const sql = q => execSync(`mysql --default-character-set=utf8mb4 -N -B ${process.env.TDB || 'ario_test'} -e ${JSON.stringify(q)}`).toString().trim();
let fails = 0; const log = (ok, m) => { console.log((ok ? 'PASS ' : 'FAIL ') + m); if (!ok) fails++; };
const enc = p => '/' + p.replace(/^\//, '').split('/').map(encodeURIComponent).join('/') + '/';
const save = async page => Promise.all([page.waitForNavigation(), page.click('button.primary')]);
(async () => {
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1280, height: 900 } }); const page = await ctx.newPage(); const anon = await request.newContext();
  await page.goto(BASE + '/admin/login'); await page.fill('[name=username]', 'admin'); await page.fill('[name=password]', 'Adm1n-Secret-77'); await Promise.all([page.waitForURL('**/admin/'), page.click('button.primary')]);
  sql('delete from ario_rate_limits');   // پنجره محدودیت نرخ مجموعه‌های قبلی آزمون پاک شود
  const pid = sql('select id from ario_products where legacy_id=41802'); const path = enc(sql(`select path_raw from ario_permalinks where target_type='product' and target_id=${pid}`));
  const rel = sql('select id from ario_products where legacy_id=40916');
  // ── اعتبارسنجی ورودی‌های غنی
  await page.goto(BASE + '/admin/products/' + pid);
  log((await page.$$('textarea[name^="block_data"]')).length >= 6, 'بلوک‌های محتوای غنی K945S در فرم پنل قابل ویرایش‌اند');
  const lastDoc = (await page.$$('input[name^="doc_url"]')).length - 1;
  await page.fill(`[name="doc_url[${lastDoc}]"]`, 'https://example.com/not-allowed.mp4'); await page.selectOption(`[name="doc_kind[${lastDoc}]"]`, 'video');
  await page.fill('[name=rel_related]', '999999,' + rel); await page.fill('[name="block_data[fit_guide]"]', '{bad json');
  await save(page); const msg = await page.textContent('main');
  log(msg.includes('فقط یوتیوب یا آپارات') && msg.includes('JSON بلوک') && msg.includes('شناسه محصول مرتبط نامعتبر'), 'اعتبارسنجی: ویدئوی غیرمجاز، JSON خراب و شناسه مرتبط نامعتبر رد شد');
  // ── ذخیره درست
  await page.goto(BASE + '/admin/products/' + pid); const ld2 = (await page.$$('input[name^="doc_url"]')).length - 1;
  await page.fill(`[name="doc_url[${ld2}]"]`, 'https://www.aparat.com/v/pXM3s'); await page.selectOption(`[name="doc_kind[${ld2}]"]`, 'video'); await page.fill(`[name="doc_title[${ld2}]"]`, 'ویدئوی آزمایشی آپارات');
  const lf = (await page.$$('input[name^="faq_q"]')).length - 1; await page.fill(`[name="faq_q[${lf}]"]`, 'پرسش آزمایشی پنل؟'); await page.fill(`[name="faq_a[${lf}]"]`, 'پاسخ آزمایشی پنل.'); await page.fill('[name=rel_related]', rel);
  await save(page); log((await page.textContent('main')).includes('ذخیره شد'), 'ذخیره محتوای غنی');
  const html = await (await anon.get(BASE + path)).text();
  log(html.includes('پرسش آزمایشی پنل؟') && html.includes('aparat.com/video/video/embed/videohash/pXM3s') && html.includes('id="related"') && html.includes('محصولات مرتبط'), 'صفحه محصول: پرسش جدید، ویدئوی دوم و رابطه «مرتبط» از CMS آمد');
  log(html.includes('راهنمای آریو'), 'پرسش‌های راهنمای آریو با عنوان جدا از پرسش‌های کاربران');
  // ── دیدگاه/پرسش
  const csrf = html.match(/name="csrf" value="([^"]+)"/)[1];
  const post = (kind, body, rating) => anon.post(BASE + '/feedback', { form: { product: pid, kind, csrf, name: 'کاربر آزمون', body, rating: rating || '', website: '' }, headers: { Accept: 'application/json' } });
  const r1 = await post('review', 'دستگاه بسیار دقیق است؛ تجربه خوبی بود.', '4'); const r2 = await post('question', 'آیا نسخه سه‌فاز موجود است؟');
  log((await r1.json()).ok && (await r2.json()).ok, 'ارسال دیدگاه و پرسش کاربر ثبت شد (pending)');
  let h2 = await (await anon.get(BASE + path)).text(); log(!h2.includes('تجربه خوبی بود') && !h2.includes('aggregateRating') && h2.includes('هنوز دیدگاه تأییدشده‌ای'), 'پیش از بازبینی: دیدگاه دیده نمی‌شود و امتیاز/شمارش ساخته نمی‌شود');
  const approve = async (needle, answer) => { await page.goto(BASE + '/admin/feedback?st=pending'); for (const tr of await page.$$('table tbody tr')) { if ((await tr.textContent()).includes(needle)) { if (answer) await tr.$eval('textarea[name=answer]', (e, a) => e.value = a, answer); await Promise.all([page.waitForNavigation(), (await tr.$('button[value=published]')).click()]); return true; } } return false; };
  log(await approve('تجربه خوبی بود'), 'پنل: دیدگاه در صف بازبینی بود و تأیید شد');
  h2 = await (await anon.get(BASE + path)).text(); const ld = JSON.parse(h2.match(/<script type="application\/ld\+json">(\{[^<]*"@type":"Product"[^<]*\})<\/script>/)[1]);
  log(h2.includes('تجربه خوبی بود') && ld.aggregateRating?.reviewCount === 1 && ld.aggregateRating?.ratingValue === 4, 'پس از تأیید: دیدگاه نمایش داده شد و امتیاز فقط از همین یک دیدگاه حساب شد ' + JSON.stringify(ld.aggregateRating));
  await approve('نسخه سه‌فاز', 'برای نسخه سه‌فاز استعلام ثبت کنید.'); h2 = await (await anon.get(BASE + path)).text();
  log(h2.includes('نسخه سه‌فاز موجود است') && h2.includes('برای نسخه سه‌فاز استعلام ثبت کنید'), 'پرسش کاربر با پاسخ مدیر در «پرسش‌های کاربران» آمد');
  // ── کش
  const p31 = sql('select id from ario_products where legacy_id=31384'); await anon.get(BASE + '/product/?q=Kama'); await page.goto(BASE + '/admin/products/' + p31); const oldT = await page.inputValue('[name=title]'); await page.fill('[name=title]', oldT + ' ویرایش‌شده'); await save(page);
  const lst = await (await anon.get(BASE + '/product/?q=Kama')).text(); const lst2 = await (await anon.get(BASE + '/?s=' + encodeURIComponent('ویرایش‌شده'))).text();
  log(lst.includes('ویرایش‌شده') && lst2.includes('ویرایش‌شده'), 'بعد از ویرایش، فهرست (کش) و نتایج جست‌وجو (نمایه) فوراً به‌روز شدند');
  // ── صفحه CMS
  const pg = sql("select id from ario_pages where page_key='contact'"); await page.goto(BASE + '/admin/pages/' + pg); await page.fill('[name=seo_title]', 'تماس با آریو (آزمون)');
  await page.click('.wys-bar button[title*="کد HTML"]'); const hh = await page.inputValue('[name=html]'); await page.fill('[name=html]', hh.replace('</main>', '<p id="x-added">بندی که مدیر اضافه کرد</p><script>alert(1)</script></main>')); await save(page);
  const cp = await (await anon.get(BASE + '/%D8%A7%D8%B1%D8%AA%D8%A8%D8%A7%D8%B7-%D8%A8%D8%A7-%D9%85%D8%A7/')).text();
  log(cp.includes('بندی که مدیر اضافه کرد') && !cp.includes('alert(1)') && cp.includes('تماس با آریو (آزمون)'), 'ویرایش صفحه تماس در پنل اعمال شد؛ script حذف شد');
  // ── پیکربندی در لید
  const csrf2 = html.split('id="inquiry-dialog"')[1].match(/name="csrf" value="([^"]+)"/)[1];
  const lr = await anon.post(BASE + '/inquiry', { form: { product: pid, csrf: csrf2, key: 'cfg-' + Date.now(), name: 'آزمون پیکربندی', mobile: '09120001122', config: 'طول میز ۳۲۰۰ و موتور ۱۰ کیلووات', website: '' }, headers: { Accept: 'application/json' } });
  log((await lr.json()).ok, 'استعلام با نسخه/پیکربندی ثبت شد'); const lid = sql("select id from ario_leads where mobile='09120001122'"); await page.goto(BASE + '/admin/inquiries/' + lid);
  log((await page.textContent('main')).includes('طول میز ۳۲۰۰'), 'پیکربندی انتخاب‌شده در پنل دیده می‌شود');
  // ── پیش‌نویس در روابط
  const dr = sql("select id from ario_products where status='draft' limit 1"); const dtitle = sql(`select title from ario_products where id=${dr}`);
  await page.goto(BASE + '/admin/products/' + pid); await page.fill('[name=rel_related]', dr + ',' + rel); await save(page);
  const h3 = await (await anon.get(BASE + path)).text(); log(!h3.includes(dtitle), 'پیش‌نویس حتی اگر در روابط ثبت شود در محصولات مرتبط عمومی نمی‌آید');
  // ── فرم خدمات (صفحه تعمیر و نگهداری): واقعی، ضد تکرار
  const svcPath = '/' + ['تعمیر-سرویس-نگهداری-ماشین-آلات-چوب'].map(encodeURIComponent).join('/') + '/';
  const sp = await (await anon.get(BASE + svcPath)).text(); log(sp.includes('data-live-form="service"') && !sp.includes('پیش‌نمایش فرم؛ برای پیگیری'), 'صفحه خدمات: فرم نمایشی طرح با فرم واقعی جایگزین شد');
  const sc = sp.match(/name="csrf" value="([^"]+)"/)[1]; const sk = 'svc-' + Date.now();
  const sfm = { csrf: sc, key: sk, name: 'متقاضی خدمات', mobile: '۰۹۱۲۷۷۷۸۸۹۹', model: 'Felder K945S', issue: 'نیاز به سرویس دوره‌ای تسمه', website: '' };
  const s1 = await anon.post(BASE + '/service-request', { form: sfm, headers: { Accept: 'application/json' } }); const s2 = await anon.post(BASE + '/service-request', { form: sfm, headers: { Accept: 'application/json' } });
  log((await s1.json()).ok && (await s2.json()).duplicate === true && sql("select count(*) from ario_leads where form_type='service'") === '1', 'درخواست خدمات ثبت شد و ارسال دوباره فقط یک لید دارد');
  const sbad = await anon.post(BASE + '/service-request', { form: { ...sfm, key: 'x' + sk, mobile: '123' }, headers: { Accept: 'application/json' } }); log(sbad.status() === 422, 'موبایل نامعتبر در فرم خدمات رد شد');
  log(sql("select concat(form_type,'|',product_model,'|',mobile,'|',config_note) from ario_leads where form_type='service'") === 'service|Felder K945S|09127778899|نیاز به سرویس دوره‌ای تسمه', 'مقادیر فرم خدمات و یکسان‌سازی موبایل درست ذخیره شد');
  await b.close(); console.log(fails ? `\n${fails} FAIL` : '\nهمه PASS'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error('CRASH', e); process.exit(2); });
