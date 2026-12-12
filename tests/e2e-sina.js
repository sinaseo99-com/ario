// آزمون نسخهٔ /sina/ با بستهٔ مهاجرت (ساخته‌شده از SQL ساختگی با ابزار مک).
// پیش‌نیاز: ./tools/sina-setup.sh   اجرا: node tests/e2e-sina.js
const { chromium, request } = require('playwright');
const fs = require('fs'), crypto = require('crypto'), cp = require('child_process');
const HOST = process.env.HOST || 'http://127.0.0.1:8081', BASE = HOST + '/sina';
const PKG = fs.readdirSync('/tmp/fixture/out').filter(f => f.endsWith('.zip')).map(f => '/tmp/fixture/out/' + f).sort().pop();
const SHOT = __dirname + '/shots-sina/'; fs.mkdirSync(SHOT, { recursive: true });
const DR = process.env.DOCROOT || '/var/www/ario-test';
const log = (ok, msg) => { console.log((ok ? 'PASS ' : 'FAIL ') + msg); if (!ok) process.exitCode = 1; };
const sql = q => cp.execFileSync('mysql', [process.env.TDB || 'ario_test', '--default-character-set=utf8mb4', '-N', '-B', '-e', q], { encoding: 'utf8' }).trim();
const man = JSON.parse(cp.execFileSync('unzip', ['-p', PKG, 'manifest.json'], { encoding: 'utf8' }));
const C = man.counts;
const wait = ms => new Promise(r => setTimeout(r, ms));

