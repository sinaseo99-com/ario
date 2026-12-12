// تصویرهای بصری ۳۹۰/۷۶۸/۱۴۴۰: پنل، ویرایشگر سایت و سایت عمومی پیش/پس از تغییر
const { chromium } = require('playwright'); const fs = require('fs'); const cp = require('child_process');
const BASE = process.env.BASE || 'http://127.0.0.1:8082/sina', DB = process.env.DB || 'ario_clean', OUT = process.env.OUT || 'docs/admin/screenshots';
const sql = q => cp.execFileSync('mysql', ['--default-character-set=utf8mb4', DB, '-N', '-e', q], { encoding: 'utf8' }).trim();
fs.mkdirSync(OUT, { recursive: true });
(async () => {
  const b = await chromium.launch(); const W = [390, 768, 1440];
  const ctxs = {}; for (const w of W) { ctxs[w] = await b.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 1 }); }
  const login = async c => { const p = await c.newPage(); await p.goto(BASE + '/admin/login'); await p.fill('[name=username]', 'admin'); await p.fill('[name=password]', 'Adm1n-Secret-77'); await Promise.all([p.waitForURL('**/admin/**'), p.click('button.primary')]); return p; };
  const pages = {}; for (const w of W) pages[w] = await login(ctxs[w]);
  const shot = async (name, path, full = false) => { for (const w of W) { const p = pages[w]; await p.goto(BASE + path); await p.waitForTimeout(700); await p.screenshot({ path: `${OUT}/${name}-${w}.png`, fullPage: full }); } };
  const cat = sql("select public_path from ario_categories where public_path is not null order by id limit 1"); const catU = '/' + cat + '/';
  const catId = sql("select id from ario_categories where public_path is not null order by id limit 1");
  await shot('site-before-home', '/'); await shot('site-before-category', catU);
  await shot('panel-dashboard', '/admin/'); await shot('panel-article-new', '/admin/articles/new'); await shot('panel-pages', '/admin/pages'); await shot('panel-forms', '/admin/forms'); await shot('panel-users', '/admin/users');
  await shot('editor-global', '/admin/design/global'); await shot('editor-record-banner', '/admin/design/rec/category:' + catId + '?tab=banner');
  // تغییر: لوگوی سراسری + بنر اختصاصی دسته
  const p = pages[1440];
  await p.goto(BASE + '/admin/media'); await p.setInputFiles('[name="files[]"]', '/tmp/logo-green.png'); await Promise.all([p.waitForURL(/admin\/media\/\d+/), p.click('form.box button.btn')]);
  const lid = p.url().match(/media\/(\d+)/)[1];
  await p.goto(BASE + '/admin/design/global'); await p.evaluate(id => { document.querySelector('[name=s_logo_media]').value = id; }, lid); await p.fill('[name=s_logo_w]', '120'); await p.click('button[value=publish]'); await p.waitForLoadState('networkidle');
  await p.goto(BASE + '/admin/design/rec/category:' + catId + '?tab=banner'); await p.check('[name=b_enabled]'); await p.fill('[name=b_title]', 'بنر اختصاصی همین دسته'); await p.click('button[value=publish]'); await p.waitForLoadState('networkidle');
  await shot('site-after-home', '/'); await shot('site-after-category', catU);
  // بازگردانی
  await p.goto(BASE + '/admin/design/global'); await p.evaluate(() => { document.querySelector('[name=s_logo_media]').value = ''; }); await p.fill('[name=s_logo_w]', ''); await p.click('button[value=publish]'); await p.waitForLoadState('networkidle');
  await p.goto(BASE + '/admin/design/rec/category:' + catId + '?tab=banner'); await p.uncheck('[name=b_enabled]'); await p.click('button[value=publish]'); await p.waitForLoadState('networkidle');
  await b.close(); console.log('done');
})().catch(e => { console.log('CRASH', e.message); process.exit(1); });
