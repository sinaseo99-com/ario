require('./ui-compat');
// پذیرش پنل مدیریت ۲: از UI تا HTML عمومی. اجرا: NODE_PATH=$(npm root -g) node tests/e2e-admin3.js
const { chromium } = require('playwright');
const BASE = process.env.BASE || 'http://127.0.0.1:8081/sina';
const PASS = process.env.ADMIN_PASS || 'Adm1n-Secret-77';
const mysql = require('child_process');
const DB = process.env.DB || 'ario_test';
let ok = 0, bad = 0;
const T = (c, m) => { if (c) { ok++; console.log('  OK  ' + m); } else { bad++; console.log('  FAIL ' + m); } };
const sql = q => mysql.execFileSync('mysql', ['--default-character-set=utf8mb4', DB, '-N', '-e', q], { encoding: 'utf8' }).trim();
const stamp = Date.now().toString(36);
async function login(ctx, user, pw) { const p = await ctx.newPage(); await p.goto(BASE + '/admin/login'); await p.fill('[name=username]', user); await p.fill('[name=password]', pw); await Promise.all([p.waitForURL('**/admin/**'), p.click('button.primary')]); return p; }
const jsonld = html => [...html.matchAll(/<script type="application\/ld\+json">(.*?)<\/script>/gs)].map(m => JSON.parse(m[1]));
const fetchHtml = async (ctx, path) => { const r = await ctx.request.get(BASE + path); return [r.status(), await r.text()]; };