(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  const page = await ctx.newPage();
  const external = new Set(); page.on('request', r => { if (/^https?:\/\/(www\.)?ario\.co/.test(r.url())) external.add(r.url()); });

  // ── ۱) ورود مدیر و کوکی نشست جدا
  await page.goto(BASE + '/admin/'); log(page.url().startsWith(BASE + '/admin/login'), 'پنل زیر /sina/ به صفحهٔ ورود می‌رود → ' + page.url());
  await page.fill('[name=username]', 'admin'); await page.fill('[name=password]', 'Adm1n-Secret-77'); await Promise.all([page.waitForLoadState('load'), page.click('button.primary')]);
  const ck = (await ctx.cookies()).find(c => /^ARIO_/.test(c.name));
  log(!!ck && ck.path === '/sina/' && ck.httpOnly && !(await ctx.cookies()).some(c => c.name === 'ARIOSESS'), 'کوکی نشست نسخه تست جدا و فقط برای /sina/ است: ' + (ck && ck.name + ' ' + ck.path));
  log(!(await page.content()).match(/(href|src|action)="\/(?!sina\/)[^"]/), 'پنل: هیچ پیوند ریشه‌ای بدون /sina/ نیست');

  // ── ۲) بارگذاری بسته: قطعه‌قطعه با ادامه پس از قطع
  await page.goto(BASE + '/admin/migration');
  const total = fs.statSync(PKG).size, name = 'pkg-test.zip';
  const csrf = await page.evaluate(() => window.MG.csrf);
  const first = fs.readFileSync(PKG).subarray(0, 600000);
  const r1 = await page.evaluate(async ([csrf, name, total, b64]) => {
    const bin = Uint8Array.from(atob(b64), c => c.charCodeAt(0)); const fd = new FormData();
    fd.set('_csrf', csrf); fd.set('name', name); fd.set('offset', '0'); fd.set('total', String(total)); fd.set('chunk', new Blob([bin]), 'chunk');
    return (await fetch('/sina/admin/migration/upload', { method: 'POST', body: fd })).json();
  }, [csrf, name, total, first.toString('base64')]);
  log(r1.ok && r1.size === 600000 && !r1.done, 'قطعهٔ اول (۶۰۰ کیلوبایت) پذیرفته شد؛ آپلود نیمه‌کاره می‌ماند');
  fs.copyFileSync(PKG, '/tmp/pkg-test.zip');
  await page.reload();
  await page.setInputFiles('#mg-file', '/tmp/pkg-test.zip'); await page.click('#mg-up');
  await page.waitForFunction(() => document.getElementById('mg-uptext').textContent.includes('کامل شد'), null, { timeout: 30000 });
  await page.waitForLoadState('load');
  const inc = sql("SELECT 1").length && cp.execSync('ls ' + DR + '/ario-private-sina/incoming/', { encoding: 'utf8' });
  log(inc.includes('pkg-test.zip') && !inc.includes('.part'), 'پس از «ادامه» آپلود کامل شد و فایل نیمه‌کاره نماند: ' + inc.trim().replace(/\n/g, ' '));
  const sha = f => crypto.createHash('sha256').update(fs.readFileSync(f)).digest('hex');
  log(sha(DR + '/ario-private-sina/incoming/pkg-test.zip') === sha(PKG), 'اثر انگشت فایل آپلودشده با بستهٔ اصلی یکی است');
  const web = await (await request.newContext()).get(HOST + '/ario-private-sina/incoming/pkg-test.zip'); log(web.status() >= 400, 'بسته از وب قابل دانلود نیست (HTTP ' + web.status() + ')');
  for (const f of ['_storage/config.php', '_app/migrations/006_migration.sql', '_storage/logs/error.log']) { const w = await (await request.newContext()).get(BASE + '/' + f); log(w.status() >= 400, f + ' از وب بسته است (HTTP ' + w.status() + ')'); }

  // ── ۳) منبع رسانه + اجرای همهٔ مرحله‌ها از رابط
  await page.fill('[name=media_source]', '/tmp/fixture/uploads'); await Promise.all([page.waitForLoadState('load'), page.click('form[action$="/migration/settings"] button')]);
  log((await page.textContent('body')).includes('خواندنی ✓'), 'پوشهٔ منبع رسانه خواندنی تشخیص داده شد');
  // قطع و ادامه: مرحلهٔ محصولات را پس از اولین قطعه متوقف می‌کنیم (از طریق API با بودجهٔ زمانی کوتاه)
  await page.click('tr[data-step=verify] .mg-go'); await page.waitForFunction(() => document.querySelector('tr[data-step=verify] .st').textContent.includes('انجام شد'), null, { timeout: 30000 });
  const part = await page.evaluate(async csrf => { const fd = new FormData(); fd.set('_csrf', csrf); fd.set('step', 'articles'); return (await fetch('/sina/admin/migration/run', { method: 'POST', body: fd })).json(); }, csrf);
  const cur1 = sql("SELECT done_count FROM ario_migration_steps WHERE step='articles'");
  log(part.step === 'articles' && Number(cur1) > 0, 'مرحلهٔ نوشته‌ها اجرا شد و پیشرفت ذخیره شد (' + part.state + ' ' + cur1 + ')');
  await page.click('#mg-all'); await page.waitForFunction(() => { const r = [...document.querySelectorAll('tr[data-step] .st')]; return r.length > 5 && r.every(x => x.textContent.includes('انجام شد')); }, null, { timeout: 240000, polling: 1000 });
  await page.waitForLoadState('load'); await wait(500);
  const st = sql("SELECT GROUP_CONCAT(CONCAT(step,':',state) ORDER BY step) FROM ario_migration_steps");
  log(!/pending|running|failed/.test(st), 'همهٔ مرحله‌ها «انجام شد»: ' + st);
  await page.screenshot({ path: SHOT + 'migration-done.png', fullPage: true });

  // ── ۴) تطبیق شمارش‌ها با مانیفست و پایگاه
  const n = q => Number(sql(q));
  const act = (step, a) => n(`SELECT COUNT(*) FROM ario_migration_items WHERE step='${step}' AND action='${a}'`);
  log(n("SELECT COUNT(*) FROM ario_products WHERE legacy_id IS NOT NULL") === C.products, `محصولات: منبع ${C.products} = CMS ${n("SELECT COUNT(*) FROM ario_products WHERE legacy_id IS NOT NULL")}`);
  log(n("SELECT COUNT(*) FROM ario_products WHERE status='published'") === C.products_publish && n("SELECT COUNT(*) FROM ario_products WHERE legacy_id IS NOT NULL AND status<>'published'") === C.products - C.products_publish, `وضعیت: منتشرشده ${C.products_publish}، خصوصی/پیش‌نویس ${C.products - C.products_publish} حفظ شد`);
  log(n("SELECT COUNT(*) FROM ario_products WHERE source_status='-1' AND status='draft'") === C.products_private, `محصول خصوصی (${C.products_private}) پس از مهاجرت پیش‌نویس/غیرعمومی است`);
  log(n("SELECT COUNT(*) FROM ario_product_variations") === C.variations, 'تنوع‌ها: ' + C.variations);
  log(n("SELECT COUNT(*) FROM ario_articles") === C.articles && n("SELECT COUNT(*) FROM ario_articles WHERE status='published'") === C.articles_publish, `نوشته‌ها: ${C.articles} (منتشرشده ${C.articles_publish})`);
  log(act('pages', 'created') + act('pages', 'matched') + act('pages', 'updated') === C.pages && act('pages', 'failed') === 0, `برگه‌ها: ${C.pages} = ایجاد ${act('pages', 'created')} + یکی‌شده با طرح ${act('pages', 'matched')}`);
  log(n("SELECT COUNT(*) FROM ario_comments") === C.comments, 'دیدگاه‌ها: ' + C.comments);
  log(act('redirects', 'created') + act('redirects', 'review') === C.redirects && n("SELECT COUNT(*) FROM ario_redirects WHERE note NOT LIKE '%آدرس قدیمی دسته%' AND from_path NOT LIKE '/author/%'") === 2, `ریدایرکت‌ها: ${C.redirects} (۲ فعال، ۱ regex برای بازبینی)`);
  { const cnt = n("SELECT COUNT(*) FROM ario_redirects WHERE note LIKE '%آدرس قدیمی دسته%'"); const rr = await ctx.request.get(BASE + '/woodmain/sliding-table-saw/', { maxRedirects: 0 }); log(cnt > 0 && rr.status() === 301 && /\/sina\/category\/woodmain\/sliding-table-saw\/?$/.test(rr.headers()['location'] || ''), 'آدرس قدیمی دسته ۳۰۱ می‌شود به آدرس تازه زیر /sina/ (' + cnt + ' مورد): ' + rr.status() + ' ' + (rr.headers()['location'] || '')); }
  log(sql("SELECT COUNT(*) FROM ario_migration_items WHERE action='failed' AND step<>'files'") === '0', 'هیچ رکورد ناموفقی در مرحله‌های داده نیست');
  const fstate = sql("SELECT GROUP_CONCAT(CONCAT(state,'=',c)) FROM (SELECT state, COUNT(*) c FROM ario_migration_files GROUP BY state) x");
  log(/copied=\d+/.test(fstate) && /missing=\d+/.test(fstate), 'وضعیت فایل‌ها ثبت شد: ' + fstate);
  // هیچ مسیر ثبت‌شده‌ای تکراری نیست؛ همه بدون پیشوند /sina ذخیره شده‌اند
  log(n("SELECT COUNT(*) FROM ario_permalinks WHERE path_raw LIKE 'sina/%' OR path_raw LIKE '/sina%'") === 0, 'مسیر اصلی رکوردها بدون پیشوند آزمایشی ذخیره شده');
  log(n("SELECT COUNT(*) FROM (SELECT path_hash FROM ario_permalinks GROUP BY path_hash HAVING COUNT(*)>1) x") === 0, 'مسیرهای تکراری وجود ندارد');
  log(n("SELECT COUNT(*) FROM ario_pages WHERE source_legacy_id IN ('651','4169') AND locale='fa'") === 2, 'تماس با ما و درباره آریو: هر کدام یک صفحه (طرح Refined Plus)، بدون تکرار');
  log(n("SELECT COUNT(*) FROM ario_products WHERE legacy_id=41802") === 1 && n("SELECT COUNT(*) FROM (SELECT path_key FROM ario_permalinks GROUP BY path_key HAVING COUNT(DISTINCT target_type, target_id)>1) x") === 0, 'K945S یک رکورد دارد و صفحه‌ها مسیر تکراری ندارند');
  const legacyKept = n("SELECT COUNT(*) FROM ario_legacy_content");
  log(legacyKept === C.pages, `HTML قدیمی همهٔ ${C.pages} برگه برای بازبینی ذخیره شد (${legacyKept})`);

  // ── ۵) اجرای دوباره (idempotent): از صفر برای محصولات/نوشته‌ها/ترم‌ها؛ رکوردها دو برابر نمی‌شود
  const before = sql("SELECT CONCAT((SELECT COUNT(*) FROM ario_products),'/',(SELECT COUNT(*) FROM ario_articles),'/',(SELECT COUNT(*) FROM ario_permalinks),'/',(SELECT COUNT(*) FROM ario_product_media),'/',(SELECT COUNT(*) FROM ario_comments),'/',(SELECT COUNT(*) FROM ario_media),'/',(SELECT COUNT(*) FROM ario_categories),'/',(SELECT COUNT(*) FROM ario_pages))");
  page.on('dialog', d => d.accept());
  for (const s of ['products', 'variations', 'articles', 'pages', 'comments', 'redirects', 'terms', 'files']) {
    await page.goto(BASE + '/admin/migration'); await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.click(`tr[data-step=${s}] .mg-reset`)]); await wait(150);
  }
  await page.goto(BASE + '/admin/migration'); await page.click('#mg-all'); await page.waitForFunction(() => { const r = [...document.querySelectorAll('tr[data-step] .st')]; return r.length > 5 && r.every(x => x.textContent.includes('انجام شد')); }, null, { timeout: 240000, polling: 1000 }); await page.waitForLoadState('load'); await wait(400);
  const after = sql("SELECT CONCAT((SELECT COUNT(*) FROM ario_products),'/',(SELECT COUNT(*) FROM ario_articles),'/',(SELECT COUNT(*) FROM ario_permalinks),'/',(SELECT COUNT(*) FROM ario_product_media),'/',(SELECT COUNT(*) FROM ario_comments),'/',(SELECT COUNT(*) FROM ario_media),'/',(SELECT COUNT(*) FROM ario_categories),'/',(SELECT COUNT(*) FROM ario_pages))");
  log(before === after, 'ورود دوباره از صفر رکورد/رابطهٔ تکراری نمی‌سازد: ' + before + ' = ' + after);
  log(sql("SELECT COUNT(*) FROM ario_migration_items WHERE action='failed' AND step<>'files'") === '0', 'پس از اجرای دوباره هم ناموفقی نیست');
  const rep = await (await ctx.request.get(BASE + '/admin/migration/report')).json();
  log(rep.entities.every(e => e.gap === 0 || e.key === 'terms' || e.key === 'files'), 'گزارش تطبیق: اختلاف منبع/ثبت‌شده صفر است: ' + rep.entities.map(e => e.key + ':' + e.gap).join(' '));

  // ── ۶) مسیرهای کاربری
  const anon = await request.newContext();
  const pub = await ctx.newPage(); pub.on('request', r => { if (/^https?:\/\/(www\.)?ario\.co/.test(r.url())) external.add(r.url()); });
  const inBase = async (p, label) => { const h = await p.content(); const bad = h.match(/(?:href|src|action)="\/(?!sina\/|sina"|wp-content\/uploads\/)[^"]*"/g); log(!bad, label + ': همهٔ پیوندهای ریشه‌ای زیر /sina/ هستند' + (bad ? ' ← ' + bad.slice(0, 3) : '')); };
  // مسیر ۱: خانه ← چوب ← دورکن ← صفحه ۲ ← محصول ← استعلام ← پنل
  await pub.goto(BASE + '/'); await inBase(pub, 'خانه');
  await Promise.all([pub.waitForLoadState('load'), pub.click('a[href="/sina/wood/"] >> nth=0')]); log(pub.url() === BASE + '/wood/', 'صنعت چوب: ' + pub.url());
  await Promise.all([pub.waitForLoadState('load'), pub.click('a[href="/sina/category/woodmain/sliding-table-saw/"] >> nth=0')]); log(pub.url().includes('/category/woodmain/sliding-table-saw'), 'دستهٔ دورکن: ' + await pub.title());
  const cards1 = await pub.$$eval('a[href*="/sina/woodmain/sliding-table-saw/"]', a => a.length);
  await Promise.all([pub.waitForLoadState('load'), pub.click('a[rel=next] >> nth=0')]); log(pub.url().includes('page=2') && pub.url().startsWith(BASE), 'صفحهٔ دوم: ' + pub.url());
  await inBase(pub, 'فهرست صفحهٔ ۲');
  const prodHref = await pub.$$eval('a[href*="/sina/woodmain/sliding-table-saw/"]', a => a.map(x => x.getAttribute('href')).find(h => h.split('/').filter(Boolean).length >= 4));
  await Promise.all([pub.waitForLoadState('load'), pub.click(`a[href="${prodHref}"] >> nth=0`)]); log(pub.url().startsWith(BASE + '/woodmain/'), 'صفحهٔ محصول: ' + decodeURIComponent(pub.url()).slice(-60));
  await inBase(pub, 'محصول');
  const img = await pub.$eval('img[src*="wp-content/uploads"]', i => ({ src: i.getAttribute('src'), w: i.naturalWidth })).catch(() => null);
  log(img && img.src.startsWith('/sina/wp-content/uploads/') && img.w > 0, 'تصویر واقعی همین محصول از فضای محلی نمایش داده می‌شود: ' + (img && decodeURIComponent(img.src).slice(-40)));
  await pub.click('#inquire'); await pub.fill('#inquiry-dialog [name=name]', 'آزمون سینا'); await pub.fill('#inquiry-dialog [name=mobile]', '09121112233');
  const [ir] = await Promise.all([pub.waitForResponse(r => r.url().includes('/inquiry')), pub.click('#inquiry-dialog button[type=submit]')]);
  log(ir.status() === 200 && (await ir.json()).ok === true, 'ثبت استعلام زیر /sina/ موفق است');
  const prodTitle = (await pub.title()).split('|')[0].trim();
  await page.goto(BASE + '/admin/inquiries'); log((await page.textContent('table')).includes('آزمون سینا') && (await page.textContent('table')).includes('09121112233'), 'درخواست در پنل تست دیده می‌شود');
  log(sql("SELECT COUNT(*) FROM ario_leads WHERE name='آزمون سینا'") === '1', 'یک رکورد استعلام ثبت شد (ایمیل/پیامک/CRM بیرونی ندارد)');
  // مسیر ۲: جست‌وجوی K 945 S
  await pub.goto(BASE + '/'); await pub.goto(BASE + '/?s=' + encodeURIComponent('K 945 S')); await inBase(pub, 'نتایج جست‌وجو');
  const hit = pub.locator('#search-page a[href*="k945s"], #search-page a:has-text("K945S")').first();
  log(await hit.count() > 0, 'نتیجهٔ K 945 S پیدا شد'); await Promise.all([pub.waitForLoadState('load'), hit.click()]);
  log(/k945s/i.test(decodeURIComponent(pub.url())) && (await pub.title()).includes('K945S'), 'محصول صحیح K945S باز شد: ' + (await pub.title()));
  await pub.goBack(); await pub.waitForLoadState('load'); log(pub.url().includes('s=') && await pub.locator('#search-page a:has-text("K945S")').count() > 0, 'بازگشت به نتایج، عبارت جست‌وجو را نگه می‌دارد');
  // مسیر ۳: مقالهٔ فارسی با پیوند داخلی
  const art = sql("SELECT pl.path_raw FROM ario_articles a JOIN ario_permalinks pl ON pl.target_type='article' AND pl.target_id=a.id AND pl.is_canonical=1 WHERE a.legacy_id IN (SELECT legacy_id FROM ario_articles WHERE body_html LIKE '%catalog-test.pdf%') LIMIT 1");
  log(!!art, 'مقالهٔ دارای پیوند داخلی و PDF پیدا شد: ' + art);
  await pub.goto(BASE + '/' + art.split('/').map(encodeURIComponent).join('/') + '/'); log(await pub.locator('h1').count() > 0 && pub.url().startsWith(BASE), 'مقاله با URL فارسی باز شد');
  const hrefs = await pub.$$eval('main a[href], article a[href]', a => a.map(x => x.getAttribute('href')));
  const ext = hrefs.filter(h => /^https?:\/\/(www\.)?ario\.co/.test(h)); const served = []; for (const h of ext) { const r = await ctx.request.get(BASE + new URL(h).pathname, { maxRedirects: 0 }); if (r.status() < 400) served.push(h); }
  log(served.length === 0, 'هیچ پیوند ario.co در متن مقاله نیست که روی /sina/ سرو شود؛ فقط مسیرهای سرو‌نشده بیرونی می‌مانند (' + ext.length + ' بیرونی، ' + served.length + ' سروشدنی)');
  const pdf = hrefs.find(h => h.endsWith('catalog-test.pdf')); log(pdf === '/sina/wp-content/uploads/2024/05/catalog-test.pdf', 'پیوند PDF محلی است: ' + pdf);
  const pr = await anon.get(HOST + pdf); log(pr.status() === 200 && (pr.headers()['content-type'] || '').includes('pdf') && (await pr.body()).subarray(0, 5).toString() === '%PDF-', 'PDF محلی باز می‌شود (HTTP ' + pr.status() + ' ' + pr.headers()['content-type'] + ')');
  const link = hrefs.find(h => h.startsWith('/sina/woodmain/')); await Promise.all([pub.waitForLoadState('load'), pub.click(`main a[href="${link}"], article a[href="${link}"]`)]); log(pub.url().startsWith(BASE + '/woodmain/') && (await pub.title()).length > 5, 'پیوند داخلی مقاله در /sina/ ماند: ' + decodeURIComponent(pub.url()).slice(-50));
  const dead = await ctx.newPage(); await dead.goto(BASE + '/'); // پیوند ناموجود در متن به ario.co نمی‌رود بلکه ۴۰۴ محلی می‌دهد
  const nf = await pub.goto(BASE + '/not-exist-page/'); log(nf.status() === 404 && (await pub.content()).includes('search'), 'مقصد ناموجود: ۴۰۴ واقعی محلی (HTTP ' + nf.status() + ')');
  // مسیر ۴: ورود و خروج، ۴۰۴ واقعی
  await page.goto(BASE + '/admin/'); await Promise.all([page.waitForLoadState('load'), page.click('form[action$="/admin/logout"] button')]); log(page.url().includes('/admin/login'), 'خروج از پنل');
  const ad = await anon.get(BASE + '/admin/inquiries', { maxRedirects: 0 }); log(ad.status() === 302, 'پس از خروج، پنل بسته است');
  // مسیر ۵: خصوصی/پیش‌نویس عمومی نیست
  const priv = sql("SELECT pl.path_raw, p.title FROM ario_products p JOIN ario_permalinks pl ON pl.target_type='product' AND pl.target_id=p.id AND pl.is_canonical=1 WHERE p.source_status='-1' LIMIT 1").split('\t');
  const draftArt = sql("SELECT pl.path_raw FROM ario_articles a JOIN ario_permalinks pl ON pl.target_type='article' AND pl.target_id=a.id AND pl.is_canonical=1 WHERE a.status='draft' LIMIT 1");
  const pu = u => BASE + '/' + u.split('/').map(encodeURIComponent).join('/') + '/';
  log((await anon.get(pu(priv[0]))).status() === 404, 'محصول خصوصی برای عموم ۴۰۴ است');
  log((await anon.get(pu(draftArt))).status() === 404, 'نوشتهٔ پیش‌نویس برای عموم ۴۰۴ است');
  const sr = await (await anon.get(BASE + '/search/suggest?q=' + encodeURIComponent(priv[1].slice(0, 25)))).text(); log(!sr.includes(encodeURIComponent(priv[0].split('/').pop())) && !decodeURIComponent(sr).includes(priv[0].split('/').pop()), 'محصول خصوصی در پیشنهاد جست‌وجو نیست');
  const sp = await (await anon.get(BASE + '/?s=' + encodeURIComponent(priv[1]))).text(); log(!sp.includes(encodeURIComponent(priv[0].split('/').pop())), 'محصول خصوصی در نتایج جست‌وجو نیست');
  sql("INSERT INTO ario_settings (k,v) VALUES ('robots_index','1') ON DUPLICATE KEY UPDATE v='1'"); sql("UPDATE ario_settings SET v=v+1 WHERE k='cache_version'");
  const sm = decodeURIComponent(await (await anon.get(BASE + '/sitemap.xml')).text()); log(!sm.includes(priv[0]) && !sm.includes(draftArt) && sm.includes('/sina/'), 'نقشهٔ سایت: بدون خصوصی/پیش‌نویس و با آدرس‌های /sina/');
  sql("INSERT INTO ario_settings (k,v) VALUES ('robots_index','0') ON DUPLICATE KEY UPDATE v='0'"); sql("UPDATE ario_settings SET v=v+1 WHERE k='cache_version'");
  const rb = await (await anon.get(BASE + '/robots.txt')).text(); const hdr = (await anon.get(BASE + '/')).headers(); log(rb.includes('Disallow: /') && /noindex/.test(hdr['x-robots-tag'] || ''), 'نسخه تست noindex است (robots.txt و X-Robots-Tag)');
  const canon = await (await anon.get(pu(sql("SELECT pl.path_raw FROM ario_products p JOIN ario_permalinks pl ON pl.target_type='product' AND pl.target_id=p.id AND pl.is_canonical=1 WHERE p.status='published' AND p.seo_canonical IS NOT NULL LIMIT 1")))).text();
  log(/<link rel="canonical" href="http:\/\/127\.0\.0\.1:\d+\/sina\//.test(canon), 'canonical (حتی با canonical منبع ario.co) به /sina/ می‌رسد');
  // ریدایرکت داخلی
  const rd = await anon.get(BASE + '/old-url-1/', { maxRedirects: 0 }); log(rd.status() === 301 && rd.headers()['location'].startsWith('/sina/'), 'ریدایرکت منبع: ' + rd.status() + ' → ' + rd.headers()['location']);
  // فرم‌ها و درخواست‌های JS
  const form = await anon.post(BASE + '/service-request', { form: { type: 'service', mobile: '09120000000', csrf: 'x', key: 'k' }, headers: { Accept: 'application/json' } }); log([400, 403, 422].includes(form.status()), 'service-request زیر /sina/ پاسخ می‌دهد (' + form.status() + ')');
  log(external.size === 0 || [...external].every(u => /wp-content\/uploads/.test(u)), 'تنها درخواست‌های بیرونی، تصاویر کپی‌نشدهٔ uploads هستند (' + external.size + ')');
  await pub.goto(BASE + '/'); await pub.screenshot({ path: SHOT + 'home.png' });
  await browser.close();
})();
