// عملیات: انتقال رسانه، بکاپ (۴ نسخه، شکست بی‌خطر)، بازیابی، انتقال به نصب تازه، به‌روزرسانی موفق/شکست/دست‌کاری.
const { chromium, request } = require('playwright'); const { execSync } = require('child_process'); const fs = require('fs'); const path = require('path');
const B1 = 'http://127.0.0.1:8081', B2 = 'http://127.0.0.1:8082', W1 = '/var/www/ario-test', W2 = '/var/www/ario-test2', ZIP = process.env.ZIP;
const sh = c => execSync(c, { stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();
const sql = (db, q) => execSync(`mysql --default-character-set=utf8mb4 -N -B ${db} -e ${JSON.stringify(q)}`).toString().trim();
let fails = 0; const log = (ok, m) => { console.log((ok ? 'PASS ' : 'FAIL ') + m); if (!ok) fails++; };
const login = async (b, base) => { const c = await b.newContext({ viewport: { width: 1280, height: 900 } }); const p = await c.newPage(); await p.goto(base + '/admin/login'); await p.fill('[name=username]', 'admin'); await p.fill('[name=password]', 'Adm1n-Secret-77'); await Promise.all([p.waitForURL('**/admin/'), p.click('button.primary')]); return [c, p]; };
(async () => {
  const b = await chromium.launch(); const [c1, p1] = await login(b, B1);
  // ── انتقال رسانه با فایل‌های مجاز داخل بسته
  sql('ario_test', "update ario_settings set v='127.0.0.1' where k='media_hosts'"); sql('ario_test', "insert into ario_settings (k,v) values ('media_hosts','127.0.0.1') on duplicate key update v='127.0.0.1'");
  sql('ario_test', "update ario_media set source_url='http://evil.test/x.jpg' where source_url like 'https://ario.co/%' and id % 2 = 0");
  const ids = sql('ario_test', "select id from ario_media where path is null and source_url like 'https://ario.co/%' order by id limit 4").split('\n');
  sql('ario_test', `update ario_media set source_url='http://127.0.0.1:8081/assets/media/credentials/069c753b9352.png' where id=${ids[0]}`);
  sql('ario_test', `update ario_media set source_url='http://127.0.0.1:8081/assets/media/credentials/069c753b9352.png?dup=1' where id=${ids[1]}`);
  sql('ario_test', `update ario_media set source_url='http://127.0.0.1:8081/assets/design.css.jpg' where id=${ids[2]}`);
  sql('ario_test', `update ario_media set source_url='http://127.0.0.1:8081/wp-content/uploads/2024/10/k945s.webp' where id=${ids[3]}`);   // 404 در سایت محلی
  fs.copyFileSync(W1 + '/assets/design.css', W1 + '/assets/design.css.jpg');
  const total = +sql('ario_test', "select count(*) from ario_media where path is null and source_url is not null");
  await p1.goto(B1 + '/admin/media-import'); await Promise.all([p1.waitForNavigation(), p1.click('button[value=start]')]); const runId = new URL(p1.url()).searchParams.get('run');
  const csrf = await p1.$eval('#m-go', e => e.dataset.csrf); let done = false, loops = 0, last = null;
  while (!done && loops++ < 300) { const r = await p1.context().request.post(B1 + '/admin/media-import', { form: { act: 'chunk', run: runId, _csrf: csrf } }); last = await r.json(); done = last.done; }
  const files = () => { try { return sh(`find ${W1}/wp-content/uploads -type f ! -name .htaccess ! -name index.html | wc -l`); } catch { return '0'; } };
  const sum = JSON.parse(sql('ario_test', `select summary from ario_import_runs where id=${runId}`));
  log(done && (sum.downloaded || 0) === 1 && (sum.duplicate || 0) === 1 && (sum.error || 0) === total - 2, `انتقال رسانه: ${JSON.stringify(sum)} از ${total}، فایل روی دیسک: ${files()}`);
  log(sql('ario_test', `select count(*) from ario_media where id in (${ids[0]},${ids[1]}) and path is not null and path = (select path from (select path from ario_media where id=${ids[0]}) t)`) === '2' && files() === '1', 'فایل تکراری (sha256) دوباره نوشته نشد: هر دو رسانه به یک فایل اشاره می‌کنند');
  const errMsgs = sql('ario_test', `select message from ario_import_rows where run_id=${runId} and action='error' and legacy_id in (${ids[2]},${ids[3]})`); log(/پسوند|مجاز|معتبر/.test(errMsgs) && errMsgs.includes('HTTP 404'), 'خطای هر فایل ثبت شد (پسوند/غیرتصویر و 404)');
  const resp = await request.newContext(); log((await resp.get(B1 + '/wp-content/uploads/imported/069c753b9352.png')).status() === 200, 'فایل منتقل‌شده از wp-content/uploads سرو می‌شود'); fs.writeFileSync(W1 + '/wp-content/uploads/evil.php', '<?php echo 1;'); log((await resp.get(B1 + '/wp-content/uploads/evil.php')).status() === 403, 'اجرای PHP در wp-content/uploads بسته است'); fs.unlinkSync(W1 + '/wp-content/uploads/evil.php');
  const before = files(); await p1.goto(B1 + '/admin/media-import'); await Promise.all([p1.waitForNavigation(), p1.click('button[value=start]')]); const run2 = new URL(p1.url()).searchParams.get('run'); done = false; loops = 0; while (!done && loops++ < 300) { const r = await p1.context().request.post(B1 + '/admin/media-import', { form: { act: 'chunk', run: run2, _csrf: csrf } }); done = (await r.json()).done; }
  log(files() === before && sql('ario_test', 'select count(*) from ario_media where path is not null and source_url is not null') === '2', 'اجرای مجدد: فایل یا رابطه تکراری نساخت');
  const csv = await (await p1.context().request.get(B1 + '/admin/media-import?export=1')).text(); log(csv.split('\n').length > 100, 'فهرست فایل‌های باقی‌مانده (CSV) قابل دریافت است');
  // ── بکاپ: ۶ بکاپ ← فقط ۴ سالم
  sql('ario_test', 'delete from ario_backups'); const bk = async () => { await p1.goto(B1 + '/admin/backups'); await Promise.all([p1.waitForNavigation(), p1.click('button[value=backup]')]); };
  for (let i = 0; i < 6; i++) await bk();
  const okN = sql('ario_test', "select count(*) from ario_backups where state='ok'"); const zips = sh(`ls ${W1}/_storage/backups/*.zip | wc -l`); log(okN === '4' && zips === '4', `بکاپ: ۶ بار ساخته شد، فقط ${okN} سالم نگه داشته شد (${zips} فایل)`);
  const sizeKB = Math.round(+sql('ario_test', "select size_bytes from ario_backups order by id desc limit 1") / 1024); console.log('  حجم یک بکاپ (DB + رسانه):', sizeKB, 'KB');
  // شکست کنترل‌شده نباید نسخه سالم را حذف کند
  sh(`php -r 'define("ARIO_ROOT","${W1}"); $f="${W1}/_storage/config.php"; $c=require $f; $c["debug"]=true; file_put_contents($f,"<?php return ".var_export($c,true).";");'`); sql('ario_test', "insert into ario_settings (k,v) values ('test_fail_backup','1') on duplicate key update v='1'");
  await p1.waitForTimeout(4000);   // OPcache پیکربندی را تا ۲ ثانیه کش می‌کند
  const okBefore = sql('ario_test', "select group_concat(id order by id) from ario_backups where state='ok'"); await bk();
  const failedN = sql('ario_test', "select count(*) from ario_backups where state='failed'"), okAfter = sql('ario_test', "select group_concat(id order by id) from ario_backups where state='ok'"), zipN = sh(`ls ${W1}/_storage/backups/*.zip | wc -l`);
  log(failedN === '1' && okAfter === okBefore && zipN === '4', `بکاپ ناموفق: ${failedN} ردیف failed؛ بکاپ‌های سالم ${okBefore} → ${okAfter}؛ فایل‌ها ${zipN} (دست‌نخورده)`);
  sql('ario_test', "update ario_settings set v='0' where k='test_fail_backup'");
  // ── بازیابی
  await p1.goto(B1 + '/admin/settings'); await p1.fill('[name=site_name]', 'نام اصلی'); await Promise.all([p1.waitForNavigation(), p1.click('button.primary')]); await bk(); const bid = sql('ario_test', "select id from ario_backups where state='ok' order by id desc limit 1");
  await p1.goto(B1 + '/admin/settings'); await p1.fill('[name=site_name]', 'نام تغییرکرده'); await Promise.all([p1.waitForNavigation(), p1.click('button.primary')]); const leadsBefore = sql('ario_test', 'select count(*) from ario_leads'); sql('ario_test', "delete from ario_leads");
  await p1.goto(B1 + '/admin/backups'); p1.once('dialog', d => d.accept()); await Promise.all([p1.waitForNavigation(), p1.click(`form:has(input[name=id][value="${bid}"]) button[value=restore]`)]);
  log(sql('ario_test', "select v from ario_settings where k='site_name'") === 'نام اصلی' && sql('ario_test', 'select count(*) from ario_leads') === leadsBefore, 'بازیابی: تنظیمات و لیدها به وضعیت بکاپ برگشت (' + (await p1.textContent('main')).slice(0, 90).replace(/\s+/g, ' ') + '…)');
  log(sql('ario_test', "select count(*) from ario_backups where kind='pre_restore' and state='ok'") >= '1' && sql('ario_test', 'select count(*) from ario_products') === '270', 'پیش از بازیابی بکاپ گرفته شد؛ ۲۷۰ محصول سالم است');
  // ── انتقال به نصب تازه با پیشوند متفاوت
  sh(`rm -rf ${W2} && mkdir -p ${W2} && unzip -q ${ZIP} -d ${W2} && chown -R www-data:www-data ${W2}`); sql('mysql', "drop database if exists ario_test2; create database ario_test2 character set utf8mb4 collate utf8mb4_unicode_ci; create user if not exists 'ario'@'localhost' identified by 'T3st-Pass-9x'; grant all on ario_test2.* to 'ario'@'localhost';");
  sh(`php /home/user/ario-cms/tools/dev-install.php ${W2} ario_test2 ario T3st-Pass-9x b_ && chown -R www-data:www-data ${W2} && chmod 640 ${W2}/_storage/config.php`); log(sql('ario_test2', 'select count(*) from b_products') === '1', 'سایت دوم تازه نصب شد (پیشوند b_، یک محصول نمونه)');
  const down = await p1.context().request.get(B1 + `/admin/backups/download/${bid}`); const zipBuf = await down.body(); fs.writeFileSync('/tmp/transfer.zip', zipBuf); log(down.status() === 200 && zipBuf.length > 10000, 'دانلود بکاپ از پنل: ' + Math.round(zipBuf.length / 1024) + 'KB');
  const [c2, p2] = await login(b, B2); await p2.goto(B2 + '/admin/backups'); await p2.setInputFiles('[name=bak]', '/tmp/transfer.zip'); await Promise.all([p2.waitForNavigation(), p2.click('button[value=upload_restore]')]);
  log(sql('ario_test2', 'select count(*) from b_products') === '270' && sql('ario_test2', 'select count(*) from b_articles') === '286', 'انتقال: ۲۷۰ محصول و ۲۸۶ مقاله روی نصب تازه با پیشوند متفاوت بازیابی شد');
  const r2 = await (await request.newContext()).get(B2 + '/product/'); log(r2.status() === 200 && (await r2.text()).includes('محصولات'), 'سایت دوم صفحه فهرست را سرو می‌کند'); const f2 = await (await request.newContext()).get(B2 + '/wood/'); log(f2.status() === 200, 'لندینگ چوب در سایت دوم کار می‌کند');
  await c2.close();
  // ── به‌روزرسانی
  const pkgDir = '/tmp/upd1'; sh(`rm -rf ${pkgDir} && mkdir -p ${pkgDir}/_app/migrations ${pkgDir}/_app/seed`);
  fs.writeFileSync(pkgDir + '/_app/seed/update-marker.txt', 'v0.1.1'); fs.writeFileSync(pkgDir + '/_app/migrations/006_update_test.sql', 'ALTER TABLE {p}settings ADD COLUMN upd_test INT NULL;\n');
  fs.writeFileSync(pkgDir + '/_app/bootstrap.php', fs.readFileSync(W1 + '/_app/bootstrap.php', 'utf8').replace(/ARIO_VERSION = '[^']+'/, "ARIO_VERSION = '0.1.1-test'"));
  sh(`php /home/user/ario-cms/tools/build-update.php ${pkgDir} 0.1.1-test /tmp/update-ok.zip`);
  const upd = async (file) => { await p1.goto(B1 + '/admin/backups'); await p1.setInputFiles('[name=pkg]', file); await Promise.all([p1.waitForNavigation(), p1.click('button[value=update]')]); return (await p1.textContent('main')).replace(/\s+/g, ' '); };
  let msg = await upd('/tmp/update-ok.zip'); log(msg.includes('انجام شد') && fs.existsSync(W1 + '/_app/seed/update-marker.txt') && sql('ario_test', "select count(*) from information_schema.columns where table_schema='ario_test' and table_name='ario_settings' and column_name='upd_test'") === '1' && fs.readFileSync(W1 + '/_app/bootstrap.php', 'utf8').includes('0.1.1-test'), 'ارتقای موفق: فایل‌ها، مهاجرت 006 و نسخه 0.1.1-test اعمال شد');
  log(sql('ario_test', "select count(*) from ario_backups where kind='pre_update' and state='ok'") === '1', 'پیش از ارتقا بکاپ گرفته شد');
  // شکست کنترل‌شده: مهاجرت خراب
  sh(`rm -rf /tmp/upd2 && mkdir -p /tmp/upd2/_app/migrations /tmp/upd2/_app/seed`); fs.writeFileSync('/tmp/upd2/_app/seed/update-marker.txt', 'v0.1.2-BROKEN'); fs.writeFileSync('/tmp/upd2/_app/migrations/007_broken.sql', 'ALTER TABLE {p}settings ADD COLUMN ok_col INT NULL;\nALTER TABLE {p}no_such_table ADD COLUMN x INT;\n');
  fs.writeFileSync('/tmp/upd2/_app/bootstrap.php', fs.readFileSync(W1 + '/_app/bootstrap.php', 'utf8').replace(/ARIO_VERSION = '[^']+'/, "ARIO_VERSION = '0.1.2-test'")); sh('php /home/user/ario-cms/tools/build-update.php /tmp/upd2 0.1.2-test /tmp/update-bad.zip');
  const leadsPre = sql('ario_test', 'select count(*) from ario_settings'); msg = await upd('/tmp/update-bad.zip');
  log(msg.includes('برگشت داده شد') && fs.readFileSync(W1 + '/_app/seed/update-marker.txt', 'utf8') === 'v0.1.1' && fs.readFileSync(W1 + '/_app/bootstrap.php', 'utf8').includes('0.1.1-test') && sql('ario_test', "select count(*) from information_schema.columns where table_schema='ario_test' and table_name='ario_settings' and column_name='ok_col'") === '0' && sql('ario_test', 'select count(*) from ario_products') === '270', 'ارتقای خراب: خطا → فایل‌ها و دیتابیس به نسخه قبلی برگشت (' + msg.slice(0, 120) + ')');
  const home = await (await request.newContext()).get(B1 + '/'); log(home.status() === 200, 'سایت پس از شکست ارتقا هنوز کار می‌کند');
  // دست‌کاری و بدون امضا و نسخه تکراری
  sh('ARIO_TAMPER=1 php /home/user/ario-cms/tools/build-update.php /tmp/upd1 0.1.5-test /tmp/update-tamper.zip'); msg = await upd('/tmp/update-tamper.zip'); log(msg.includes('خلاصه فایل'), 'بسته دست‌کاری‌شده (امضا معتبر، فایل تغییرکرده) رد شد: ' + msg.slice(0, 90));
  sh('ARIO_NOSIG=1 php /home/user/ario-cms/tools/build-update.php /tmp/upd1 0.1.6-test /tmp/update-nosig.zip'); msg = await upd('/tmp/update-nosig.zip'); log(msg.includes('امضا'), 'بسته بدون امضا رد شد');
  msg = await upd('/tmp/update-ok.zip'); log(msg.includes('جدیدتر'), 'نسخه تکراری رد شد');
  await b.close(); console.log(fails ? `\n${fails} FAIL` : '\nهمه PASS'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error('CRASH', e); process.exit(2); });