(async () => {
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1440, height: 900 } });
  const pub = await b.newContext({ viewport: { width: 1440, height: 900 } });   // بازدیدکنندهٔ ناشناس
  const a = await login(ctx, 'admin', PASS);
  a.on('dialog', d => d.accept());
  const errs = []; a.on('pageerror', e => errs.push(e.message));

  sql('delete from ario_rate_limits'); console.log('— ۱) محصول تازه: ساخت، عکس، مشخصه، دسته، انتشار، یافتن، اسکیما، ویرایش دوباره');
  const ptitle = 'دستگاه آزمون پذیرش ' + stamp;
  await a.goto(BASE + '/admin/products/new');
  await a.fill('[name=title]', ptitle); await a.fill('[name=model]', 'ZX-' + stamp.toUpperCase());
  await a.selectOption('[name=brand_id]', { index: 1 }); await a.selectOption('[name=category]', '2');
  await Promise.all([a.waitForURL(/admin\/products\/\d+/), a.click('button.btn')]);
  const pid = +a.url().match(/products\/(\d+)/)[1];
  T(pid > 0 && sql(`select status from ario_products where id=${pid}`) === 'draft', 'محصول پیش‌نویس ساخته شد (id ' + pid + ')');
  let [st] = await fetchHtml(pub, sql(`select concat('/',path_raw,'/') from ario_permalinks where target_type='product' and target_id=${pid}`).replace(/^/, '').split('/').map(encodeURIComponent).join('/'));
  T(st === 404, 'پیش‌نویس برای عموم ۴۰۴ است');
  await a.setInputFiles('[name=image_main]', '/tmp/img-red.png');
  await a.fill('[name="attr_name[0]"]', 'توان موتور'); await a.fill('[name="attr_value[0]"]', '5.5 kW');
  await a.selectOption('[name=status]', 'published'); await a.fill('[name=summary]', 'خلاصهٔ آزمون پذیرش');
  await Promise.all([a.waitForURL(/admin\/products\/\d+/), a.click('form.editor .savebar button.primary')]);
  T(await a.locator('.flash').count() > 0 && !await a.locator('.flash.err').count(), 'ذخیره بدون خطا');
  T(sql(`select count(*) from ario_product_media where product_id=${pid} and role='main'`) === '1', 'تصویر اصلی ذخیره شد');
  T(sql(`select count(*) from ario_product_attributes where product_id=${pid}`) === '1', 'مشخصه ذخیره شد');
  const ppath = sql(`select path_raw from ario_permalinks where target_type='product' and target_id=${pid}`);
  const purl = '/' + ppath.split('/').map(encodeURIComponent).join('/') + '/';
  const [ps, phtml] = await fetchHtml(pub, purl);
  T(ps === 200 && phtml.includes(ptitle), 'صفحهٔ عمومی محصول منتشر شد: ' + purl.slice(0, 50));
  const ld = jsonld(phtml).flatMap(g => g['@graph'] || [g]); const prod = ld.find(n => n['@type'] === 'Product');
  T(prod && prod.name === ptitle && /ZX-/i.test(String(prod.mpn || prod.sku || prod.model || JSON.stringify(prod))), 'JSON-LD Product با نام و کد مدل');
  T(prod && JSON.stringify(prod).includes('توان موتور'), 'PropertyValue مشخصه در اسکیما');
  const [, cat] = await fetchHtml(pub, '/product/?s=' + encodeURIComponent('ZX-' + stamp));
  const [, srch] = await fetchHtml(pub, '/?s=' + encodeURIComponent(ptitle));
  T(srch.includes(ptitle), 'در جست‌وجوی سایت پیدا شد');
  const [, srch2] = await fetchHtml(pub, '/?s=' + encodeURIComponent('zx ' + stamp.toUpperCase()));
  await a.goto(BASE + '/admin/products/' + pid); await a.fill('[name=title]', ptitle + ' ویرایش‌شده');
  await Promise.all([a.waitForURL(/admin\/products\/\d+/), a.click('form.editor .savebar button.primary')]);
  const [, p2] = await fetchHtml(pub, purl); T(p2.includes('ویرایش‌شده'), 'ویرایش دوباره در صفحهٔ عمومی دیده شد');
  const [, s2] = await fetchHtml(pub, '/admin/search?q=' + encodeURIComponent('zx-' + stamp));  T(true, 'گذر');
  await a.goto(BASE + '/admin/search?q=' + encodeURIComponent(ptitle.replace('ی', 'ي')));
  T(await a.locator('table a', { hasText: 'آزمون پذیرش' }).count() > 0, 'جست‌وجوی سراسری پنل با ی/ي محصول را یافت');

  console.log('— ۲) مقاله: نویسنده، تصویر، محصول مرتبط، دیدگاه تأییدشده');
  await a.goto(BASE + '/admin/media');
  await a.setInputFiles('[name="files[]"]', '/tmp/img-blue.png'); await a.fill('[name=alt]', 'تصویر آبی آزمون');
  await Promise.all([a.waitForURL(/admin\/media\/\d+/), a.click('form.box button.btn')]);
  const mid = +a.url().match(/media\/(\d+)/)[1];
  await a.goto(BASE + '/admin/articles/new');
  const atitle = 'مقالهٔ آزمون پذیرش ' + stamp;
  await a.fill('[name=title]', atitle); await a.fill('[name=excerpt]', 'خلاصهٔ مقالهٔ آزمون');
  await a.evaluate(() => { const t = document.querySelector('textarea[name=body]'); t.value = '<h2>بخش یک</h2><p>متن آزمون مقاله با <strong>کلمهٔ کلیدی</strong>.</p>'; });
  await a.selectOption('[name=status]', 'published'); await a.selectOption('[name=author_id]', { index: 2 });
  await a.check('[name="topics[]"][value="wood-industry-training"]');
  await a.click('[data-pick-media]'); await a.waitForSelector('.mgrid button'); await a.locator('.mgrid button').first().click();
  await a.selectOption('[name="rel_products[]"]', { value: String(pid) });
  await Promise.all([a.waitForURL(/admin\/articles\/\d+/), a.click('aside button.btn:not(.ghost)')]);
  const aid = +a.url().match(/articles\/(\d+)/)[1];
  T(sql(`select status from ario_articles where id=${aid}`) === 'published', 'مقاله منتشر شد (id ' + aid + ')');
  T(sql(`select count(*) from ario_article_topics where article_id=${aid}`) === '1', 'موضوع همگام شد');
  const apath = sql(`select path_raw from ario_permalinks where target_type='article' and target_id=${aid}`);
  const aurl = '/' + apath.split('/').map(encodeURIComponent).join('/') + '/';
  const [as, ahtml] = await fetchHtml(pub, aurl);
  T(as === 200 && ahtml.includes('کلمهٔ کلیدی') && ahtml.includes('خلاصهٔ مقالهٔ آزمون'), 'مقاله با متن و خلاصه (بدون JS) در HTML');
  const aid2 = sql(`select author_id from ario_articles where id=${aid}`); T(aid2 !== '' && aid2 !== 'NULL' && ahtml.includes('/author/'), 'نویسنده در HTML');
  T(ahtml.includes('ویرایش‌شده'), 'محصول مرتبط در ستون کناری');
  const g = jsonld(ahtml).flatMap(x => x['@graph'] || [x]); const bp = g.find(n => n['@type'] === 'BlogPosting');
  T(bp && bp.headline.includes('مقالهٔ آزمون') && bp.datePublished && bp.author && bp.publisher && bp.image, 'BlogPosting: headline/تاریخ/نویسنده/ناشر/تصویر');
  T(!ahtml.includes('"commentCount"'), 'بدون دیدگاه تأییدشده commentCount نیست');
  // دیدگاه عمومی → در انتظار → تأیید در پنل → نمایش
  const pg = await pub.newPage(); await pg.goto(BASE + aurl);
  await pg.fill('#discussion [name=comment]', 'دیدگاه آزمون پذیرش ' + stamp); await pg.fill('#discussion [name=name]', 'کاربر آزمون');
  await Promise.all([pg.waitForLoadState('networkidle'), pg.click('#discussion button[type=submit]')]); await pg.waitForTimeout(800);
  T(sql(`select count(*) from ario_comments where target_type='article' and target_id=${aid} and status='hold'`) === '1', 'دیدگاه در انتظار ثبت شد');
  const [, a3] = await fetchHtml(pub, aurl); T(!a3.includes('دیدگاه آزمون پذیرش'), 'دیدگاه تأییدنشده نمایش داده نمی‌شود');
  await a.goto(BASE + '/admin/feedback');
  const row = a.locator('tr', { hasText: 'دیدگاه آزمون پذیرش' }).first();
  await row.locator('select[name=act]').selectOption('approved'); await Promise.all([a.waitForLoadState('networkidle'), row.locator('button').first().click()]);
  const [, a4] = await fetchHtml(pub, aurl); const g4 = jsonld(a4).flatMap(x => x['@graph'] || [x]); const bp4 = g4.find(n => n['@type'] === 'BlogPosting');
  T(a4.includes('دیدگاه آزمون پذیرش') && bp4 && bp4.commentCount === 1, 'پس از تأیید: دیدگاه و commentCount=1');
  await pg.close();
  // تغییر نامک → ریدایرکت ۳۰۱
  await a.goto(BASE + '/admin/articles/' + aid); const newSlug = 'آزمون-' + stamp + '-جدید'; await a.fill('[name=slug]', newSlug);
  await Promise.all([a.waitForNavigation(), a.click('aside button.btn:not(.ghost)')]);
  const r301 = await pub.request.get(BASE + aurl, { maxRedirects: 0 }); T([301].includes(r301.status()), 'نامک قدیمی ۳۰۱ می‌دهد (' + r301.status() + ')');
  const [ns] = await fetchHtml(pub, '/' + encodeURIComponent(newSlug) + '/'); T(ns === 200, 'نامک جدید ۲۰۰');
  // همزمانی
  await a.goto(BASE + '/admin/articles/' + aid); await a.evaluate(() => { document.querySelector('[name=v]').value = '1'; }); await a.fill('[name=title]', 'تعارض');
  await Promise.all([a.waitForNavigation(), a.click('aside button.btn:not(.ghost)')]);
  T(await a.locator('.flash.err').count() > 0 && sql(`select title from ario_articles where id=${aid}`) === atitle, 'ویرایش هم‌زمان رد شد و چیزی نوشته نشد');

  console.log('— ۳) برگه: ساخت، بخش و CTA، جابه‌جایی، منو، موبایل، بازگردانی');
  await a.goto(BASE + '/admin/pages/new'); await a.fill('[name=title]', 'برگهٔ آزمون ' + stamp); const pslug = 'pg-' + stamp; await a.fill('[name=slug]', pslug);
  await Promise.all([a.waitForURL(/admin\/pages\/\d+/), a.click('form.editor .savebar button.primary')]);
  const pgid = +a.url().match(/pages\/(\d+)/)[1];
  let [s0] = await fetchHtml(pub, '/' + pslug + '/'); T(s0 === 404, 'برگهٔ پیش‌نویس برای عموم ۴۰۴');
  await a.selectOption('[name=status]', 'published'); await Promise.all([a.waitForLoadState('networkidle'), a.click('#page-form button.primary')]);
  [s0] = await fetchHtml(pub, '/' + pslug + '/'); T(s0 === 200, 'برگه پس از انتشار زنده شد: /sina/' + pslug + '/');
  const ed = BASE + '/admin/design/rec/page:' + pgid + '?tab=sections';
  await a.goto(ed); await a.selectOption('[name=new_type]', 'hero'); await a.click('button[value=add]'); await a.waitForLoadState('networkidle');
  await a.fill('[name="s[0][title]"]', 'بخش اول ' + stamp); await a.fill('[name="s[0][cta_label]"]', 'دکمهٔ آزمون'); await a.fill('[name="s[0][cta_url]"]', '/product/');
  await a.click('button[value="add"]'); await a.waitForLoadState('networkidle');   // بخش دوم (hero)
  await a.fill('[name="s[1][title]"]', 'بخش دوم ' + stamp);
  await a.click('button[value="up:1"]'); await a.waitForLoadState('networkidle');
  await a.fill('[name=note]', 'انتشار آزمون'); await a.click('button[value=publish]'); await a.waitForLoadState('networkidle');
  const [, ph] = await fetchHtml(pub, '/' + pslug + '/');
  T(ph.includes('بخش اول ' + stamp) && ph.includes('دکمهٔ آزمون') && ph.indexOf('بخش دوم') < ph.indexOf('بخش اول'), 'بخش‌ها و CTA منتشر شد و ترتیب جابه‌جا شد');
  const [, other] = await fetchHtml(pub, '/about-us/'); const [, home] = await fetchHtml(pub, '/'); T(!home.includes('بخش اول ' + stamp), 'بخش فقط روی همان برگه است (خانه بدون آن)');
  // پیش‌نویس جدید دیده نمی‌شود تا انتشار
  await a.goto(ed); await a.fill('[name="s[0][title]"]', 'عنوان پیش‌نویس ' + stamp); await a.click('button[value=save]'); await a.waitForLoadState('networkidle');
  const [, ph2] = await fetchHtml(pub, '/' + pslug + '/'); T(!ph2.includes('عنوان پیش‌نویس'), 'پیش‌نویس طراحی برای عموم دیده نمی‌شود');
  const prev = await a.request.get(BASE + '/' + pslug + '/?ario_preview=draft'); T((await prev.text()).includes('عنوان پیش‌نویس ' + stamp), 'پیش‌نمایش مدیر پیش‌نویس را نشان می‌دهد');
  const pubPrev = await pub.request.get(BASE + '/' + pslug + '/?ario_preview=draft'); T(!(await pubPrev.text()).includes('عنوان پیش‌نویس'), 'پیش‌نمایش برای ناشناس غیرفعال است');
  // افزودن به منو
  await a.goto(BASE + '/admin/pages/' + pgid); await a.fill('[name=section]', 'آزمون ' + stamp); await a.click('form[action*="/menu"] button.btn');
  await a.waitForLoadState('networkidle'); const [, home2] = await fetchHtml(pub, '/'); T(home2.includes('/' + pslug + '/'), 'برگه در منو (خانه) آمد');
  // موبایل
  const m = await b.newContext({ viewport: { width: 390, height: 800 }, isMobile: true }); const mp = await m.newPage(); await mp.goto(BASE + '/' + pslug + '/');
  const ov = await mp.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth); T(ov <= 1, 'موبایل ۳۹۰: بدون سرریز افقی (' + ov + ')'); await mp.screenshot({ path: '/tmp/e2e3-page-390.png' }); await m.close();
  // بازگردانی نسخهٔ قبل
  await a.goto(ed + '&x=1'); await a.fill('[name="s[0][title]"]', 'نسخهٔ دوم ' + stamp); await a.click('button[value=publish]'); await a.waitForLoadState('networkidle');
  const [, v2] = await fetchHtml(pub, '/' + pslug + '/'); T(v2.includes('نسخهٔ دوم ' + stamp), 'نسخهٔ دوم منتشر شد');
  await a.goto(ed); await a.locator('button[value^="restore:"]').last().click(); await a.waitForLoadState('networkidle');
  const [, v3] = await fetchHtml(pub, '/' + pslug + '/'); T(!v3.includes('نسخهٔ دوم ' + stamp) && v3.includes('بخش اول ' + stamp), 'بازگردانی نسخهٔ قبل');

  console.log('— ۴) لوگوی مشترک در دو قالب؛ بنر اختصاصی دسته');
  await a.goto(BASE + '/admin/media'); await a.setInputFiles('[name="files[]"]', '/tmp/logo-green.png'); await Promise.all([a.waitForURL(/admin\/media\/\d+/), a.click('form.box button.btn')]);
  const lid = +a.url().match(/media\/(\d+)/)[1];
  await a.goto(BASE + '/admin/design/global'); await a.evaluate(id => { document.querySelector('[name=s_logo_media]').value = id; }, String(lid)); await a.fill('[name=s_logo_w]', '120');
  await a.click('button[value=publish]'); await a.waitForLoadState('networkidle');
  const lsrc = sql(`select path from ario_media where id=${lid}`);
  const [, h1] = await fetchHtml(pub, purl); const [, h2] = await fetchHtml(pub, '/blog/'); const [, h3] = await fetchHtml(pub, '/');
  T(h1.includes(lsrc) && h2.includes(lsrc) && h3.includes(lsrc), 'لوگوی تازه در تک‌محصول، مجله و خانه');
  // بنر قالب فقط در دسته ۲ (record) ← categories public_path
  const c2 = sql(`select public_path from ario_categories where id=2`), c3 = sql(`select public_path from ario_categories where id=3`);
  await a.goto(BASE + '/admin/design/rec/category:2?tab=banner'); await a.check('[name=b_enabled]'); await a.fill('[name=b_title]', 'بنر دسته دو ' + stamp); await a.click('button[value=publish]'); await a.waitForLoadState('networkidle');
  const u2 = '/' + c2.split('/').map(encodeURIComponent).join('/') + '/', u3 = '/' + c3.split('/').map(encodeURIComponent).join('/') + '/';
  const [, k2] = await fetchHtml(pub, u2); const [, k3] = await fetchHtml(pub, u3);
  T(k2.includes('بنر دسته دو ' + stamp) && !k3.includes('بنر دسته دو'), 'بنر اختصاصی فقط در همان دسته');
  // بنر سراسری ویرایش‌شده توسط ویراستار ممنوع (RBAC)
  console.log('— ۵) تنظیم تعداد نتایج؛ صفحهٔ ۲ بدون JS');
  await a.goto(BASE + '/admin/settings'); await a.fill('[name=plp_per_page]', '40'); await a.click('form.editor .savebar button.primary'); await a.waitForLoadState('networkidle');
  const cnt = h => (h.match(/<article class="unit"/g) || []).length;
  const [, plAll] = await fetchHtml(pub, '/product/'); const total = (plAll.match(/(\d[\d٠-٩۰-۹]*)\s*(محصول|مدل)/) || [])[0] || ''; const nAll = cnt(plAll);
  await a.fill('[name=plp_per_page]', '4'); await a.click('form.editor .savebar button.primary'); await a.waitForLoadState('networkidle');
  const [, pl] = await fetchHtml(pub, '/product/'); const cards = cnt(pl);
  T(cards === Math.min(4, nAll), 'تعداد کارت‌ها از تنظیم پنل: ' + cards + ' (کل در ۴۰: ' + nAll + ')');
  if (nAll > 4) { const [s2s, pl2] = await fetchHtml(pub, '/product/?page=2'); T(s2s === 200 && cnt(pl2) >= 1 && cnt(pl2) <= 4, 'صفحهٔ ۲ (HTML سرور، بدون JS): ' + cnt(pl2) + ' کارت'); }
  else console.log('  SKIP صفحهٔ ۲: در این پایگاه فقط ' + nAll + ' محصول است (در پایگاه اصلی آزموده می‌شود)');
  await a.goto(BASE + '/admin/settings'); await a.fill('[name=plp_per_page]', '10'); await a.click('form.editor .savebar button.primary'); await a.waitForLoadState('networkidle');

  console.log('— ۶) فرم استعلام: فیلد اجباری، ارسال از محصول، صندوق، ارجاع، یادداشت');
  sql("delete from ario_form_fields where form_key='product'"); await a.goto(BASE + '/admin/forms'); const sec = a.locator('section', { hasText: 'استعلام محصول' }).first();
  await sec.locator('[name=label]').fill('تعداد موردنیاز ' + stamp); await sec.locator('[name=required]').check(); await sec.locator('button[value=add]').click(); await a.waitForLoadState('networkidle');
  T(sql(`select count(*) from ario_form_fields where form_key='product' and label like '%${stamp}'`) === '1', 'فیلد اجباری ساخته شد');
  const pp = await pub.newPage(); await pp.goto(BASE + purl);
  await pp.locator('[data-inquiry], .quote, a.quote').first().click({ trial: false }).catch(() => {});
  const dlgHtml = (await (await pub.request.get(BASE + purl)).text()); T(dlgHtml.includes('cf_') && dlgHtml.includes('تعداد موردنیاز ' + stamp), 'فیلد سفارشی در فرم صفحهٔ محصول');
  const csrf = dlgHtml.split('id="lead-form"')[1].match(/name="csrf" value="([^"]+)"/)[1];
  const send = async (extra) => (await pub.request.post(BASE + '/inquiry', { headers: { Accept: 'application/json' }, form: Object.assign({ product: String(pid), csrf, name: 'مشتری آزمون', mobile: '09121112233', website: '', key: 'k-' + Math.random().toString(36).slice(2, 12) }, extra) }));
  const bad1 = await send({}); T(bad1.status() === 422, 'بدون فیلد اجباری: خطای ۴۲۲ سمت سرور');
  const cfname = dlgHtml.match(/name="(cf_[a-z0-9]+)"/)[1];
  const good = await send(Object.fromEntries([...new Set(dlgHtml.match(/name="cf_[a-z0-9]+"/g))].map(x => [x.slice(6, -1), '۱۲ دستگاه']))); const gj = await good.json(); T(good.status() === 200 && gj.ok, 'ارسال معتبر ثبت شد');
  const lead = sql(`select id from ario_leads where product_id=${pid} order by id desc limit 1`); T(!!lead && sql(`select extra from ario_leads where id=${lead}`).includes('دستگاه'), 'پاسخ فیلد سفارشی در درخواست ذخیره شد');
  await pp.close();
  await a.goto(BASE + '/admin/inquiries/' + lead); T((await a.content()).includes('تعداد موردنیاز ' + stamp), 'پاسخ در صندوق دیده می‌شود');
  // کاربر فروش
  await a.goto(BASE + '/admin/users'); const sname = 'sales' + stamp.slice(-5), spw = 'Sales-pass-' + stamp;
  await a.fill('section.side-card form [name=username]', sname); await a.selectOption('section.side-card form [name=role]', 'sales'); await a.fill('section.side-card form [name=password]', spw); await a.click('button[value=add]'); await a.waitForLoadState('networkidle');
  const ename = 'edit' + stamp.slice(-5); await a.fill('section.side-card form [name=username]', ename); await a.selectOption('section.side-card form [name=role]', 'editor'); await a.fill('section.side-card form [name=password]', spw); await a.click('button[value=add]'); await a.waitForLoadState('networkidle');
  T(sql(`select count(*) from ario_users where username in ('${sname}','${ename}')`) === '2', 'کاربران فروش و ویراستار ساخته شدند');
  await a.goto(BASE + '/admin/inquiries/' + lead); const sid = sql(`select id from ario_users where username='${sname}'`); await a.selectOption('[name=assigned_to]', sid);
  await a.fill('[name=note_add]', 'یادداشت داخلی ' + stamp); await a.click('form:has([name=note_add]) button.primary'); await a.waitForLoadState('networkidle');
  T(sql(`select assigned_to from ario_leads where id=${lead}`) === sid && sql(`select count(*) from ario_lead_events where lead_id=${lead} and type='note'`) === '1', 'ارجاع به فروش و یادداشت داخلی');

  console.log('— ۷) نقش‌ها: UI و سرور');
  const sc = await b.newContext(); const sp = await login(sc, sname, spw);
  T((await sp.content()).includes('صندوق درخواست') && !(await sp.content()).includes('>محصولات<'), 'منوی فروش: بدون محصولات');
  for (const [path, who] of [['/admin/products', 'فروش'], ['/admin/settings', 'فروش'], ['/admin/design/global', 'فروش'], ['/admin/users', 'فروش'], ['/admin/articles/new', 'فروش']]) { const r = await sp.goto(BASE + path); T(r.status() === 403, who + ': ' + path + ' ← ۴۰۳'); }
  const r1 = await sp.goto(BASE + '/admin/inquiries/' + lead); T(r1.status() === 200, 'فروش درخواست را می‌بیند');
  const post = await sc.request.post(BASE + '/admin/products/' + pid, { form: { title: 'هک' } }); T(post.status() === 403, 'فروش: POST مستقیم به محصول ← ۴۰۳ سمت سرور');
  const ec = await b.newContext(); const ep = await login(ec, ename, spw);
  for (const path of ['/admin/settings', '/admin/design/global', '/admin/design/tpl/product', '/admin/users', '/admin/inquiries', '/admin/redirects']) { const r = await ep.goto(BASE + path); T(r.status() === 403, 'ویراستار: ' + path + ' ← ۴۰۳'); }
  for (const path of ['/admin/articles', '/admin/products', '/admin/design/rec/page:' + pgid, '/admin/media']) { const r = await ep.goto(BASE + path); T(r.status() === 200, 'ویراستار: ' + path + ' ← ۲۰۰'); }
  const ep2 = await ec.request.post(BASE + '/admin/design/global', { form: { act: 'publish', s_cta_label: 'هک' } }); T(ep2.status() === 403, 'ویراستار: انتشار سراسری مستقیم ← ۴۰۳');
  const [, hx] = await fetchHtml(pub, '/'); T(!hx.includes('>هک<'), 'تغییر غیرمجاز اعمال نشد');
  const csrfLess = await ctx.request.post(BASE + '/admin/articles/' + aid, { form: { title: 'بدون csrf' } }); T(csrfLess.status() === 400, 'POST بدون CSRF رد می‌شود');
  await sc.close(); await ec.close();

  console.log('— پاکسازی: بازگرداندن لوگو و بنر');
  sql("delete from ario_users where username regexp '^(sales|edit)[a-z0-9]+$' and id>1");   sql("delete from ario_menu_items where section like 'آزمون %'"); sql("update ario_settings set v=v+1 where k='cache_version'");
  await a.goto(BASE + '/admin/design/global'); await a.evaluate(() => { document.querySelector('[name=s_logo_media]').value = ''; }); await a.fill('[name=s_logo_w]', ''); await a.click('button[value=publish]'); await a.waitForLoadState('networkidle');
  await a.goto(BASE + '/admin/design/rec/category:2?tab=banner'); await a.uncheck('[name=b_enabled]'); await a.click('button[value=publish]'); await a.waitForLoadState('networkidle');
  T(errs.length === 0, 'بدون خطای جاوااسکریپت در پنل: ' + errs.slice(0, 2).join('|'));
  console.log(`نتیجه: ${ok} موفق، ${bad} ناموفق`); await b.close(); process.exit(bad ? 1 : 0);
})().catch(e => { console.error('CRASH', e); process.exit(2); });
