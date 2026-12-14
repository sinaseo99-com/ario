// ممیزی امنیتی جعبه‌سیاه: دسترسی بدون ورود، CSRF، نقش‌ها، XSS ذخیره‌شده، SQLi، تغییر مسیر باز، مسیرهای خصوصی، آپلود، هدرها، کوکی.
// اجرا: NODE_PATH=$(npm root -g) BASE=... TDB=... node tests/security-audit.js
const { chromium, request } = require('playwright'); const { execSync } = require('child_process');
const BASE = process.env.BASE || 'http://127.0.0.1:8081/sina';
const sql = q => execSync(`mysql --default-character-set=utf8mb4 -N -B ${process.env.TDB || 'ario_test'}`, { input: q }).toString().trim();
let fails = 0; const T = (ok, m) => { console.log((ok ? '  OK  ' : '  FAIL ') + m); if (!ok) fails++; };
(async () => {
  sql('delete from ario_rate_limits');
  const anon0 = await request.newContext({ maxRedirects: 0 }); const anon = { get: (p, o) => anon0.get(BASE + p, o), post: (p, o) => anon0.post(BASE + p, o) };
  console.log('— ۱) بدون ورود');
  for (const p of ['/admin', '/admin/products', '/admin/design', '/admin/design/global', '/admin/settings', '/admin/users', '/admin/backup', '/admin/media-import', '/admin/prefs', '/admin/design/resolve?u=/']) { const r = await anon.get(p); T([301, 302, 303, 401, 403].includes(r.status()), 'GET ' + p + ' ← ' + r.status()); }
  for (const p of ['/admin/design/global', '/admin/products/new', '/admin/settings', '/admin/prefs', '/admin/authors/new', '/admin/pages/new']) { const r = await anon.post(p, { form: { act: 'publish', title: 'x' } }); T([301, 302, 303, 401, 403].includes(r.status()), 'POST ' + p + ' ← ' + r.status()); }
  console.log('— ۲) مسیرهای خصوصی و فایل‌های حساس');
  for (const p of ['/_app/bootstrap.php', '/_app/core/DB.php', '/_storage/config.php', '/_storage/install.lock', '/_storage/backups/', '/.htaccess', '/.git/config', '/htaccess.dist', '/_storage/logs/', '/uploads/.htaccess']) { const r = await anon.get(p); T([403, 404].includes(r.status()), 'GET ' + p + ' ← ' + r.status()); }
  { const r = await anon.get('/install/'); T([403, 404, 301, 302].includes(r.status()) || !(await r.text()).includes('رمز'), 'نصب‌کننده پس از نصب بسته است (' + r.status() + ')'); }
  console.log('— ۳) هدرها و کوکی');
  { const r = await anon.get('/admin/login'); const h = r.headers(); T(/nosniff/i.test(h['x-content-type-options'] || ''), 'X-Content-Type-Options'); T(/DENY|SAMEORIGIN/i.test(h['x-frame-options'] || ''), 'X-Frame-Options'); T(/no-store/i.test(h['cache-control'] || ''), 'Cache-Control: no-store روی ورود'); T(!/x-powered-by/i.test(Object.keys(h).join(',')), 'بدون X-Powered-By'); T(/noindex/i.test(h['x-robots-tag'] || ''), 'X-Robots-Tag noindex در پنل'); }
  { const pg = await anon.get('/admin/login'); const tk = (/name="_csrf" value="([^"]+)"/.exec(await pg.text()) || [])[1] || ''; const r = await anon.post('/admin/login', { form: { _csrf: tk, username: 'admin', password: 'Adm1n-Secret-77' } }); const c = r.headersArray().filter(x => /set-cookie/i.test(x.name)).map(x => x.value).join(';'); T(/httponly/i.test(c), 'کوکی نشست HttpOnly'); T(/samesite=(lax|strict)/i.test(c), 'کوکی نشست SameSite'); }
  { const r = await anon.get('/'); T(/noindex/i.test((r.headers()['x-robots-tag'] || '') + (await r.text()).slice(0, 4000)), 'سایت آزمایشی noindex'); }
  { const r = await anon.get('/'); const h = r.headers(); T(/frame-ancestors 'self'/.test(h['content-security-policy'] || '') && /object-src 'none'/.test(h['content-security-policy'] || '') && /base-uri 'self'/.test(h['content-security-policy'] || ''), 'CSP پایه روی سایت عمومی'); T(/camera=\(\)/.test(h['permissions-policy'] || ''), 'Permissions-Policy'); T(/same-origin/.test(h['cross-origin-opener-policy'] || ''), 'COOP'); const a2 = await anon.get('/admin/login'); T(/frame-ancestors/.test(a2.headers()['content-security-policy'] || ''), 'CSP روی پنل'); }
  console.log('— ۴) ورود: نرخ محدود، پیام یکسان');
  { let last = 0, lastBody = ''; for (let i = 0; i < 12; i++) { const pg = await anon.get('/admin/login'); const tk = (/name="_csrf" value="([^"]+)"/.exec(await pg.text()) || [])[1] || ''; const r = await anon.post('/admin/login', { form: { _csrf: tk, username: 'admin', password: 'bad' + i } }); last = r.status(); lastBody = await r.text(); } T(/تلاش‌های ناموفق زیاد/.test(lastBody), 'پس از ۸ تلاش ناموفق قفل موقت فعال می‌شود (' + last + ')'); sql('delete from ario_rate_limits'); sql('delete from ario_login_attempts'); }
  const b = await chromium.launch(); const ctx = await b.newContext(); const a = await ctx.newPage();
  await a.goto(BASE + '/admin/login'); await a.fill('[name=username]', 'admin'); await a.fill('[name=password]', 'Adm1n-Secret-77'); await Promise.all([a.waitForNavigation(), a.click('button[type=submit], button.primary')]);
  const req = ctx.request;
  console.log('— ۴-ب) اتصال نشست به مرورگر');
  { const ck = (await ctx.cookies()).map(c => c.name + '=' + c.value).join('; '); const same = await request.newContext({ extraHTTPHeaders: { cookie: ck } }); const diff = await request.newContext({ extraHTTPHeaders: { cookie: ck, 'user-agent': 'Evil/1.0' } });
    const r1 = await same.get(BASE + '/admin/products', { maxRedirects: 0, headers: { 'user-agent': await a.evaluate(() => navigator.userAgent) } }); T(r1.status() === 200, 'همان مرورگر: نشست معتبر (' + r1.status() + ')');
    const r2 = await diff.get(BASE + '/admin/products', { maxRedirects: 0 }); T([301, 302, 303].includes(r2.status()), 'کوکی دزدیده‌شده با مرورگر دیگر پذیرفته نمی‌شود (' + r2.status() + ')'); }
  console.log('— ۵) CSRF: ارسال بدون توکن/با توکن غلط رد می‌شود');
  for (const p of ['/admin/design/global', '/admin/products/new', '/admin/pages/new', '/admin/authors/new', '/admin/blocks', '/admin/showcase', '/admin/settings', '/admin/prefs', '/admin/redirects']) {
    for (const f of [{ title: 'csrf-test', act: 'publish' }, { _csrf: 'wrong', title: 'csrf-test', act: 'publish' }]) { const r = await req.post(BASE + p, { form: f, maxRedirects: 0 }); const t = r.status() >= 300 && r.status() < 400 ? '' : await r.text(); T(!(r.status() === 302 && /\/admin\/(products|pages|authors)\/\d+/.test(r.headers().location || '')) && !/ذخیره شد|منتشر شد|ساخته شد/.test(t), 'POST ' + p + (f._csrf ? ' (توکن غلط)' : ' (بدون توکن)') + ' ← ' + r.status()); }
  }
  T(sql("select count(*) from ario_products where title='csrf-test'") === '0' && sql("select count(*) from ario_pages where title='csrf-test'") === '0' && sql("select count(*) from ario_authors where name='csrf-test'") === '0', 'هیچ رکوردی با درخواست بدون CSRF ساخته نشد');
  console.log('— ۶) XSS ذخیره‌شده در ویرایشگر سایت و فرم‌ها');
  const X = '"><img src=x onerror=window.__xss=1>', X2 = '<script>window.__xss=1</script>';
  const pg = sql("select id from ario_pages where template='page' order by id limit 1");
  await a.goto(BASE + '/admin/design/rec/page:' + pg + '?tab=banner'); await a.check('[name=b_enabled]'); await a.fill('[name=b_title]', X); await a.fill('[name=b_text]', X2); await a.fill('[name=b_cta_label]', X); await a.fill('[name=b_cta_url]', 'javascript:window.__xss=1');
  await Promise.all([a.waitForNavigation(), a.click('.savebar button[value=save]')]);
  T(!(await a.evaluate(() => window.__xss)), 'ویرایشگر: بدون اجرای اسکریپت پس از ذخیره'); T((await a.content()).includes('&quot;&gt;&lt;img') || (await a.content()).includes('&quot;&gt;&lt;img'.replace('&quot;', '&quot;')), 'مقدار در فرم escape شده است');
  T(!/javascript:/i.test(sql(`select data from ario_design_items where scope='record' and target='page:${pg}' and kind='banner' and state='draft'`)), 'نشانی javascript: پاک‌سازی شد (cta_url)');
  await a.goto(BASE + '/admin/design/rec/page:' + pg + '?tab=sections'); await a.selectOption('[name=new_type]', 'text'); await Promise.all([a.waitForNavigation(), a.click('button[value=add]')]);
  await a.fill('[name="s[0][title]"]', X); await a.fill('[name="s[0][html]"]', X2 + '<img src=x onerror=window.__xss=1><a href="javascript:window.__xss=1">x</a><b>ok</b>'); await Promise.all([a.waitForNavigation(), a.click('.savebar button[value=publish]')]);
    const pu = sql(`select path_raw from ario_permalinks where target_type='page' and target_id=${pg} and is_canonical=1 limit 1`);
  const pr = await a.goto(BASE + '/' + pu.replace(/^\/+/, '') + (pu.endsWith('/') ? '' : '/') + '?ario_preview=draft'); const html = await pr.text();
  T(!/<script>window\.__xss/i.test(html) && !/onerror=window/i.test(html) && !/href="javascript:/i.test(html), 'صفحهٔ عمومی: اسکریپت، onerror و javascript: در بخش متنی حذف شد');
  await a.goto(BASE + '/admin/design/rec/page:' + pg + '?tab=sections'); a.once('dialog', d => d.accept()); await Promise.all([a.waitForNavigation(), a.click('button[value="del:0"]')]); await a.click('.savebar button[value=publish]'); await a.waitForLoadState('networkidle');
  await a.goto(BASE + '/admin/design/rec/page:' + pg + '?tab=banner'); await a.uncheck('[name=b_enabled]'); await a.fill('[name=b_title]', ''); await a.fill('[name=b_text]', ''); await a.fill('[name=b_cta_label]', ''); await a.fill('[name=b_cta_url]', ''); await a.click('.savebar button[value=publish]'); await a.waitForLoadState('networkidle');
  for (const [u, f, v] of [['/admin/products/new', 'title', X], ['/admin/pages/new', 'title', X], ['/admin/authors/new', 'name', X]]) { await a.goto(BASE + u); await a.fill('[name=' + f + ']', v + Math.random().toString(36).slice(2, 6)); await a.click('.savebar button.primary'); await a.waitForLoadState('networkidle'); T(!(await a.evaluate(() => window.__xss)), u + ': ورودی HTML اجرا نشد'); }
  console.log('— ۷) تزریق SQL و پارامترهای فهرست');
  for (const q of ["' OR 1=1 -- ", "'; DROP TABLE ario_products; --", '%', '\\', "1' UNION SELECT password_hash,2,3 FROM ario_users --"]) { for (const p of ['/admin/products', '/admin/articles', '/admin/brands', '/admin/media']) { const r = await req.get(BASE + p + '?q=' + encodeURIComponent(q) + '&sort=' + encodeURIComponent(q) + '&dir=' + encodeURIComponent(q) + '&page=' + encodeURIComponent(q) + '&st=' + encodeURIComponent(q), { maxRedirects: 0 }); const t = await r.text(); T(r.status() < 500 && !/SQLSTATE|syntax error|Fatal error|Stack trace|\$2y\$/i.test(t), p + ' با ' + q.slice(0, 18) + ' ← ' + r.status()); } }
  T(+sql('select count(*) from ario_products') > 0, 'جدول محصولات سالم است');
  for (const p of ['/admin/products', '/admin/articles', '/admin/brands', '/admin/categories', '/admin/authors', '/admin/review', '/admin/media', '/admin/inquiries', '/admin/redirects', '/admin/feedback', '/admin/topics']) { const r = await req.get(BASE + p + '?q=' + encodeURIComponent('چسب لبه') + '&sort=title&dir=asc', { maxRedirects: 0 }); T(r.status() === 200 || r.status() === 404, 'جست‌وجوی عادی ' + p + ' ← ' + r.status()); }
  console.log('— ۸) تغییر مسیر باز و پیمایش مسیر');
  for (const back of ['https://evil.example/', '//evil.example/', '/\\evil.example', 'javascript:alert(1)']) { const r = await req.post(BASE + '/admin/prefs', { form: { _csrf: (await a.evaluate(() => (document.querySelector('[name=_csrf]') || {}).value)) || '', key: 'products', back }, maxRedirects: 0 }); const loc = r.headers().location || ''; T(!/evil\.example|^javascript:/i.test(loc), 'prefs back=' + back + ' ← ' + (loc || r.status())); }
  for (const p of ['/admin/design/tpl/..%2f..%2fetc', '/admin/design/rec/page:1%27', '/admin/media/..%2f..%2f_storage', '/admin/design/tpl/product%00']) { const r = await req.get(BASE + p, { maxRedirects: 0 }); const t = await r.text(); T(r.status() < 500 && !/root:|SQLSTATE|Stack trace/.test(t), p + ' ← ' + r.status()); }
  console.log('— ۹) آپلود: PHP/اجرایی رد می‌شود');
  { await a.goto(BASE + '/admin/media'); const fs = require('fs'); fs.writeFileSync('/tmp/shell.php.jpg', '<?php echo "PWN"; ?>'); fs.writeFileSync('/tmp/shell.php', '<?php echo "PWN"; ?>'); fs.writeFileSync('/tmp/x.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script></svg>');
    const before = +sql('select count(*) from ario_media'); await a.setInputFiles('[name="files[]"]', ['/tmp/shell.php.jpg', '/tmp/shell.php', '/tmp/x.svg']); await a.click('form.box button.btn, form button.btn.primary'); await a.waitForLoadState('networkidle');
    T(+sql('select count(*) from ario_media') === before, 'فایل‌های PHP/جعلی/SVG اسکریپت‌دار ذخیره نشد'); }
  { const r = await anon.get('/uploads/x.php'); T([403, 404].includes(r.status()), 'اجرای PHP در uploads ممنوع (' + r.status() + ')'); }
  console.log('— ۱۰) نقش‌ها: فروش و ویراستار');
  T(sql("select count(*) from ario_users where pass_hash not like '$2y$%'") === '0', 'گذرواژه‌ها همه bcrypt هستند (هیچ متن ساده)');
  T(sql("select count(*) from ario_users where pass_hash=''") === '0', 'هیچ کاربر بدون گذرواژه نیست');
  console.log('  (نقش‌های فروش/ویراستار و ۴۰۳ مسیرهای مدیر در e2e-admin3 بند ۷ آزموده می‌شود)');
  await b.close(); console.log(fails ? 'FAILURES: ' + fails : 'ALL OK'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error('CRASH', e); process.exit(2); });
