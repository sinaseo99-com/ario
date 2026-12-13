// فضای کار پنل 0.5 — بخش دوم: فرم‌ساز، تنظیمات، بازبینی، رسانه، ورود داده (جادوگر)، مهاجرت، پیشخوان، ورودی‌ها، کاتالوگ.
// اجرا: NODE_PATH=$(npm root -g) BASE=... TDB=ario_test node tests/e2e-workspace2.js
require('./ui-compat');
const { chromium } = require('playwright'); const { execSync } = require('child_process'); const fs = require('fs'); const os = require('os'); const path = require('path');
const BASE = process.env.BASE || 'http://127.0.0.1:8081/sina';
const sql = q => execSync(`mysql --default-character-set=utf8mb4 -N -B ${process.env.TDB || process.env.DB || 'ario_test'}`, { input: q }).toString().trim();
let fails = 0; const T = (ok, m) => { console.log((ok ? '  OK  ' : '  FAIL ') + m); if (!ok) fails++; };
const stamp = Date.now().toString(36).slice(-5);
(async () => {
  sql('delete from ario_rate_limits');
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1280, height: 900 } }); const a = await ctx.newPage(); const errs = []; a.on('pageerror', e => errs.push(String(e).slice(0, 100)));
  await a.goto(BASE + '/admin/login'); await a.fill('[name=username]', 'admin'); await a.fill('[name=password]', 'Adm1n-Secret-77'); await Promise.all([a.waitForNavigation(), a.click('button[type=submit], button.primary')]);

  console.log('— ۱) فرم‌ساز: افزودن، جابه‌جایی، الزامی، غیرفعال، حذف');
  const before = +sql("select count(*) from ario_form_fields where form_key='product'");
  const sec = a.locator('section.box', { hasText: 'استعلام محصول' }).first();
  await a.goto(BASE + '/admin/forms');
  for (const lab of ['ف۱ ' + stamp, 'ف۲ ' + stamp]) { const s1 = a.locator('section.box').first(); await s1.locator('input[name=label]').fill(lab); await Promise.all([a.waitForNavigation(), s1.locator('button[value=add]').click()]); }
  T(+sql("select count(*) from ario_form_fields where form_key='product'") === before + 2, 'دو فیلد افزوده شد');
  const rowsSel = a.locator('section.box').first().locator('.field-row'); T(await rowsSel.count() === before + 2, 'فیلدها به‌صورت ردیف با شماره نمایش داده می‌شوند');
  const lastRow = rowsSel.last(); const lastLabel = (await lastRow.locator('.fr-main b').textContent()).trim();
  await Promise.all([a.waitForNavigation(), lastRow.locator('button[value^="up:"]').click()]);
  const order = sql("select label from ario_form_fields where form_key='product' order by position,id").split('\n'); T(order[order.length - 2] === lastLabel, 'ردیف آخر با دکمهٔ بالا یک جا بالا رفت');
  const row2 = a.locator('section.box').first().locator('.field-row', { hasText: 'ف۱ ' + stamp });
  await Promise.all([a.waitForNavigation(), row2.locator('button[value^="req:"]').click()]); T(sql(`select required from ario_form_fields where label='ف۱ ${stamp}'`) === '1', 'الزامی شد');
  await Promise.all([a.waitForNavigation(), a.locator('section.box').first().locator('.field-row', { hasText: 'ف۱ ' + stamp }).locator('button[value^="toggle:"]').click()]); T(sql(`select enabled from ario_form_fields where label='ف۱ ${stamp}'`) === '0', 'غیرفعال شد');
  for (const lab of ['ف۱ ' + stamp, 'ف۲ ' + stamp]) { a.once('dialog', d => d.accept()); await Promise.all([a.waitForNavigation(), a.locator('section.box').first().locator('.field-row', { hasText: lab }).locator('button[value^="del:"]').click()]); }
  T(+sql("select count(*) from ario_form_fields where form_key='product'") === before, 'هر دو حذف شد (با تأیید)');

  console.log('— ۲) تنظیمات: ذخیرهٔ گروه‌بندی‌شده و ماندگاری');
  const old = sql("select v from ario_settings where k='site_name'"), oldAddr = sql("select v from ario_settings where k='address'");
  await a.goto(BASE + '/admin/settings'); T(await a.locator('form.editor section.box').count() >= 4, 'تنظیمات در بخش‌های موضوعی است');
  await a.fill('[name=site_name]', old + ' ✓' + stamp); await Promise.all([a.waitForNavigation(), a.click('.savebar button.primary')]);
  T(sql("select v from ario_settings where k='site_name'") === old + ' ✓' + stamp && sql("select v from ario_settings where k='address'") === oldAddr, 'نام سایت ذخیره شد و فیلد دیگر دست نخورد');
  sql(`update ario_settings set v='${old.replace(/'/g, "''")}' where k='site_name'`);

  console.log('— ۳) بازبینی: فهرست مشترک و اقدام گروهی');
  await a.goto(BASE + '/admin/review?state=0'); const open0 = +sql('select count(*) from ario_review_flags where resolved=0');
  T(await a.locator('table.inventory tbody tr').count() === Math.min(open0, 20), 'ردیف‌های باز (' + open0 + ') با صفحه‌بندی');
  const ids = []; const sel = a.locator('input[data-sel]'); for (const i of [0, 1]) { await sel.nth(i).check(); ids.push(await sel.nth(i).getAttribute('value')); }
  await a.selectOption('select[name=bulk]', 'resolve'); a.once('dialog', d => d.accept()); await Promise.all([a.waitForNavigation(), a.click('[data-selbar] button')]);
  T(sql(`select count(*) from ario_review_flags where id in (${ids.join(',')}) and resolved=1`) === '2' && +sql('select count(*) from ario_review_flags where resolved=0') === open0 - 2, 'دقیقاً دو مورد رفع شد');
  sql(`update ario_review_flags set resolved=0 where id in (${ids.join(',')})`);

  console.log('— ۴) رسانه: فیلتر «بدون متن جایگزین»، شمار، حالت خالی');
  await a.goto(BASE + '/admin/media?alt=none'); const noAlt = +sql("select count(*) from ario_media where path is not null and (alt is null or alt='')");
  T(await a.locator('.mcard').count() === Math.min(48, noAlt), 'کارت‌های بدون alt = ' + Math.min(48, noAlt) + ' (در DB ' + noAlt + ')');
  await a.goto(BASE + '/admin/media?q=' + encodeURIComponent('zzz-نیست-' + stamp)); T(await a.locator('.empty').count() === 1, 'حالت خالی');

  console.log('— ۵) ورود داده: مراحل، پیش‌نمایش نگاشت ستون، خطای ستون الزامی، تأیید پیش از واقعی');
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'ws2-')); const csv = path.join(dir, 'tiny.csv'); const lid = '98' + Math.floor(Math.random() * 90000 + 10000);
  fs.writeFileSync(csv, `﻿شناسه,نوع,نام,منتشر شده,ستون ناشناخته\n${lid},simple,محصول آزمایشی ورود ${stamp},0,x\n`);
  await a.goto(BASE + '/admin/import'); await a.selectOption('[name=kind]', 'wc_products'); await a.setInputFiles('input[name=csv]', csv); await a.selectOption('[name=mode]', 'dry');
  await Promise.all([a.waitForNavigation(), a.click('button.primary')]);
  T(await a.locator('ol.steps li[aria-current=step]').count() === 1, 'نشانگر مراحل');
  const prev = await a.locator('section.box', { hasText: 'نقشهٔ ستون‌ها' }).first().innerText();
  T(prev.includes('عنوان محصول (الزامی)') && prev.includes('نادیده گرفته می‌شود'), 'نگاشت ستون‌ها: شناخته‌شده و نادیده');
  T((await a.locator('#run-go').textContent()).includes('شروع'), 'دکمهٔ شروع اجرا (آزمایشی)');
  const runId = a.url().split('/').pop();
  await a.click('#run-go'); await a.waitForFunction(() => /کامل شد/.test(document.getElementById('run-state')?.textContent || '') || location.reload() && false, null, { timeout: 60000 }).catch(() => {}); await a.reload();
  T(sql(`select state from ario_import_runs where id=${runId}`) === 'done', 'اجرای آزمایشی کامل شد'); T(+sql(`select count(*) from ario_products where legacy_id=${lid}`) === 0, 'اجرای آزمایشی چیزی ننوشت');
  T(await a.locator('form.promote').count() === 1, 'پس از آزمایشی، فرم «اجرای واقعی با همین فایل» با تأیید');
  await a.check('form.promote input[name=confirm]'); await Promise.all([a.waitForNavigation(), a.click('form.promote button')]);
  const realId = a.url().split('/').pop(); T(sql(`select mode from ario_import_runs where id=${realId}`) === 'real', 'اجرای واقعی ساخته شد (' + realId + ')');
  T(await a.locator('#run-go').isDisabled(), 'دکمهٔ شروع تا تأیید غیرفعال است'); await a.check('[data-gate]'); T(!(await a.locator('#run-go').isDisabled()), 'پس از تأیید فعال شد');
  T(+sql(`select count(*) from ario_products where legacy_id=${lid}`) === 0, 'تا زمان شروع، چیزی در دیتابیس نیست');
  const bad = path.join(dir, 'bad.csv'); fs.writeFileSync(bad, 'a,b\n1,2\n'); await a.goto(BASE + '/admin/import'); await a.setInputFiles('input[name=csv]', bad); await Promise.all([a.waitForNavigation(), a.click('button.primary')]);
  T((await a.locator('.flash.err').first().innerText()).includes('ستون الزامی'), 'فایل بدون ستون الزامی: هشت فارسی');
  sql(`delete from ario_import_rows where run_id in (select id from ario_import_runs where file_name in ('tiny.csv','bad.csv'))`); sql("delete from ario_import_runs where file_name in ('tiny.csv','bad.csv')");
  execSync(`rm -f ${process.env.DOCROOT || '/var/www/ario-test/sina'}/_storage/imports/run-${runId}.* ${process.env.DOCROOT || '/var/www/ario-test/sina'}/_storage/imports/run-${realId}.*`);


  console.log('— ۷) نگاشت دستی ستون‌ها در ورود داده');
  const dir2 = fs.mkdtempSync(path.join(os.tmpdir(), 'ws3-')); const csv2 = path.join(dir2, 'custom.csv'); const lid2 = '97' + Math.floor(Math.random() * 90000 + 10000);
  fs.writeFileSync(csv2, `﻿کد,عنوان کالا,توضیح\n${lid2},کالای نگاشت‌شده ${stamp},x\n`);
  await a.goto(BASE + '/admin/import'); await a.selectOption('[name=kind]', 'wc_products'); await a.setInputFiles('input[name=csv]', csv2); await a.selectOption('[name=mode]', 'dry'); await Promise.all([a.waitForNavigation(), a.click('button.primary')]);
  const rid2 = a.url().split('/').pop(); T((await a.locator('.flash.err').first().innerText()).includes('ستون الزامی'), 'پیش از نگاشت: هشدار ستون الزامی');
  await a.selectOption('select[name="map[0]"]', 'شناسه'); await a.selectOption('select[name="map[1]"]', 'نام'); await a.selectOption('select[name="map[2]"]', 'Custom URI');
  await Promise.all([a.waitForNavigation(), a.click('form input[value=map] ~ p button, form button:has-text("ذخیرهٔ نگاشت")')]);
  T(await a.locator('.flash.err').count() === 0, 'پس از نگاشت: هشدار برطرف شد'); T(fs.existsSync(`${process.env.DOCROOT || '/var/www/ario-test/sina'}/_storage/imports/run-${rid2}.map.json`), 'نگاشت ذخیره شد');
  await a.click('#run-go'); await a.waitForTimeout(2500); await a.reload();
  T(sql(`select count(*) from ario_import_rows where run_id=${rid2} and action='error'`) === '0' && +sql(`select count(*) from ario_import_rows where run_id=${rid2}`) === 1, 'اجرای آزمایشی با نگاشت دستی بدون خطا روی ۱ ردیف');
  await a.selectOption('select[name="map[0]"]', 'شناسه').catch(() => {});
  await a.goto(BASE + '/admin/import/' + rid2); T(await a.locator('select[name="map[0]"]').count() === 0, 'پس از شروع اجرا نگاشت دیگر قابل تغییر نیست');
  sql(`delete from ario_import_rows where run_id=${rid2}`); sql(`delete from ario_import_runs where id=${rid2}`);

  console.log('— ۸) واگرد اقدام گروهی و راه بازگشت');
  await a.goto(BASE + '/admin/products?status=published&sort=title&dir=asc'); const s2 = a.locator('input[data-sel]'); const pids = []; for (const i of [0, 1]) { await s2.nth(i).check(); pids.push(await s2.nth(i).getAttribute('value')); }
  await a.selectOption('select[name=bulk]', 'draft'); a.once('dialog', d => d.accept()); await Promise.all([a.waitForNavigation(), a.click('[data-selbar] button')]);
  T(sql(`select count(*) from ario_products where id in (${pids.join(',')}) and status='draft'`) === '2', 'اقدام گروهی: دو محصول پیش‌نویس شد'); T(await a.locator('.undo-bar').count() === 1, 'نوار «واگرد» نمایش داده شد');
  await Promise.all([a.waitForNavigation(), a.click('.undo-bar button')]);
  T(sql(`select count(*) from ario_products where id in (${pids.join(',')}) and status='published'`) === '2', 'واگرد: هر دو محصول به حالت قبل برگشتند'); T(await a.locator('.undo-bar').count() === 0, 'پس از واگرد نوار حذف شد');
  sql("insert into ario_redirects (from_hash,from_path,to_path,code,enabled,hits,created_at) values (sha1('/ws-undo-" + stamp + "'),'/ws-undo-" + stamp + "','/',301,1,0,now())");
  const rdid = sql(`select id from ario_redirects where from_path='/ws-undo-${stamp}'`); await a.goto(BASE + '/admin/redirects?q=' + stamp);
  await a.locator('input[data-sel]').first().check(); await a.selectOption('select[name=bulk]', 'delete'); a.once('dialog', d => d.accept()); await Promise.all([a.waitForNavigation(), a.click('[data-selbar] button')]);
  T(sql(`select count(*) from ario_redirects where id=${rdid}`) === '0', 'ریدایرکت حذف شد'); await Promise.all([a.waitForNavigation(), a.click('.undo-bar button')]);
  T(sql(`select count(*) from ario_redirects where id=${rdid} and to_path='/'`) === '1', 'واگرد: ریدایرکت با همان مقدار برگشت'); sql(`delete from ario_redirects where id=${rdid}`);

  console.log('— ۶) مهاجرت، پیشخوان، ورودی‌ها، کاتالوگ، بکاپ');
  await a.goto(BASE + '/admin/migration'); T(await a.locator('#mg-steps.inventory').count() === 1 && (await a.locator('.mg-go.btn').count()) >= 1, 'مراحل مهاجرت: جدول و دکمه‌های استاندارد');
  await a.goto(BASE + '/admin'); T(await a.locator('table.inventory').count() >= 1 && (await a.textContent('body')).includes('آخرین بکاپ'), 'پیشخوان: جدول درخواست‌ها و وضعیت بکاپ');
  await a.goto(BASE + '/admin/landings'); T(await a.locator('table.inventory a.record').count() >= 1, 'ورودی‌ها: هویت + نشان وضعیت');
  await a.goto(BASE + '/admin/catalog-docs'); T(await a.locator('table.inventory').count() === 1 && await a.locator('.actions a.primary, .title a.primary').count() >= 1, 'کاتالوگ: جدول و اقدام اصلی');
  for (const w of [390]) { const m = await b.newContext({ viewport: { width: w, height: 844 }, isMobile: true }); const p = await m.newPage(); await p.goto(BASE + '/admin/login'); await p.fill('[name=username]', 'admin'); await p.fill('[name=password]', 'Adm1n-Secret-77'); await Promise.all([p.waitForNavigation(), p.click('button[type=submit], button.primary')]);
    for (const u of ['forms', 'settings', 'review', 'media', 'import', 'migration', 'landings', 'catalog-docs']) { await p.goto(BASE + '/admin/' + u); const ov = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth); T(ov <= 0, 'موبایل ' + u + ': بدون سرریز (' + ov + ')'); } }
  T(errs.length === 0, 'بدون خطای JS' + (errs.length ? ': ' + errs[0] : ''));
  await b.close(); console.log(fails ? `\nFAILED ${fails}` : '\nALL OK'); process.exit(fails ? 1 : 0);
})().catch(e => { console.log('CRASH', e.message.slice(0, 400)); process.exit(2); });
