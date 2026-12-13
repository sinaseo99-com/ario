// انتخاب با کلیک در پیش‌نمایش ویرایشگر: کلیک ← فهرست ساختار ← کنترل ← ذخیره/انتشار ← صفحهٔ عمومی
const { chromium } = require('playwright'); const cp = require('child_process');
const BASE = process.env.BASE || 'http://127.0.0.1:8081/sina', DB = process.env.DB || 'ario_test';
const sql = q => cp.execFileSync('mysql', ['--default-character-set=utf8mb4', DB, '-N', '-e', q], { encoding: 'utf8' }).trim();
let bad = 0; const T = (ok, m) => { console.log((ok ? '  OK  ' : '  FAIL ') + m); if (!ok) bad++; };
(async () => {
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 } }); const a = await ctx.newPage(); const st = 'pk' + Date.now().toString(36);
  await a.goto(BASE + '/admin/login'); await a.fill('[name=username]', 'admin'); await a.fill('[name=password]', process.env.ADMIN_PASS || 'Adm1n-Secret-77'); await Promise.all([a.waitForURL('**/admin/**'), a.click('button.primary')]);
  // برگهٔ آزمون با دو بخش
  await a.goto(BASE + '/admin/pages/new'); await a.fill('[name=title]', 'برگه انتخاب ' + st); await a.fill('[name=slug]', st); await Promise.all([a.waitForURL(/admin\/pages\/\d+/), a.click('form.editor .savebar button.primary')]);
  const pid = a.url().match(/pages\/(\d+)/)[1];
  await a.selectOption('[name=status]', 'published'); await Promise.all([a.waitForLoadState('networkidle'), a.click('#page-form button.primary')]);
  const ed = BASE + '/admin/design/rec/page:' + pid;
  await a.goto(ed + '?tab=sections');
  for (const t of ['بخش یک ' + st, 'بخش دو ' + st]) { await a.selectOption('[name=new_type]', 'text'); await Promise.all([a.waitForNavigation(), a.click('button[value=add]')]); const n = await a.locator('input[name$="[title]"]').count(); await a.locator('input[name$="[title]"]').nth(n - 1).fill(t); await Promise.all([a.waitForNavigation(), a.click('button[value=save]')]); }
  await Promise.all([a.waitForNavigation(), a.click('button[value=publish]')]);
  await a.goto(ed + '?tab=sections'); const fr = a.frameLocator('[data-preview]'); await fr.locator('[data-design=section]').first().waitFor();
  T(await a.locator('.outline button[data-pick]').count() >= 5, 'فهرست ساختار دارد');
  // ۱) کلیک روی بخش دوم در پیش‌نمایش ← همان بخش انتخاب و فیلدش فوکوس
  await fr.locator('[data-design=section]').nth(1).click();
  await a.waitForFunction(() => document.querySelector('.picked'));
  T((await a.locator('.picked input[name$="[title]"]').inputValue()).includes('بخش دو'), 'کلیک روی بخش دوم، همان بخش را در فرم باز کرد');
  T((await a.locator('#pick-notice').textContent()).includes('همین مورد'), 'دامنهٔ اثر «همین مورد» نشان داده شد');
  T(await a.locator('.outline button[aria-current]').count() === 1, 'مورد فهرست ساختار انتخاب شد');
  // ویرایش، ذخیره پیش‌نویس، انتشار، صفحهٔ عمومی
  await a.locator('.picked input[name$="[title]"]').fill('بخش دو ویرایش شد ' + st);
  await Promise.all([a.waitForNavigation(), a.click('button[value=publish]')]);
  const pub = await (await ctx.browser().newContext()).newPage(); await pub.goto(BASE + '/' + st + '/'); const html = await pub.content();
  T(html.includes('بخش دو ویرایش شد ' + st), 'تغییر در صفحهٔ عمومی دیده شد');
  // ۲) کلیک روی هدر ← سراسری
  await a.goto(ed + '?tab=sections'); await fr.locator('header').first().waitFor(); await fr.locator('header .logo').first().click();
  await a.waitForFunction(() => /سراسری/.test((document.getElementById('pick-notice') || {}).textContent || ''), null, { timeout: 15000 });
  await a.waitForURL(/design\/global/, { timeout: 15000 }).catch(() => {});
  T(/design\/global/.test(a.url()), 'کلیک روی هدر به ویرایشگر سراسری رفت: ' + a.url().replace(BASE, ''));
  T((await a.locator('#pick-notice').textContent()).includes('سراسری') || /global/.test(a.url()), 'دامنهٔ سراسری نشان داده شد');
  // ۳) کلیک روی بنر سراسری/مورد: ابتدا بنر مورد را فعال کن
  await a.goto(ed + '?tab=banner'); await a.check('[name=b_enabled]'); await a.fill('[name=b_title]', 'بنر انتخاب ' + st); await Promise.all([a.waitForNavigation(), a.click('button[value=publish]')]);
  await a.goto(ed + '?tab=sections'); await fr.locator('aside[data-design=record]').waitFor(); await fr.locator('aside[data-design=record]').click();
  await a.waitForURL(/tab=banner/, { timeout: 15000 }).catch(() => {});
  T(/tab=banner/.test(a.url()), 'کلیک روی بنر مورد، تب بنر را باز کرد');
  // ۴) کلیک روی فوتر
  await a.goto(ed + '?tab=sections'); await fr.locator('footer').first().waitFor(); await fr.locator('footer').first().click();
  await a.waitForFunction(() => /تنظیمات/.test(document.getElementById('pick-notice').textContent), null, { timeout: 15000 }).catch(() => {});
  T((await a.locator('#pick-notice').textContent()).includes('فوتر') && (await a.locator('#pick-notice').textContent()).includes('سراسری'), 'کلیک روی فوتر: دامنهٔ سراسری و راهنما');
  // ۵) کلیک روی کارت محصول (قالب فهرست) ← رکورد محصول
  const tp = BASE + '/admin/design/tpl/category'; await a.goto(tp + '?tab=banner'); const card = fr.locator('article.unit').first(); await card.waitFor({ timeout: 15000 }).catch(() => {});
  if (await card.count()) { await card.click(); await a.waitForSelector('#pick-notice a', { timeout: 15000 }).catch(() => {}); T((await a.locator('#pick-notice a').count()) > 0, 'کلیک روی کارت: پیوند ویرایش رکورد'); } else T(false, 'کارت در پیش‌نمایش نبود');
  // ۶) ویراستار: بنر سراسری ← پیام فقط مدیر، بدون ناوبری
  console.log(bad ? 'FAILED ' + bad : 'ALL OK'); await b.close(); process.exit(bad ? 1 : 0);
})().catch(e => { console.log('CRASH', e.message.split('\n')[0]); process.exit(1); });
