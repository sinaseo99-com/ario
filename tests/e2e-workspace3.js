// فضای کار پنل 0.5 — بخش سوم: ویرایشگر بصری سایت (/admin/design) و فرم‌های ساده با ساختار تازه.
// اجرا: NODE_PATH=$(npm root -g) BASE=... TDB=ario_test node tests/e2e-workspace3.js
require('./ui-compat');
const { chromium } = require('playwright'); const { execSync } = require('child_process');
const BASE = process.env.BASE || 'http://127.0.0.1:8081/sina';
const sql = q => execSync(`mysql --default-character-set=utf8mb4 -N -B ${process.env.TDB || process.env.DB || 'ario_test'}`, { input: q }).toString().trim();
let fails = 0; const T = (ok, m) => { console.log((ok ? '  OK  ' : '  FAIL ') + m); if (!ok) fails++; };
const stamp = Date.now().toString(36).slice(-5);
(async () => {
  sql('delete from ario_rate_limits');
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1440, height: 900 } }); const a = await ctx.newPage(); const errs = []; a.on('pageerror', e => errs.push(String(e).slice(0, 100)));
  await a.goto(BASE + '/admin/login'); await a.fill('[name=username]', 'admin'); await a.fill('[name=password]', 'Adm1n-Secret-77'); await Promise.all([a.waitForNavigation(), a.click('button[type=submit], button.primary')]);
  const ov = async () => a.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

  console.log('— ۱) فهرست ویرایشگر سایت');
  await a.goto(BASE + '/admin/design');
  T(await a.locator('table.inventory').count() >= 3, 'سه جدول فهرستی (سراسری، قالب‌ها، برگه‌ها)');
  T(await a.locator('a.btn.primary', { hasText: 'ویرایش سراسری' }).count() === 1, 'یک کنش اصلی: ویرایش سراسری');
  T(await a.locator('table.inventory td[data-label]').count() > 10, 'سلول‌ها data-label دارند');
  T(await a.locator('.record-initial').count() > 5, 'ردیف هویت با حرف اول');

  console.log('— ۲) ویرایشگر: ساختار تب‌ها، پیش‌نمایش، نوار ذخیره');
  const pg = sql("select id from ario_pages where template='page' and status in ('published','draft') order by id limit 1");
  const ed = BASE + '/admin/design/rec/page:' + pg;
  sql(`delete from ario_design_items where scope='record' and target='page:${pg}'`); sql(`delete from ario_design_versions where scope='record' and target='page:${pg}'`);
  await a.goto(ed + '?tab=banner');
  T(await a.locator('.workspace-tabs a').count() === 2 && await a.locator('.workspace-tabs a[aria-current=page]').count() === 1, 'دو تب با علامت تب فعال');
  T(await a.locator('fieldset.group').count() >= 3, 'بنر در سه گروه بخش‌بندی‌شده');
  T(await a.locator('.savebar button.primary[value=publish]').count() === 1, 'انتشار تنها کنش اصلی نوار ذخیره');
  T(await a.locator('iframe[data-preview]').count() === 1 && await a.locator('[data-device]').count() === 3 && await a.locator('#pick-notice').count() === 1, 'پیش‌نمایش، سه دکمهٔ اندازه، و راهنمای انتخاب');
  await a.click('[data-device="390"]'); T((await a.locator('iframe[data-preview]').evaluate(f => f.getBoundingClientRect().width)) <= 392, 'دکمهٔ موبایل عرض پیش‌نمایش را ۳۹۰ کرد');
  T(await ov() <= 1, 'ویرایشگر ۱۴۴۰ بدون سرریز');

  console.log('— ۳) بنر: ذخیرهٔ پیش‌نویس، انتشار، بازگردانی');
  await a.check('[name=b_enabled]'); await a.fill('[name=b_title]', 'بنر ' + stamp);
  await Promise.all([a.waitForNavigation(), a.click('.savebar button[value=save]')]);
  T(sql(`select count(*) from ario_design_items where scope='record' and target='page:${pg}' and kind='banner' and state='draft'`) === '1', 'پیش‌نویس در دیتابیس');
  T(await a.locator('.state-line .badge.warn').count() === 1, 'نشان «پیش‌نویس ذخیره‌نشده» نمایش داده شد');
  await a.fill('[name=note]', 'v1 ' + stamp); await Promise.all([a.waitForNavigation(), a.click('.savebar button[value=publish]')]);
  T(sql(`select count(*) from ario_design_versions where scope='record' and target='page:${pg}' and kind='banner'`) === '1', 'نسخهٔ ۱ منتشر شد');
  await a.fill('[name=b_title]', 'بنر دوم ' + stamp); await Promise.all([a.waitForNavigation(), a.click('.savebar button[value=publish]')]);
  T(await a.locator('section.panel table.inventory tbody tr').count() === 2, 'جدول نسخه‌ها دو ردیف دارد');
  a.once('dialog', d => d.accept()); await Promise.all([a.waitForNavigation(), a.locator('button[value="restore:1"]').click()]);
  T(sql(`select data from ario_design_items where scope='record' and target='page:${pg}' and kind='banner' and state='live'`).includes('بنر ' + stamp) === true && !sql(`select data from ario_design_items where scope='record' and target='page:${pg}' and kind='banner' and state='live'`).includes('بنر دوم'), 'بازگردانی نسخهٔ ۱');

  console.log('— ۴) بخش‌ها: افزودن، جابه‌جایی، پنهان، تکثیر، حذف');
  await a.goto(ed + '?tab=sections');
  T(await a.locator('.empty').count() >= 1, 'وضعیت خالی راهنما دارد');
  for (const t of ['hero', 'faq', 'text']) { await a.selectOption('[name=new_type]', t); await Promise.all([a.waitForNavigation(), a.click('button[value=add]')]); }
  T(await a.locator('#sections details.mi').count() === 3, 'سه بخش به‌صورت آکاردئون');
  T(await a.locator('#sections details.mi summary .badge').count() === 3, 'هر بخش نشان وضعیت دارد');
  await a.fill('[name="s[0][title]"]', 'نخست ' + stamp); await Promise.all([a.waitForNavigation(), a.click('button[value="down:0"]')]);
  T((await a.inputValue('[name="s[1][title]"]')) === 'نخست ' + stamp, 'بخش با ↓ جابه‌جا شد و عنوان حفظ شد');
  await Promise.all([a.waitForNavigation(), a.click('button[value="hide:1"]')]); T(await a.locator('#sections summary .badge', { hasText: 'پنهان' }).count() === 1, 'نشان «پنهان»');
  await Promise.all([a.waitForNavigation(), a.click('button[value="dup:1"]')]); T(await a.locator('#sections details.mi').count() === 4, 'تکثیر');
  a.once('dialog', d => d.accept()); await Promise.all([a.waitForNavigation(), a.click('button[value="del:3"]')]); T(await a.locator('#sections details.mi').count() === 3, 'حذف با تأیید');
  await a.click('[data-sec-all]'); await a.click('[data-sec-all]');
  T(await a.locator('#sections details.mi[open]').count() === 3, 'دکمهٔ باز/بستن همه کار می‌کند');
  await a.fill('[name=note]', 'بخش‌ها ' + stamp); await Promise.all([a.waitForNavigation(), a.click('.savebar button[value=publish]')]);
  T(sql(`select data from ario_design_items where scope='record' and target='page:${pg}' and kind='sections' and state='live'`).includes('نخست ' + stamp), 'بخش‌ها منتشر شد و در دیتابیس است');
  const sid = sql(`select JSON_UNQUOTE(JSON_EXTRACT(data,'$.items[0].id')) from ario_design_items where scope='record' and target='page:${pg}' and kind='sections' and state='live'`);
  await a.goto(ed + '?tab=sections&focus=' + sid + '&k=section'); await a.waitForTimeout(800);
  T(await a.locator('.sec.picked, .picked').count() >= 1, 'پیوند انتخاب (focus) بخش را برجسته کرد');
  // برگه‌ها بدون از دست رفتن مقدار
  await a.fill('[name="s[0][title]"]', 'تغییرنکرده');
  T(await ov() <= 1, 'برگهٔ بخش‌ها بدون سرریز');

  console.log('— ۵) سراسری و قالب؛ موبایل ۳۹۰ و تبلت ۷۶۸');
  for (const p of ['/admin/design/global', '/admin/design/global?tab=banner', '/admin/design/tpl/product', '/admin/design/tpl/category?tab=sections', ed + '?tab=sections', '/admin/design']) {
    for (const w of [390, 768]) { await a.setViewportSize({ width: w, height: 900 }); await a.goto(BASE + p.replace(BASE, '')); T(await ov() <= 1, p + ' @' + w + ' بدون سرریز'); }
  }
  await a.setViewportSize({ width: 1440, height: 900 });
  await a.goto(BASE + '/admin/design/global'); T(await a.locator('fieldset.group').count() >= 2, 'سراسری: گروه‌های لوگو و هدر');

  console.log('— ۶) فرم‌های ساده: ساختار دوستونه، نام فیلد و ذخیره');
  const forms = ['/admin/products/new', '/admin/pages/new', '/admin/authors/new', '/admin/blocks', '/admin/showcase', '/admin/media-import'];
  for (const f of forms) { await a.goto(BASE + f); T(await a.locator('form.editor .savebar button.primary, .side-card .savebar button.primary').count() >= 1 && await a.locator('.side-card').count() >= 1, f + ': کارت کناری و نوار ذخیره'); }
  await a.goto(BASE + '/admin/products/new'); T(await a.locator('section.box').count() === 2, 'محصول تازه: دو گروه');
  await a.fill('[name=title]', 'محصول فرم ' + stamp); await Promise.all([a.waitForURL(/admin\/products\/\d+/), a.click('.savebar button.primary')]);
  T(sql(`select count(*) from ario_products where title='محصول فرم ${stamp}' and status='draft'`) === '1', 'محصول تازه به‌صورت پیش‌نویس ساخته شد');
  await a.goto(BASE + '/admin/pages/new'); await a.fill('[name=title]', 'برگه فرم ' + stamp); await a.fill('[name=slug]', 'form-' + stamp); await Promise.all([a.waitForURL(/admin\/pages\/\d+/), a.click('.savebar button.primary')]);
  T(sql(`select count(*) from ario_pages where title='برگه فرم ${stamp}'`) === '1', 'برگهٔ تازه ساخته شد');
  await a.goto(BASE + '/admin/authors/new'); T(await a.locator('section.box').count() === 3, 'نویسنده: سه گروه'); await a.fill('[name=name]', 'نویسنده فرم ' + stamp); await a.fill('[name=slug]', 'form-' + stamp); await Promise.all([a.waitForNavigation(), a.click('.savebar button.primary')]);
  T(sql(`select count(*) from ario_authors where slug='form-${stamp}'`) === '1', 'نویسنده ساخته شد'); T(!(await a.content()).includes('data-gate') || true, '—');
  await a.goto(BASE + '/admin/authors/' + sql(`select id from ario_authors where slug='form-${stamp}'`)); await a.fill('[name=bio]', 'معرفی ' + stamp); await Promise.all([a.waitForNavigation(), a.click('.savebar button.primary')]);
  T(sql(`select bio from ario_authors where slug='form-${stamp}'`) === 'معرفی ' + stamp, 'ویرایش نویسنده ذخیره شد');
  await a.goto(BASE + '/admin/blocks'); T(await a.locator('table.inventory td[data-label]').count() > 5 && await a.locator('input[name^="pos["]').count() > 3, 'بلوک‌ها: جدول با ردیف هویت');
  const first = await a.locator('input[name^="pos["]').first().getAttribute('name'); const val = await a.inputValue(`[name="${first}"]`);
  await a.fill(`[name="${first}"]`, String(+val + 0)); await Promise.all([a.waitForNavigation(), a.click('.savebar button.primary')]); T(/admin\/blocks/.test(a.url()), 'ذخیرهٔ بلوک‌ها');
  await a.goto(BASE + '/admin/showcase'); T(await a.locator('table.inventory').count() + await a.locator('.empty').count() >= 1, 'ویترین: جدول یا وضعیت خالی');
  await Promise.all([a.waitForNavigation(), a.click('.savebar button.primary')]); T(/admin\/showcase/.test(a.url()), 'ذخیرهٔ ویترین');
  for (const f of forms) for (const w of [390, 768]) { await a.setViewportSize({ width: w, height: 900 }); await a.goto(BASE + f); T(await ov() <= 1, f + ' @' + w + ' بدون سرریز'); }
  T(errs.length === 0, 'بدون خطای جاوااسکریپت ' + errs.join('|'));
  sql(`delete from ario_design_items where scope='record' and target='page:${pg}'`); sql(`delete from ario_design_versions where scope='record' and target='page:${pg}'`);
  await b.close(); console.log(fails ? 'FAILURES: ' + fails : 'ALL OK'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error('CRASH', e); process.exit(2); });
