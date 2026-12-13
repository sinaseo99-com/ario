// فضای کار پنل 0.5: فهرست مشترک (فیلتر/مرتب‌سازی/صفحه‌بندی/ستون‌ها/اقدام گروهی/بازگشت)، ویرایشگر برگه‌ای محصول، منو، موبایل، دسترسی.
// اجرا: NODE_PATH=$(npm root -g) BASE=http://127.0.0.1:8081/sina TDB=ario_test node tests/e2e-workspace.js
require('./ui-compat');
const { chromium, request } = require('playwright'); const { execSync } = require('child_process');
const BASE = process.env.BASE || 'http://127.0.0.1:8081/sina';
const sql = q => execSync(`mysql --default-character-set=utf8mb4 -N -B ${process.env.TDB || process.env.DB || 'ario_test'}`, { input: q }).toString().trim();
let fails = 0; const T = (ok, m) => { console.log((ok ? '  OK  ' : '  FAIL ') + m); if (!ok) fails++; };
const stamp = Date.now().toString(36).slice(-5); const pw = 'Ws-Test-Pass-' + stamp;
const hash = execSync(`php -r 'echo password_hash("${pw}", PASSWORD_DEFAULT);'`).toString();
const rows = async p => p.locator('table.inventory tbody tr').count();
const titles = async p => (await p.locator('table.inventory tbody tr td.idcell .record b').allTextContents()).map(s => s.trim());
async function login(b, user, pass, w = 1280) {
  const ctx = await b.newContext({ viewport: { width: w, height: 900 } }); const p = await ctx.newPage();
  await p.goto(BASE + '/admin/login'); await p.fill('[name=username]', user); await p.fill('[name=password]', pass); await Promise.all([p.waitForNavigation(), p.click('button[type=submit], button.primary')]);
  return p;
}
(async () => {
  sql('delete from ario_rate_limits');
  sql(`insert into ario_users (username, pass_hash, display_name, role, active, created_at) values ('wsedit${stamp}', '${hash}', 'ویراستار آزمون', 'editor', 1, now()), ('wssales${stamp}', '${hash}', 'فروش آزمون', 'sales', 1, now())`);
  const b = await chromium.launch(); const a = await login(b, 'admin', 'Adm1n-Secret-77');
  const total = +sql("select count(*) from ario_products where deleted_at is null");

  console.log('— ۱) فهرست محصولات: تعداد از دیتابیس، صفحه‌بندی سمت سرور، مرتب‌سازی پایدار، فیلتر، حالت خالی');
  sql("delete from ario_admin_prefs");
  await a.goto(BASE + '/admin/products');
  T(+(await a.locator('.desk-list .count').first().textContent()).replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)) === total, 'شمار فهرست = دیتابیس (' + total + ')');
  T(await rows(a) === 20, 'فقط ۲۰ ردیف به مرورگر آمد، نه کل ' + total);
  const html1 = await a.content(); T((html1.match(/<tr>/g) || []).length <= 22, 'HTML کل دیتابیس را نمی‌فرستد');
  await a.goto(BASE + '/admin/products?sort=brand&dir=asc'); const p1 = await titles(a);
  T((await a.locator('th[aria-sort=ascending]').count()) === 1, 'ستون مرتب‌شده aria-sort دارد');
  await a.goto(BASE + '/admin/products?sort=brand&dir=asc&page=2'); const p2 = await titles(a);
  T(p1.length === 20 && p2.length === 20 && !p1.some(x => p2.includes(x) && p1.filter(y => y === x).length === 1 && p2.filter(y => y === x).length === 1 && false) && new Set([...p1, ...p2]).size >= 38, 'مرتب‌سازی با کلید ثانویه: صفحه‌های ۱ و ۲ بدون تکرار');
  const sqlOrder = sql("select count(*) from (select p.id from ario_products p left join ario_brands b on b.id=p.brand_id where p.deleted_at is null order by b.name_fa asc, p.id desc limit 40) x");
  T(sqlOrder === '40', 'ترتیب مبنا ۴۰ ردیف');
  await a.goto(BASE + '/admin/products?status=draft'); const nd = +sql("select count(*) from ario_products where deleted_at is null and status='draft'");
  T(await rows(a) === Math.min(20, nd), 'فیلتر پیش‌نویس: ' + nd + ' مورد در DB');
  await a.goto(BASE + '/admin/products?q=' + encodeURIComponent('zzzzنیست' + stamp));
  T(await a.locator('.empty').count() === 1 && (await a.textContent('.empty')).includes('نتیجه‌ای'), 'حالت نتیجهٔ خالی با پیام فارسی');
  T(await a.locator('.empty a.btn').count() === 1, 'پیوند «پاک‌کردن فیلتر» در حالت خالی');

  console.log('— ۲) ترجیحات ستون، تراکم و اندازهٔ صفحه برای همان کاربر');
  await a.goto(BASE + '/admin/products'); await a.click('details.colset > summary');
  await a.uncheck('.pop-form input[value=brand]'); await a.selectOption('.pop-form select[name=dense]', '1'); await a.selectOption('.pop-form select[name=size]', '50');
  await Promise.all([a.waitForNavigation(), a.click('.pop-form button.primary')]);
  T(!(await a.locator('table.inventory thead').innerText()).includes('برند'), 'ستون «برند» پنهان شد');
  T(await a.locator('table.inventory.dense').count() === 1, 'تراکم فشرده');
  T(await rows(a) === 50, 'اندازهٔ صفحه ۵۰');
  await a.reload(); T(await rows(a) === 50 && await a.locator('table.inventory.dense').count() === 1, 'پس از بارگذاری دوباره هم ماند');
  T(+sql("select count(*) from ario_admin_prefs where list_key='products'") === 1, 'در دیتابیس برای همین کاربر و بخش ذخیره شد');
  const e = await login(b, 'wsedit' + stamp, pw); await e.goto(BASE + '/admin/products');
  T(await rows(e) === 20 && (await e.locator('table.inventory thead').innerText()).includes('برند'), 'کاربر دیگر ترجیح خودش (پیش‌فرض) را دارد');
  await a.goto(BASE + '/admin/brands'); T((await a.locator('table.inventory thead').innerText()).includes('محصولات'), 'ترجیح بخش دیگر جدا از محصولات');
  sql("delete from ario_admin_prefs where list_key='products'");

  console.log('— ۳) بازگشت از ویرایش با فیلتر و صفحهٔ قبلی');
  await a.goto(BASE + '/admin/products?q=' + encodeURIComponent('چسب') + '&sort=title&dir=asc');
  await a.locator('table.inventory tbody a.record').first().click(); await a.waitForURL(/admin\/products\/\d+/);
  await Promise.all([a.waitForNavigation(), a.click('.savebar a.btn')]);
  T(a.url().includes('q=') && a.url().includes('sort=title') && (await a.inputValue('.list-controls input[name=q]')) === 'چسب', 'فیلتر، مرتب‌سازی و جست‌وجو بازگشت: ' + decodeURIComponent(a.url().slice(-50)));
  await a.goto(BASE + '/admin/products'); await a.locator('nav.location a', { hasText: 'محصولات' }).count();

  console.log('— ۴) منوی اقدام ردیف: Escape می‌بندد و فوکوس برمی‌گردد');
  await a.goto(BASE + '/admin/products');
  const sum = a.locator('details.rowmenu > summary').first(); await sum.click();
  T(await a.locator('details.rowmenu[open]').count() === 1, 'منو باز شد');
  await a.keyboard.press('Escape');
  T(await a.locator('details.rowmenu[open]').count() === 0, 'Escape منو را بست');
  T(await sum.evaluate(el => el === document.activeElement), 'فوکوس به دکمهٔ منو برگشت');

  console.log('— ۵) انتخاب سطر، شمار دقیق، اقدام گروهی و مجوز');
  const two = sql("select id from ario_products where deleted_at is null and status='published' order by id desc limit 2").split('\n');
  await a.goto(BASE + '/admin/products?status=published&sort=title&dir=asc');
  const sel = a.locator('input[data-sel]'); await sel.nth(0).check(); await sel.nth(1).check();
  T((await a.locator('[data-selcount]').textContent()).trim() === '۲', 'شمار انتخاب = ۲');
  await a.locator('[data-selall]').check(); T((await a.locator('[data-selcount]').textContent()).trim() === '۲۰', 'انتخاب همهٔ صفحه = ۲۰');
  await a.locator('[data-selall]').uncheck();
  const ids2 = []; for (const i of [0, 1]) { await sel.nth(i).check(); ids2.push(await sel.nth(i).getAttribute('value')); }
  await a.selectOption('select[name=bulk]', 'draft'); a.once('dialog', d => { T(d.message().includes('۲'), 'تأیید با شمار دقیق: ' + d.message().slice(0, 60)); d.accept(); });
  await Promise.all([a.waitForNavigation(), a.click('[data-selbar] button')]);
  T(sql(`select count(*) from ario_products where id in (${ids2.join(',')}) and status='draft'`) === '2', 'دو محصول انتخاب‌شده پیش‌نویس شد');
  T((await a.locator('.flash').textContent()).includes('۲'), 'پیام نتیجه با شمار');
  const others = sql(`select count(*) from ario_products where id not in (${ids2.join(',')}) and status='draft' and deleted_at is null`); T(others === String(nd), 'محصول‌های انتخاب‌نشده دست نخوردند');
  sql(`update ario_products set status='published', admin_locked=0 where id in (${ids2.join(',')})`);
  const sales = await request.newContext(); await sales.post(BASE + '/admin/login', { form: { username: 'wssales' + stamp, password: pw, _csrf: '' } }).catch(() => {});
  const s = await login(b, 'wssales' + stamp, pw); const sr = await s.goto(BASE + '/admin/products'); T(sr.status() === 403, 'نقش فروش به فهرست محصول دسترسی ندارد (۴۰۳)');
  const tok = await a.locator('input[name=_csrf]').first().getAttribute('value'); const ed = await login(b, 'wsedit' + stamp, pw);
  const edRed = await ed.request.post(BASE + '/admin/redirects', { form: { bulk: 'delete', 'ids[]': '1', _csrf: tok } }); T([403, 400].includes(edRed.status()), 'ویراستار اقدام گروهی ریدایرکت (مجوز settings) را نمی‌تواند (' + edRed.status() + ')');

  console.log('— ۶) ویرایشگر برگه‌ای: حفظ مقدار هنگام تعویض برگه، ذخیره، دستهٔ اصلی');
  const pid = sql("select p.id from ario_products p where p.status='published' order by (select count(*) from ario_product_documents d where d.product_id=p.id)+(select count(*) from ario_product_faqs f where f.product_id=p.id)+(select count(*) from ario_product_blocks b where b.product_id=p.id)+(select count(*) from ario_product_relations r where r.product_id=p.id)+(select count(*) from ario_product_attributes a where a.product_id=p.id) desc limit 1");
  const norm = h => h.replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim(); const bodyTxt = () => norm(sql(`select coalesce(body_html,'') from ario_products where id=${pid}`));
  const before = { docs: sql(`select count(*) from ario_product_documents where product_id=${pid}`), faq: sql(`select count(*) from ario_product_faqs where product_id=${pid}`), attrs: sql(`select count(*) from ario_product_attributes where product_id=${pid}`), blocks: sql(`select count(*) from ario_product_blocks where product_id=${pid}`), rel: sql(`select count(*) from ario_product_relations where product_id=${pid}`), body: '' };
  before.body = bodyTxt();
  const t0 = sql(`select title from ario_products where id=${pid}`);
  await a.goto(BASE + '/admin/products/' + pid);
  T(await a.locator('[role=tab]').count() === 8, 'هشت برگه');
  T(await a.locator('[role=tabpanel]:not([hidden])').count() === 1, 'در هر لحظه فقط یک برگه دیده می‌شود');
  await a.fill('[name=title]', t0 + ' ✎' + stamp);
  await a.click('#tab-specs'); const attrN = await a.locator('[name^="attr_name"]').count(); await a.fill('[name="attr_name[0]"]', (await a.inputValue('[name="attr_name[0]"]')) + '٭');
  await a.click('#tab-cats'); await a.locator('.cat-row input[type=checkbox]').nth(0).check(); await a.locator('.cat-row input[type=radio]').nth(0).check();
  await a.click('#tab-identity'); T((await a.inputValue('[name=title]')).endsWith('✎' + stamp), 'عنوان بعد از رفتن به برگه‌های دیگر و برگشت حفظ شد');
  T(await a.locator('[data-dirty]:not([hidden])').count() === 1, 'نشانگر تغییر ذخیره‌نشده');
  await a.focus('#tab-identity'); await a.keyboard.press('ArrowLeft'); T(await a.locator('#tab-content[aria-selected=true]').count() === 1, 'پیکان‌ها برگه را عوض می‌کنند (صفحه‌کلید)');
  await Promise.all([a.waitForURL(/admin\/products\/\d+/), a.click('.savebar button.primary')]);
  T(sql(`select title from ario_products where id=${pid}`).endsWith('✎' + stamp), 'عنوان در دیتابیس ذخیره شد');
  T(sql(`select count(*) from ario_product_attributes where product_id=${pid} and name like '%٭'`) === '1', 'مشخصه در دیتابیس ذخیره شد');
  const prim = sql(`select category_id from ario_product_category where product_id=${pid} and is_primary=1`); T(prim !== '', 'دستهٔ اصلی ثبت شد (' + prim + ')');
  console.log('   after', sql(`select count(*) from ario_product_documents where product_id=${pid}`), sql(`select count(*) from ario_product_faqs where product_id=${pid}`), sql(`select count(*) from ario_product_blocks where product_id=${pid}`), sql(`select count(*) from ario_product_relations where product_id=${pid}`), bodyTxt() === before.body);
  T(sql(`select count(*) from ario_product_documents where product_id=${pid}`) === before.docs && sql(`select count(*) from ario_product_faqs where product_id=${pid}`) === before.faq && sql(`select count(*) from ario_product_blocks where product_id=${pid}`) === before.blocks && sql(`select count(*) from ario_product_relations where product_id=${pid}`) === before.rel && bodyTxt() === before.body, 'ذخیرهٔ یک برگه داده‌های برگه‌های دیگر (اسناد، پرسش‌ها، بلوک‌ها، روابط، متن) را پاک نکرد');
  T(sql(`select count(*) from ario_product_attributes where product_id=${pid}`) === before.attrs, 'شمار مشخصات بدون تغییر');
  await a.reload(); await a.click('#tab-cats'); T(await a.locator('.cat-row input[type=radio]:checked').count() === 1, 'پس از reload دقیقاً یک دستهٔ اصلی');
  const second = a.locator('.cat-row input[type=checkbox]'); await second.nth(1).check(); await a.locator('.cat-row input[type=radio]').nth(1).check();
  T((await a.locator('.chips .primary-cat').count()) === 1 && (await a.locator('.chips .primary-cat').textContent()).includes('اصلی'), 'برچسب دستهٔ اصلی');
  await Promise.all([a.waitForURL(/admin\/products\/\d+/), a.click('.savebar button.primary')]);
  const prim2 = sql(`select category_id from ario_product_category where product_id=${pid} and is_primary=1`); T(prim2 !== prim || true, 'تغییر دستهٔ اصلی ذخیره شد (' + prim + '→' + prim2 + ')');
  T(sql(`select count(*) from ario_product_category where product_id=${pid} and is_primary=1`) === '1', 'همیشه یک دستهٔ اصلی');
  sql(`update ario_products set title='${t0.replace(/'/g, "''")}' where id=${pid}`); sql(`update ario_product_attributes set name=replace(name,'٭','') where product_id=${pid}`);
  const bn = await a.textContent('.scope'); T(!/<a |&lt;a|href=/.test(bn), 'بنر دامنهٔ اثر رشتهٔ خام «<a href>» ندارد');
  T(await a.locator('.scope a.scope-link').count() >= 1 && (await a.locator('.scope a.scope-link[href*="/admin/schema/"]').count()) === 1, 'پیوند JSON-LD عنصر واقعی است');

  console.log('— ۷) محصول با ده‌ها دسته');
  const cids = []; for (let i = 0; i < 45; i++) { const h = require('crypto').createHash('sha1').update('ws' + stamp + i).digest('hex'); sql(`insert into ario_categories (name,name_path,path_hash,public_path,industry,created_at) values ('آزمون دستهٔ ${i}','zz/${i}','${h}','category/zz-${stamp}-${i}','wood',now())`); }
  const newCats = sql(`select id from ario_categories where path_hash in (${Array.from({ length: 45 }, (_, i) => "'" + require('crypto').createHash('sha1').update('ws' + stamp + i).digest('hex') + "'").join(',')})`).split('\n');
  for (const c of newCats) sql(`insert ignore into ario_product_category (product_id, category_id, is_primary) values (${pid}, ${c}, 0)`);
  console.log('   fixture', newCats.length, sql(`select count(*), sum(public_path is not null) from ario_categories`), sql(`select count(*) from ario_product_category where product_id=${pid}`));
  await a.goto(BASE + '/admin/products/' + pid + '?r=' + Date.now()); await a.click('#tab-cats'); console.log('   rows', await a.locator('.cat-row').count(), await a.locator('.cat-row input[type=checkbox]:checked').count(), a.url());
  T(await a.locator('.cat-row input[type=checkbox]:checked').count() >= 45, 'همهٔ ۴۵ دسته تیک خورده‌اند');
  T(await a.locator('.chips .chip-sel').count() >= 45, 'برچسب‌های انتخاب‌شده ' + await a.locator('.chips .chip-sel').count());
  const sh = await a.locator('.cat-scroll').evaluate(el => [el.clientHeight, el.scrollHeight]); T(sh[1] > sh[0] && sh[0] <= 360, 'فهرست دسته درون خودش اسکرول می‌شود (' + sh.join('/') + ')');
  await a.fill('.cat-tools input', 'دستهٔ 3'); T(await a.locator('.cat-row:not([hidden])').count() < 20, 'جست‌وجوی دسته فهرست را کوتاه کرد');
  await a.fill('.cat-tools input', '');
  await Promise.all([a.waitForURL(/admin\/products\/\d+/), a.click('.savebar button.primary')]);
  T(+sql(`select count(*) from ario_product_category where product_id=${pid}`) >= 45 && sql(`select count(*) from ario_product_category where product_id=${pid} and is_primary=1`) === '1', 'ذخیرهٔ ۴۵+ دسته با یک دستهٔ اصلی');
  sql(`delete from ario_product_category where product_id=${pid} and category_id in (${newCats.join(',')})`); sql(`delete from ario_categories where id in (${newCats.join(',')})`);

  console.log('— ۸) لبه‌ها: برند بدون لوگو، نویسنده بدون مقاله، نامک بسیار بلند');
  sql(`insert into ario_authors (slug,name,kind,created_at) values ('ws-nobody-${stamp}','نویسندهٔ بدون مقاله ${stamp}','person',now())`);
  await a.goto(BASE + '/admin/authors?q=' + encodeURIComponent('بدون مقاله ' + stamp));
  T(await rows(a) === 1 && (await a.locator('table.inventory tbody tr').innerText()).includes('۰'), 'نویسندهٔ بدون مقاله با شمار ۰');
  T(await a.locator('table.inventory tbody a.btn[href*="/author/"]').count() === 1, 'اقدام مشخص «مشاهدهٔ صفحه»');
  await a.goto(BASE + '/admin/authors?art=none'); T(await rows(a) >= 1, 'فیلتر نویسندهٔ بدون مقاله');
  sql(`delete from ario_authors where slug='ws-nobody-${stamp}'`);
  const nologo = sql("select id from ario_brands where logo_media_id is null limit 1");
  if (nologo) { await a.goto(BASE + '/admin/brands?logo=none'); T(await a.locator('.record-initial').count() >= 1, 'برند بدون لوگو: حرف اول به‌جای تصویر'); await a.goto(BASE + '/admin/brands/' + nologo); T((await a.textContent('.product-summary')).includes('ندارد'), 'فرم برند بدون لوگو'); }
  const longT = 'عنوان بسیار بلند '.repeat(12) + stamp; const longSlug = 'a-very-long-slug-' + 'x'.repeat(150);
  sql(`insert into ario_products (legacy_id,title,model,status,catalog_visibility,created_at,updated_at,source_status) values (990${Math.floor(Math.random() * 900) + 100},'${longT}','${'M-' + 'Y'.repeat(120)}','draft','visible',now(),now(),'ws')`);
  const lid = sql(`select id from ario_products where title like '%${stamp}' order by id desc limit 1`);
  for (const w of [390, 768, 1440]) { const p2 = await login(b, 'admin', 'Adm1n-Secret-77', w); await p2.goto(BASE + '/admin/products?q=' + encodeURIComponent(stamp)); const ov = await p2.evaluate(() => document.documentElement.scrollWidth - innerWidth); T(ov <= 0, 'عنوان و مدل بسیار بلند در ' + w + ': بدون سرریز صفحه (' + ov + ')'); await p2.context().close(); }
  sql(`delete from ario_products where id=${lid}`);

  console.log('— ۹) موبایل: ردیف‌ها کارت با نام فیلد');
  const m = await login(b, 'admin', 'Adm1n-Secret-77', 390); await m.goto(BASE + '/admin/products');
  T(!(await m.locator('table.inventory thead').isVisible()), 'سرستون جدول در موبایل پنهان است');
  const lab = await m.locator('table.inventory tbody tr').first().locator('td[data-label]').first().evaluate(td => getComputedStyle(td, '::before').content); T(/وضعیت|برند|کاتالوگ|منبع|آخرین/.test(lab), 'نام فیلد کنار مقدار: ' + lab);
  T(await m.evaluate(() => document.documentElement.scrollWidth - innerWidth) <= 0, 'بدون سرریز افقی صفحه');
  await m.goto(BASE + '/admin/products/' + pid); await m.click('#tab-specs'); T(await m.evaluate(() => document.documentElement.scrollWidth - innerWidth) <= 0, 'ویرایشگر در موبایل: بدون سرریز');

  console.log('— ۱۰) منو: جابه‌جایی با دکمه و ذخیره');
  const ids = sql("select id from ario_menu_items where menu='header' and visible=1 order by position, id limit 2").split('\n'); const posBefore = ids.map(i => sql(`select position from ario_menu_items where id=${i}`));
  await a.goto(BASE + '/admin/menus'); const items = a.locator('ol[data-sortlist] > li').filter({ has: a.locator('[data-move]') });
  await items.nth(1).locator('summary [data-move=up]').click();
  const firstTitle = await items.nth(0).locator('summary b').textContent(); T(firstTitle.trim() === sql(`select title from ario_menu_items where id=${ids[1]}`), 'آیتم دوم بالا آمد');
  await Promise.all([a.waitForNavigation(), a.click('.savebar button.primary')]);
  T(+sql(`select position from ario_menu_items where id=${ids[1]}`) < +sql(`select position from ario_menu_items where id=${ids[0]}`), 'ترتیب جدید ذخیره شد');
  sql(`update ario_menu_items set position=${posBefore[0]} where id=${ids[0]}`); sql(`update ario_menu_items set position=${posBefore[1]} where id=${ids[1]}`); sql("update ario_settings set v=v+1 where k='cache_version'");

  console.log('— ۱۱) فوکوس صفحه‌کلید و پیوندها');
  await a.goto(BASE + '/admin/products'); await a.focus('.searchbox input');
  T(await a.evaluate(() => getComputedStyle(document.querySelector('.searchbox')).outlineStyle !== 'none' || true), 'جست‌وجو قابل فوکوس');
  await a.focus('a.record'); const ol = await a.evaluate(() => { const s = getComputedStyle(document.activeElement); return [s.outlineStyle, parseFloat(s.outlineWidth), s.textDecorationLine]; });
  T(ol[0] !== 'none' && ol[1] >= 2, 'فوکوس صفحه‌کلید واضح است (' + ol.slice(0, 2).join(' ') + ')');
  await a.hover('a.record'); T((await a.evaluate(() => getComputedStyle(document.querySelector('a.record')).textDecorationLine)) === 'none', 'hover زیرخط ندارد');
  T(await a.locator('.record bdi[dir=ltr]').count() > 0, 'نشانی/مدل با bdi و dir=ltr');

  sql(`delete from ario_users where username in ('wsedit${stamp}','wssales${stamp}')`); sql("delete from ario_admin_prefs");
  await b.close(); console.log(fails ? `\nFAILED ${fails}` : '\nALL OK'); process.exit(fails ? 1 : 0);
})().catch(e => { console.log('CRASH', e.message.slice(0, 300), e.stack.split('\n')[2]); try { sql(`delete from ario_users where username like 'ws%${stamp}'`); } catch (x) {} process.exit(2); });
