require('./ui-compat');
// مسیر کامل: ورود مدیر ← import ← ویرایش ← خروجی عمومی ← پیش‌نویس ← استعلام ← مشاهده در پنل.
// اجرا پس از e2e-install.js:  node tests/e2e-flow.js
const { chromium, request } = require('playwright'); const fs = require('fs'); const path = require('path'); const { execSync } = require('child_process');
const BASE = process.env.BASE || 'http://127.0.0.1:8081';
const SRC = process.env.SRC || '/home/user/ario-src/sources', EVID = process.env.EVID || '/home/user/ario-evidence';
const WC = fs.readdirSync(SRC).find(f => f.startsWith('wc-')), sorted = fs.readdirSync(SRC).filter(f => f.endsWith('.csv') && !f.startsWith('wc-')).map(f => [f, fs.statSync(path.join(SRC, f)).size]).sort((a, b) => a[1] - b[1]);
// Playwright نام فایل فارسی را بی‌صدا نمی‌پذیرد؛ نسخه ASCII موقت (فقط در آزمون)
const T = fs.mkdtempSync('/tmp/ario-e2e-'); fs.copyFileSync(path.join(SRC, sorted[0][0]), T + '/pages.csv'); fs.copyFileSync(path.join(SRC, sorted[1][0]), T + '/posts.csv');
const PAGES = T + '/pages.csv', POSTS = T + '/posts.csv';
const P = '/woodmain/sliding-table-saw/%D8%AF%D8%B3%D8%AA%DA%AF%D8%A7%D9%87-%D8%AF%D9%88%D8%B1%DA%A9%D9%86-felder-k945s/';
const sql = q => execSync(`mysql --default-character-set=utf8mb4 -N -B ${process.env.TDB || 'ario_test'} -e ${JSON.stringify(q)}`).toString().trim();
let fails = 0; const log = (ok, m) => { console.log((ok ? 'PASS ' : 'FAIL ') + m); if (!ok) fails++; };
const SHOT = __dirname + '/shots/';
(async () => {
  const browser = await chromium.launch(); const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } }); const page = await ctx.newPage();
  // ── ورود
  await page.goto(BASE + '/admin/'); log(page.url().endsWith('/admin/login'), 'بدون ورود، پنل به صفحه ورود می‌رود');
  await page.fill('[name=username]', 'admin'); await page.fill('[name=password]', 'wrong-pass'); await page.click('button.primary');
  log((await page.textContent('main')).includes('درست نیست'), 'گذرواژه غلط رد می‌شود');
  await page.fill('[name=username]', 'admin'); await page.fill('[name=password]', 'Adm1n-Secret-77'); await Promise.all([page.waitForURL('**/admin/'), page.click('button.primary')]);
  log(true, 'ورود مدیر موفق'); await page.screenshot({ path: SHOT + 'admin-dashboard.png' });
  // ── import: dry-run فقط 41802
  const upload = async (kind, file, mode, only) => {
    await page.goto(BASE + '/admin/import'); await page.selectOption('[name=kind]', kind); await page.setInputFiles('[name=csv]', file);
    if (mode) await page.selectOption('[name=mode]', mode); if (only) await page.fill('[name=only_ids]', only);
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.click('button.primary')]);
  };
  const runAll = async () => { if (await page.locator('[data-gate]').count()) await page.check('[data-gate]'); await page.click('#run-go'); await page.waitForFunction(() => ['done', 'کامل شد'].includes(document.getElementById('run-state')?.textContent) || false, null, { timeout: 120000 }).catch(() => {}); await page.waitForLoadState('load'); await page.waitForTimeout(800); };
  const summary = async () => (await page.$$eval('table tbody tr', r => r.slice(0, 8).map(x => x.innerText.replace(/\s+/g, ' ')))).join(' | ');
  await upload('wc_products', path.join(SRC, WC), 'dry', '41802'); await runAll();
  log((await page.textContent('main')).includes('dry-run') || (await page.textContent('main')).includes('آزمایشی'), 'dry-run برای 41802: ' + await summary());
  log(sql('SELECT COUNT(*) FROM ario_products') === '1', 'dry-run چیزی ننوشت (هنوز فقط محصول نمونه) → ' + sql('SELECT COUNT(*) FROM ario_products'));
  // ── import واقعی همه
  await upload('wc_products', path.join(SRC, WC), 'real'); await runAll(); const s1 = await summary(); console.log('  import واقعی:', s1);
  log(sql('SELECT COUNT(*) FROM ario_products') === '270', 'پس از import واقعی ۲۷۰ محصول (' + sql('SELECT COUNT(*) FROM ario_products') + ')');
  log(sql('SELECT COUNT(*) FROM ario_products WHERE legacy_id=41802') === '1', 'محصول 41802 فقط یک‌بار (نمونه نصب با import یکی شد)');
  log(sql("SELECT COUNT(*) FROM ario_products WHERE status='draft'") === '42' && sql("SELECT COUNT(*) FROM ario_products WHERE source_status='-1'") === '42', '۴۲ پیش‌نویس با source_status=-1 حفظ شد، ۲۲۸ منتشرشده: ' + sql("SELECT COUNT(*) FROM ario_products WHERE status='published'"));
  log(sql('SELECT COUNT(*) FROM ario_import_rows WHERE action=\'error\'') === '0', 'خطای ردیفی در import: ' + sql("SELECT COUNT(*) FROM ario_import_rows WHERE action='error'"));
  // ── import دوباره: بدون رکورد جدید
  await upload('wc_products', path.join(SRC, WC), 'real'); await runAll();
  log(sql('SELECT COUNT(*) FROM ario_products') === '270' && sql("SELECT COUNT(*) FROM ario_permalinks WHERE target_type='product'") === '270', 'import مجدد: هنوز ۲۷۰ محصول/۲۷۰ مسیر؛ ' + (await summary()));
  // ── نوشته‌ها با محتوا (ورود مرحله‌ای از پنل)
  await upload('wp_post_content', POSTS, 'real'); await runAll();
  log(sql('SELECT COUNT(*) FROM ario_articles') === '286' && sql("SELECT COUNT(*) FROM ario_articles WHERE status='published'") === '235', 'مقاله‌ها: ۲۸۶ رکورد (۲۳۵ منتشرشده، ۵۱ پیش‌نویس) · خطا: ' + sql("SELECT COUNT(*) FROM ario_import_rows WHERE action='error'"));
  log(sql("SELECT COUNT(*) FROM ario_articles WHERE source_date LIKE '1970%' AND date_flag='date_1970'") === '28', 'تاریخ‌های ۱۹۷۰ مقاله‌ها حفظ و علامت‌گذاری شد (۲۸)');
  log(sql("SELECT COUNT(*) FROM ario_permalinks WHERE target_type='article' AND is_canonical=0") >= '1', 'Permalink متفاوت به‌عنوان نام دیگر ثبت شد (بدون ریدایرکت): ' + sql("SELECT COUNT(*) FROM ario_permalinks WHERE target_type='article' AND is_canonical=0"));
  // ── دفتر URL
  for (const [k, f] of [['wp_page', PAGES], ['wp_post', POSTS], ['homepage_link', EVID + '/homepage-link-targets.txt']]) await upload(k, f);
  console.log('  دفتر URL:', sql("SELECT source_type, COUNT(*) FROM ario_url_registry GROUP BY source_type").replace(/\n/g, ' ; '));
  log(sql("SELECT COUNT(*) FROM ario_url_registry WHERE source_type='wp_post'") === '286' && sql("SELECT COUNT(*) FROM ario_url_registry WHERE source_type='wp_page'") === '34', 'دفتر URL: ۲۸۶ نوشته و ۳۴ برگه');
  log(sql("SELECT COUNT(*) FROM ario_url_registry WHERE source_type='wp_page' AND (path_raw LIKE '%/cart/' OR path_raw LIKE '%/checkout/' OR title LIKE '%پیش فاکتور%')") === '3', '/cart/، /checkout/ و «پیش فاکتور سبد خرید» ردیف مستقل دارند');
  log(sql("SELECT COUNT(*) FROM ario_url_registry WHERE comparison='different_path' AND source_type='wp_post'") === '72', 'اختلاف Permalink/Custom URI نگه‌داری شد: ' + sql("SELECT COUNT(*) FROM ario_url_registry WHERE comparison='different_path' AND source_type='wp_post'") + ' نوشته');
  console.log('  علت اختلاف‌ها:', sql("SELECT notes, COUNT(*) FROM ario_url_registry WHERE comparison='different_path' GROUP BY notes").replace(/\n/g, ' ; '));
  log(sql("SELECT COUNT(*) FROM ario_review_flags WHERE code='date_1970' AND entity_type='wp_post'") === '28', 'تاریخ ۱۹۷۰ برای بازبینی علامت خورد (۲۸)، تاریخ جایگزین نشد');
  log(sql("SELECT COUNT(*) FROM ario_url_registry WHERE path_raw LIKE '%/Tour/%'") >= '1' && sql("SELECT COUNT(*) FROM ario_url_registry WHERE path_raw LIKE '%product//%'") >= '1', 'T بزرگ /Tour/ و شکل دو‌اسلشی برند در دفتر ثبت شد');
  console.log('  پرچم‌های بازبینی:', sql('SELECT code, COUNT(*) FROM ario_review_flags GROUP BY code').replace(/\n/g, ' ; '));
  log(sql("SELECT COUNT(*) FROM ario_review_flags WHERE code='brand_title_conflict' AND entity_id='3447'") === '1', 'رکورد متعارض 3447 علامت‌گذاری شد؛ عنوان و برند خام: ' + sql("SELECT title FROM ario_products WHERE legacy_id=3447"));
  // ── خانه: ویترین از دیتابیس
  await page.goto(BASE + '/'); const cards = await page.$$eval('#products .product', e => e.length); log(cards === 16, 'ویترین خانه ' + cards + ' کارت از دیتابیس می‌خواند (طرح: ۱۶)');
  console.log('  کارت بدون لوگوی برند:', await page.$$eval('#products .product', e => e.filter(x => x.querySelector('.brandspace')).length), '· تصویر خراب:', await page.$$eval('#products .product img', e => e.filter(i => i.complete && !i.naturalWidth).length));
  await page.screenshot({ path: SHOT + 'home-after-import.png', fullPage: true });
  // ── ویرایش محصول در پنل
  await page.goto(BASE + '/admin/products?q=41802'); const href = await page.getAttribute('table a.record', 'href'); await page.goto(BASE + href);
  const before = await (await ctx.request.get(BASE + P)).text();
  const pid = href.split('/').pop();
  const rows = await page.$$('#attr-rows tr'); let edited = false;
  for (let i = 0; i < rows.length; i++) { const n = await page.inputValue(`[name="attr_name[${i}]"]`); if (n === 'قدرت موتور') { await page.fill(`[name="attr_value[${i}]"]`, '11 اسب بخار'); edited = true; } }
  await page.fill('[name=model]', 'K945S'); await page.screenshot({ path: SHOT + 'admin-product-edit.png', fullPage: true });
  await Promise.all([page.waitForLoadState('load'), page.click('button.primary')]);
  log(edited && (await page.textContent('main')).includes('ذخیره شد'), 'ویژگی «قدرت موتور» در پنل تغییر کرد و ذخیره شد');
  const after = await (await ctx.request.get(BASE + P)).text();
  log(after.includes('<dd>۱۱ اسب بخار</dd>') && after.includes('<b>۱۱</b>') && !after.includes('<dd>۷.۵ اسب بخار</dd>'), 'صفحه محصول مقدار جدید را از دیتابیس می‌خواند (جدول + شاخص ۱۱)');
  log(sql('SELECT path_raw FROM ario_permalinks WHERE target_id=' + pid).includes('felder-k945s'), 'مسیر ثابت مستقل از ویرایش (' + sql('SELECT path_raw FROM ario_permalinks WHERE target_id=' + pid) + ')');
  await upload('wc_products', path.join(SRC, WC), 'real', '41802'); await runAll();
  log(/skipped_locked|در پنل ویرایش شده/.test(await page.textContent('main')) && sql('SELECT raw_value FROM ario_product_attributes WHERE product_id=' + pid + " AND name='قدرت موتور'") === '11 اسب بخار', 'import مجدد ویرایش دستی را رونویسی نکرد (skipped_locked)');
  // ── خروجی عمومی: canonical، اسکیما، robots
  await page.goto(BASE + P); await page.screenshot({ path: SHOT + 'product-impl-final.png', fullPage: true });
  const canon = await page.getAttribute('link[rel=canonical]', 'href'); const ld = await page.$$eval('script[type="application/ld+json"]', e => e.map(x => JSON.parse(x.textContent)));
  log(canon === BASE + decodeURIComponent('') + P, 'canonical = URL واقعی: ' + decodeURI(canon));
  const prod = ld.find(x => x['@type'] === 'Product'); log(!!prod && !prod.offers && !prod.aggregateRating && prod.brand?.name === 'Felder' && !!prod.image, 'JSON-LD Product بدون Offer/rating، با برند و تصویر واقعی: ' + JSON.stringify({ name: prod?.name, brand: prod?.brand?.name, model: prod?.model }));
  log(ld.some(x => x['@type'] === 'BreadcrumbList') && ld.some(x => x['@type'] === 'Organization'), 'BreadcrumbList و Organization موجودند');
  log((await page.getAttribute('meta[name=robots]', 'content')) === 'noindex,nofollow', 'پیش‌نمایش: robots=noindex (تنظیم ایندکس خاموش)');
  // ── پیش‌نویس و hidden
  const draft = sql("SELECT pl.path_raw FROM ario_products p JOIN ario_permalinks pl ON pl.target_id=p.id WHERE p.status='draft' LIMIT 1"); const draftUrl = '/' + draft.split('/').map(encodeURIComponent).join('/') + '/';
  const anon = await request.newContext(); const d = await anon.get(BASE + draftUrl); log(d.status() === 404, 'پیش‌نویس برای عموم ۴۰۴ است (' + d.status() + ')');
  const sm0 = await (await anon.get(BASE + '/sitemap.xml')).text(); log((sm0.match(/<loc>/g) || []).length === 0, 'سایت آزمایشی noindex: نقشهٔ سایت خالی است');
  sql("INSERT INTO ario_settings (k,v) VALUES ('robots_index','1') ON DUPLICATE KEY UPDATE v='1'"); sql("UPDATE ario_settings SET v=v+1 WHERE k='cache_version'");
  const sm = await (await anon.get(BASE + '/sitemap.xml')).text(); const locs = (sm.match(/<loc>/g) || []).length;
  const smLocs = [...sm.matchAll(/<loc>([^<]+)<\/loc>/g)].map(m => decodeURIComponent(m[1]).replace(/^https?:\/\/[^/]+(\/sina)?/, ''));
  const prodPaths = sql("SELECT pl.path_raw FROM ario_products p JOIN ario_permalinks pl ON pl.target_type='product' AND pl.target_id=p.id AND pl.is_canonical=1 WHERE p.status='published' AND p.catalog_visibility='visible' AND p.deleted_at IS NULL").split('\n').filter(Boolean).map(x => '/' + x + '/');
  const pagePaths = sql("SELECT pl.path_raw FROM ario_pages p JOIN ario_permalinks pl ON pl.target_type='page' AND pl.target_id=p.id AND pl.is_canonical=1 WHERE p.status='published' AND p.template='page' AND p.page_key NOT IN ('cart','checkout','account','account-security','proforma')").split('\n').filter(Boolean).map(x => '/' + x + '/');
  const inSm = new Set(smLocs); const allProd = prodPaths.every(x => inSm.has(x)), allPages = pagePaths.every(x => inSm.has(x));
  const draftIn = smLocs.some(x => x.includes(draft.split('/').pop()));
  log(allProd && allPages && !draftIn && locs === inSm.size && locs >= 1 + prodPaths.length + pagePaths.length, 'sitemap: همهٔ ' + prodPaths.length + ' محصول و ' + pagePaths.length + ' برگهٔ منتشرشده هست، پیش‌نویس نیست، تکراری ندارد (' + locs + ' آدرس شامل مجله)');
  sql("INSERT INTO ario_settings (k,v) VALUES ('robots_index','0') ON DUPLICATE KEY UPDATE v='0'"); sql("UPDATE ario_settings SET v=v+1 WHERE k='cache_version'");
  const hidden = sql("SELECT pl.path_raw FROM ario_products p JOIN ario_permalinks pl ON pl.target_id=p.id WHERE p.catalog_visibility='hidden' AND p.status='published' LIMIT 1");
  if (hidden) { const h = await anon.get(BASE + '/' + hidden.split('/').map(encodeURIComponent).join('/') + '/'); const body = await h.text(); const list = await (await anon.get(BASE + '/product/')).text(); log(h.status() === 200 && body.includes('noindex,follow') && !list.includes(encodeURIComponent(hidden.split('/').pop())), 'محصول hidden: لینک مستقیم ۲۰۰ با noindex، در فهرست/sitemap نیست'); }
  const lst = await (await anon.get(BASE + '/product/')).text(); log(!lst.includes(encodeURIComponent(draft.split('/').pop())), 'پیش‌نویس در فهرست عمومی نیست');
  const bf = await anon.get(BASE + '/product/?filter_brand=felder'); const bfb = await bf.text(); log(bf.status() === 200 && bfb.includes('محصولات فلدر'), 'پارامتر قدیمی ?filter_brand=felder کار می‌کند');
  // ── استعلام
  await page.goto(BASE + P); await page.click('#inquire'); await page.fill('#inquiry-dialog [name=name]', 'آزمون خودکار'); await page.fill('#inquiry-dialog [name=mobile]', '۰۹۱۲۳۴۵۶۷۸۹');
  await page.screenshot({ path: SHOT + 'inquiry-dialog.png' });
  await page.fill('#inquiry-dialog [name=mobile]', '0912345'); await page.click('#inquiry-dialog button[type=submit]'); log((await page.textContent('#inquiry-dialog output')).includes('معتبر نیست'), 'شماره نامعتبر در مرورگر رد شد');
  log(sql('SELECT COUNT(*) FROM ario_leads') === '0', 'هیچ لیدی از شماره نامعتبر ثبت نشد');
  await page.fill('#inquiry-dialog [name=mobile]', '۰۹۱۲۳۴۵۶۷۸۹');
  await Promise.all([page.waitForResponse(r => r.url().endsWith('/inquiry')), page.dblclick('#inquiry-dialog button[type=submit]')]);   // دوبار کلیک
  await page.waitForFunction(() => document.querySelector('#inquiry-dialog output').className === 'ok'); log(true, 'پیام تأیید: ' + await page.textContent('#inquiry-dialog output'));
  await page.screenshot({ path: SHOT + 'inquiry-success.png' });
  log(sql('SELECT COUNT(*) FROM ario_leads') === '1', 'دوبار کلیک → فقط ۱ لید');
  // ارسال دوباره با کلید جدید (صفحه تازه) و همان موبایل/محصول در ۱۰ دقیقه
  const form = { product: pid, csrf: await page.inputValue('#inquiry-dialog [name=csrf]'), key: 'manualkey-' + Date.now(), name: 'آزمون خودکار', mobile: '+98 912 345 6789', website: '' };
  const r2 = await anon.post(BASE + '/inquiry', { form, headers: { Accept: 'application/json' } }); const j2 = await r2.json();
  log(j2.ok && j2.duplicate && sql('SELECT COUNT(*) FROM ario_leads') === '1', 'ارسال دوباره (کلید جدید، قالب دیگر موبایل) → duplicate=true، هنوز ۱ لید');
  const r3 = await anon.post(BASE + '/inquiry', { form: { ...form, key: 'k' + Date.now(), csrf: 'bad' }, headers: { Accept: 'application/json' } }); log(r3.status() === 400, 'CSRF نامعتبر رد شد (400)');
  const r4 = await anon.post(BASE + '/inquiry', { form: { ...form, key: 'k2' + Date.now(), product: '99999999' }, headers: { Accept: 'application/json' } }); log(r4.status() === 422, 'محصول نامعتبر رد شد (422)');
  const r5 = await anon.post(BASE + '/inquiry', { form: { ...form, key: 'k3' + Date.now(), mobile: '09351112233', website: 'http://spam' }, headers: { Accept: 'application/json' } }); log(sql("SELECT COUNT(*) FROM ario_leads WHERE mobile='09351112233'") === '0', 'honeypot: لید ربات ذخیره نشد');
  const lead = sql('SELECT product_title, brand_name, mobile, source_url, status FROM ario_leads LIMIT 1'); console.log('  لید:', lead.replace(/\t/g, ' | '));
  log(lead.includes('Felder K945S') && lead.includes('فلدر') && lead.includes('09123456789') && lead.includes('felder-k945s'), 'نام محصول/برند/مبدأ از سمت سرور؛ موبایل فارسی یکسان‌سازی شد');
  // ── مشاهده در پنل
  await page.goto(BASE + '/admin/inquiries'); const t = await page.textContent('table'); log(t.includes('آزمون خودکار') && t.includes('09123456789') && t.includes('Felder K945S'), 'استعلام در پنل دیده می‌شود'); await page.screenshot({ path: SHOT + 'admin-inquiries.png' });
  await page.click('table a.record'); await page.selectOption('[name=status]', 'contacted'); await Promise.all([page.waitForLoadState('load'), page.click('button.primary')]); log(sql('SELECT status FROM ario_leads LIMIT 1') === 'contacted', 'تغییر وضعیت پیگیری ذخیره شد');
  log(sql("SELECT COUNT(*) FROM ario_audit_log WHERE detail LIKE '%0912%' OR detail LIKE '%Adm1n%'") === '0', 'لاگ مدیریتی موبایل/رمز ندارد');
  await browser.close(); console.log(fails ? `\n${fails} FAIL` : '\nهمه PASS'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error('CRASH', e); process.exit(2); });
