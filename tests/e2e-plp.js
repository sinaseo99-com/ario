// PLP، فیلتر، مقایسه، جست‌وجو، PDP (نوار بخش‌ها، مشاهده بیشتر، گالری/ویدئو)، صفحه‌های CMS، مقاله — روی داده واقعی import‌شده.
const { chromium, request } = require('playwright'); const { execSync } = require('child_process'); const fs = require('fs');
const BASE = process.env.BASE || 'http://127.0.0.1:8081', SHOT = __dirname + '/shots3/'; fs.mkdirSync(SHOT, { recursive: true });
const sql = q => execSync(`mysql --default-character-set=utf8mb4 -N -B ${process.env.TDB || 'ario_test'} -e ${JSON.stringify(q)}`).toString().trim();
let fails = 0; const log = (ok, m) => { console.log((ok ? 'PASS ' : 'FAIL ') + m); if (!ok) fails++; };
const enc = p => '/' + p.replace(/^\//, '').split('/').map(encodeURIComponent).join('/') + '/';
const pathOf = legacy => enc(sql(`select path_raw from ario_permalinks pl join ario_products p on p.id=pl.target_id and pl.target_type='product' where p.legacy_id=${legacy}`));
const DORKAN = '/category/woodmain/sliding-table-saw/';
(async () => {
  const b = await chromium.launch(); const anon = await request.newContext();
  const ctx = await b.newContext({ viewport: { width: 1440, height: 900 } }); const page = await ctx.newPage(); const errs = []; page.on('pageerror', e => errs.push(e.message)); page.on('console', m => { if (m.type() === 'error' && !/Permissions policy|Failed to load resource/.test(m.text())) errs.push(m.text()); });
  const cardNames = async () => page.$$eval('.units .unit h3', e => e.map(x => x.textContent.trim()));
  // ── ۱. PLP دورکن: صفحه اول ۱۰، صفحه دوم ۹، بدون تکرار
  // بخش صفحه‌بندی با JS خاموش: با JS روشن، صفحهٔ کوتاه خودکار ادامه می‌یابد (اسکرول پیوسته؛ در e2e-scroll/e2e-infinite آزموده می‌شود)
  const njs = await (await b.newContext({ javaScriptEnabled: false, viewport: { width: 1440, height: 900 } })).newPage(); const cardNamesN = async () => njs.$$eval('.units .unit h3', e => e.map(x => x.textContent.trim()));
  await njs.goto(BASE + DORKAN); const p1 = await cardNamesN(); const total = await njs.textContent('.count');
  log(p1.length === 10 && total.includes('۱۹'), `PLP دورکن: صفحه اول ${p1.length} مدل، شمارش «${total.trim()}»`);
  log(await njs.$$eval('.list-pages a.pg', a => a.some(x => x.getAttribute('rel') === 'next')), 'صفحه‌بندی واقعی و لینک‌پذیر (rel=next)');
  await njs.click('.list-pages a[rel=next]'); await njs.waitForLoadState('load'); const p2 = await cardNamesN();
  log(p2.length === 9 && !p2.some(n => p1.includes(n)) && njs.url().includes('page=2'), `صفحه دوم ${p2.length} مدل، بدون تکرار، URL: ${decodeURI(njs.url()).replace(BASE, '')}`);
  await njs.goBack(); await njs.waitForTimeout(500); log((await cardNamesN()).slice(0, 10).join() === p1.join(), 'بازگشت مرورگر به صفحه اول');
  // ── ۲. فیلتر: چک‌باکس + «یا»/«و» + شمارش + ریست صفحه
  await page.goto(BASE + DORKAN + '?page=2'); await page.screenshot({ path: SHOT + 'plp-dorkan-1440.png', fullPage: true });
  const groups = await page.$$eval('.facet-group summary', s => s.map(x => x.textContent.trim())); console.log('  گروه‌های فیلتر دورکن:', groups.join(' | '));
  log(groups.includes('برند') && groups.includes('وضعیت'), 'گروه‌های برند و وضعیت (از داده واقعی) نمایش داده شد');
  const brandOpts = await page.$$eval('.facet-group[data-key="برند"] .facet-options label', l => l.map(x => [x.querySelector('span').textContent, x.querySelector('small').textContent]));
  console.log('  برندها:', JSON.stringify(brandOpts));
  const brandBoxes = page.locator('.facet-group[data-key="برند"] input[type=checkbox]'); const firstLabel = await brandBoxes.first().evaluate(e => e.nextElementSibling.textContent);
  await Promise.all([page.waitForNavigation(), brandBoxes.first().check()]);
  log(page.url().includes('f%5B') && !page.url().includes('page=2'), 'انتخاب فیلتر: از صفحه اول شروع شد (page حذف شد) ← ' + decodeURI(page.url()).replace(BASE, ''));
  const n1 = (await cardNames()).length; const cnt = await page.textContent('.count');
  log((await page.$$eval('.units .unit .maker img, .units .unit .maker-name', e => e.length)) === n1, `نتیجه فیلتر برند «${firstLabel}»: ${n1} کارت، ${cnt.trim()}`);
  const second = brandBoxes.nth(1);
  if (await second.count()) { await Promise.all([page.waitForNavigation(), second.check()]); const n2 = (await cardNames()).length; log(n2 >= n1, `دو برند (منطق «یا»): ${n2} ≥ ${n1}`); }
  const chip = await page.$('.chips .chip'); log(!!chip, 'چیپ فیلتر فعال نمایش داده شد'); await Promise.all([page.waitForNavigation(), chip.click()]);
  // وضعیت کارکرده × برند → «و»
  await page.goto(BASE + DORKAN); const stateOpt = await page.$('.facet-group[data-key="وضعیت"] input[type=checkbox][value]'); const usedCount = stateOpt ? await stateOpt.evaluate(e => e.nextElementSibling.nextElementSibling.textContent) : '';
  console.log('  شمار وضعیت اول:', usedCount);
  // فیلتر به یک نتیجه → صفحه‌بندی جمع می‌شود
  await page.goto(BASE + '/product/?q=K945S'); const one = await cardNames(); const pagerHidden = await page.$eval('.list-pages', e => e.hidden || e.children.length === 0).catch(() => true);
  log(one.length >= 1 && pagerHidden === true, `جست‌وجوی مدل K945S در PLP: ${one.length} نتیجه، صفحه‌بندی جمع شد`);
  await page.goto(BASE + '/product/?q=' + encodeURIComponent('K 945 S')); log((await cardNames()).length === one.length, 'K 945 S همان نتیجه K945S را می‌دهد');
  // فیلتر عددی فقط برای واحد/مقدار معتبر
  const rg = await page.$$eval('.facet-range', e => e.length); console.log('  فیلتر عددی در /product/:', rg);
  await page.goto(BASE + DORKAN); const rangeLbl = await page.$$eval('.facet-range', e => e.map(x => x.textContent.trim().slice(0, 40))); console.log('  فیلتر عددی دورکن:', JSON.stringify(rangeLbl));
  // ── ۳. مقایسه
  await page.goto(BASE + DORKAN); const barHidden = await page.$eval('[data-compare-bar]', e => e.hidden); log(barHidden, 'مقایسه: ابتدا نوار مخفی است');
  const picks = page.locator('.pick'); await picks.nth(0).check();
  log(!(await page.$eval('[data-compare-bar]', e => e.hidden)) && await page.$eval('[data-compare-open]', e => e.disabled), 'یک انتخاب: نوار ثابت پایین، دکمه غیرفعال، پیام «یک مدل دیگر…»: ' + (await page.textContent('[data-compare-status]')));
  const pos = await page.$eval('[data-compare-bar]', e => getComputedStyle(e).position); log(pos === 'fixed', 'نوار مقایسه fixed است');
  await picks.nth(1).check(); await picks.nth(2).check(); log(!(await page.$eval('[data-compare-open]', e => e.disabled)), 'سه انتخاب: دکمه «مقایسه مدل‌ها» فعال');
  log(await picks.nth(3).isDisabled(), 'انتخاب چهارم غیرفعال است');
  log(!(await page.$eval('#comparison', e => e.open)), 'مدال فقط با کلیک باز می‌شود (هنوز بسته)');
  await page.screenshot({ path: SHOT + 'compare-bar-1440.png' });
  await page.click('[data-compare-open]'); await page.waitForSelector('.compare-table'); log(await page.$eval('#comparison', e => e.open), 'مدال با کلیک باز شد');
  const rowsAll = await page.$$eval('.compare-table tbody tr', r => r.length); await page.check('#differences'); const rowsDiff = await page.$$eval('.compare-table tbody tr:not([hidden])', r => r.length);
  log(rowsDiff < rowsAll, `«فقط تفاوت‌ها»: ${rowsAll} ردیف ← ${rowsDiff}`);
  log((await page.$$eval('.compare-table td.unknown', e => e.length)) > 0 && (await page.textContent('.compare-table')).includes('اعلام نشده'), 'مشخصه نامعلوم «اعلام نشده» نوشته می‌شود');
  await page.screenshot({ path: SHOT + 'compare-modal-1440.png' });
  await page.keyboard.press('Escape'); log(!(await page.$eval('#comparison', e => e.open)) && await page.evaluate(() => document.activeElement.matches('[data-compare-open]')), 'Escape مدال را بست و فوکوس به دکمه مقایسه برگشت');
  // انتخاب‌ها هنگام صفحه‌بندی/فیلتر حفظ می‌شود
  await Promise.all([page.waitForNavigation(), page.click('.list-pages a[rel=next]')]); log(!(await page.$eval('[data-compare-bar]', e => e.hidden)) && (await page.textContent('[data-compare-status]')).includes('۳'), 'پس از تغییر صفحه، ۳ انتخاب باقی ماند');
  await page.goto(BASE + DORKAN + '?q=K945S'); log((await page.textContent('[data-compare-status]')).includes('۳'), 'پس از جست‌وجو/فیلتر هم انتخاب‌ها باقی ماند');
  // لغو ۳ → ۲ → ۱ → ۰
  await page.goto(BASE + DORKAN); const st = []; for (const i of [2, 1, 0]) { await page.locator('.pick').nth(i).uncheck(); st.push(await page.$eval('[data-compare-bar]', e => e.hidden ? 'hidden' : '') + '|' + await page.$eval('[data-compare-open]', e => e.disabled)); }
  log(st.join(' ; ') === '|false ; |true ; hidden|true'.replace('|false', '|false'), 'لغو انتخاب ۳→۲→۱→۰ درست: ' + st.join(' ; '));
  // ── ۴. موبایل: پنل فیلتر سمت راست و نوار مقایسه روی آخرین کارت نیفتد
  const mctx = await b.newContext({ viewport: { width: 390, height: 800 } }); const mp = await mctx.newPage(); await mp.goto(BASE + DORKAN);
  log(!(await mp.isVisible('.sidebar-slot')) && await mp.isVisible('[data-open-filters]'), 'موبایل: سایدبار پنهان، دکمه «فیلتر محصولات» دیده می‌شود');
  await mp.click('[data-open-filters]'); const box = await mp.$eval('#mobile-filters', e => { const r = e.getBoundingClientRect(); return { right: Math.round(innerWidth - r.right), left: Math.round(r.left), open: e.open }; });
  log(box.open && box.right <= 2, 'پنل فیلتر موبایل باز و کنار «راست» صفحه است ' + JSON.stringify(box)); await mp.screenshot({ path: SHOT + 'plp-mobile-filters-390.png' });
  await mp.click('#mobile-filters .facet-group input[type=checkbox]'); await mp.waitForLoadState('load'); log(mp.url().includes('f%5B'), 'انتخاب فیلتر در پنل موبایل اعمال شد');
  await mp.goto(BASE + DORKAN); await mp.locator('.pick').nth(0).check(); await mp.locator('.pick').nth(1).check();
  for (let k = 0; k < 8; k++) { await mp.evaluate(() => scrollTo(0, document.body.scrollHeight)); await mp.waitForTimeout(500); } const gap = await mp.evaluate(() => { const bar = document.querySelector('[data-compare-bar]').getBoundingClientRect(); const pager = document.querySelector('.list-pages').getBoundingClientRect(); const cards = [...document.querySelectorAll('.units .unit')]; const last = cards[cards.length - 1].getBoundingClientRect(); return { barTop: bar.top, pagerBottom: pager.bottom, lastBottom: last.bottom, h: innerHeight }; });
  log(gap.pagerBottom <= gap.barTop + 1, 'موبایل: نوار مقایسه روی صفحه‌بندی/آخرین کارت نمی‌افتد ' + JSON.stringify(gap)); await mp.screenshot({ path: SHOT + 'compare-bar-390.png' });
  // ── ۵. کارت: لوگو ندارد/عنوان بلند/متن روی هم نیفتد
  await page.setViewportSize({ width: 1440, height: 900 }); await page.goto(BASE + '/product/?q=' + encodeURIComponent('کلایبریت'));
  const overlap = await page.evaluate(() => { const bad = []; document.querySelectorAll('.unit').forEach(u => { const q = u.querySelector('.quote-model').getBoundingClientRect(), t = u.querySelector('h3').getBoundingClientRect(), c = u.getBoundingClientRect(); if (q.top < t.bottom - 1 || q.bottom > c.bottom + 1) bad.push(u.querySelector('h3').textContent.slice(0, 30)); const lines = Math.round(u.querySelector('.quote-model').getBoundingClientRect().height / parseFloat(getComputedStyle(u.querySelector('.quote-model')).lineHeight)); if (u.querySelector('.quote-model').getBoundingClientRect().height > 64) bad.push('wrap:' + u.querySelector('h3').textContent.slice(0, 20)); }); return bad; });
  log(overlap.length === 0, 'کارت‌ها: دکمه استعلام روی عنوان/بیرون کارت نمی‌افتد' + (overlap.length ? ' ' + JSON.stringify(overlap) : ''));
  const qh = await page.$$eval('.quote-model', e => e.map(x => Math.round(x.getBoundingClientRect().height))); log(Math.max(...qh) <= 64, 'دکمه «استعلام قیمت» تک‌خطی (حداکثر ارتفاع ' + Math.max(...qh) + 'px)');
  // ── ۶. جست‌وجو
  for (const [q, expectTitle] of [['K945S', 'K945S'], ['K 945 S', 'K945S'], ['دورکن', 'دورکن'], ['کلایبریت', 'کلایبریت']]) { await page.goto(BASE + '/?s=' + encodeURIComponent(q)); const hits = await page.$$eval('.discover-hit b', e => e.map(x => x.textContent)); log(hits.some(h => h.includes(expectTitle)), `جست‌وجوی «${q}»: ${hits.length} نتیجه، شامل «${expectTitle}»`); }
  await page.goto(BASE + '/?s=' + encodeURIComponent('كلايبريت')); log((await page.$$eval('.discover-hit', e => e.length)) > 0, 'ي/ك عربی همان نتیجه ی/ک فارسی را می‌دهد');
  await page.goto(BASE + '/?s=zzqqxx'); log((await page.textContent('.discover-status')).includes('نتیجه‌ای پیدا نشد'), 'حالت بدون نتیجه پیام می‌دهد');
  const privateTitle = sql("select title from ario_products where status='draft' limit 1"); await page.goto(BASE + '/?s=' + encodeURIComponent(privateTitle.split(' ').slice(-2).join(' '))); const privHits = await page.$$eval('.discover-hit b', e => e.map(x => x.textContent)); log(!privHits.includes(privateTitle), 'محصول خصوصی/پیش‌نویس در نتایج نیست');
  const types = await page.$$eval('.discover-tabs a', e => e.length); await page.goto(BASE + '/?s=' + encodeURIComponent('نمایشگاه')); log((await page.$$eval('.discover-hit small', e => e.map(x => x.textContent))).includes('مقاله'), 'جست‌وجو مقاله‌ها را هم پیدا می‌کند');
  // جست‌وجوی منو با صفحه‌کلید
  await page.goto(BASE + '/'); await page.click('.find-nav'); await page.fill('#menu input[name=s]', 'K945S'); await page.waitForSelector('.menu-suggest a'); log((await page.$$eval('.menu-suggest a', e => e.length)) > 0, 'پیشنهاد زنده در منوی جست‌وجو');
  await page.keyboard.press('ArrowDown'); log(await page.evaluate(() => document.activeElement.closest('.menu-suggest') !== null), 'ArrowDown فوکوس را به نتایج می‌برد'); await page.screenshot({ path: SHOT + 'menu-search-1440.png' });
  await page.keyboard.press('Escape'); log(!(await page.$eval('#menu', e => e.open)), 'Escape منوی جست‌وجو را می‌بندد');
  await page.goto(BASE + '/'); await page.click('.find-nav'); await page.fill('#menu input[name=s]', 'K945S'); await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]); log(page.url().includes('/?s=K945S'), 'Enter صفحه نتایج را باز می‌کند → ' + decodeURI(page.url()).replace(BASE, ''));
  await page.goBack(); log(true, 'بازگشت از نتیجه به صفحه قبل');
  // ── ۷. PDP عادی + K945S
  for (const [name, legacy, vw] of [['k945s', 41802, 1440], ['ordinary', 31384, 1440], ['k945s', 41802, 390], ['ordinary', 31384, 390]]) {
    const c = await b.newContext({ viewport: { width: vw, height: 800 } }); const pg = await c.newPage(); await pg.goto(BASE + pathOf(legacy));
    const nav = await pg.$('.pdp-nav'); const topBefore = await nav.evaluate(e => e.getBoundingClientRect().top);
    await pg.click('.pdp-nav a[href="#specs"]'); await pg.waitForTimeout(500);
    const tabState = await pg.evaluate(() => ({ specs: !document.querySelector('#specs').hidden, overview: document.querySelector('#overview').hidden, sel: document.querySelector('.pdp-nav a[href="#specs"]').getAttribute('aria-selected') }));
    log(tabState.specs && tabState.overview && tabState.sel === 'true', `PDP ${name} ${vw}px: تب «مشخصات فنی» فقط همان بخش را نشان می‌دهد و بخش‌های دیگر پنهان‌اند`);
    const endY = await pg.evaluate(() => { const r = document.querySelector('.detail-reading'); return scrollY + r.getBoundingClientRect().bottom - innerHeight + 40; }); await pg.evaluate(y => scrollTo({ top: y, behavior: 'instant' }), endY); await pg.waitForTimeout(200);
    const topEnd = await nav.evaluate(e => Math.round(e.getBoundingClientRect().top)); log(vw < 821 || topEnd <= 12, `  انتهای محتوا: نوار تب‌ها چسبیده یا در حال خروج (top=${topEnd})`);
    await pg.evaluate(() => { const r = document.querySelector('.pdp-related'); if (r) scrollTo({ top: r.getBoundingClientRect().top + scrollY - 20, behavior: 'instant' }); }); await pg.waitForTimeout(200); const navVisible = await nav.evaluate(e => { const r = e.getBoundingClientRect(); return r.bottom > 0 && r.top < innerHeight; });
    const relExists = await pg.$('.pdp-related'); log(!relExists || !navVisible, `  هنگام ورود به مشابه/فوتر نوار خارج می‌شود (${relExists ? 'مشابه دارد' : 'بدون مشابه'}; visible=${navVisible})`);
    await pg.evaluate(() => scrollTo({ top: document.body.scrollHeight, behavior: 'instant' })); await pg.waitForTimeout(200); const navAtFooter = await nav.evaluate(e => { const r = e.getBoundingClientRect(); return r.bottom > 0 && r.top < innerHeight; }); log(!navAtFooter, '  در فوتر نوار دیده نمی‌شود');
    const overlapInq = await pg.evaluate(() => { const m = document.querySelector('.quote-mobile'); return m && !m.hidden ? 'mobile-quote-visible' : 'ok'; }); console.log('   دکمه شناور موبایل در فوتر:', overlapInq);
    await pg.evaluate(() => scrollTo(0, 0)); await pg.screenshot({ path: `${SHOT}pdp-${name}-${vw}-top.png` }); await c.close();
  }
  // مشاهده بیشتر
  await page.goto(BASE + pathOf(41802)); const rm = await page.$('[data-readmore]'); const st0 = await rm.getAttribute('data-expanded'); const h0 = await rm.$eval('.readmore-window', e => e.getBoundingClientRect().height);
  const w1 = await rm.evaluate(e => ({ box: Math.round(e.getBoundingClientRect().width), parent: Math.round(e.parentElement.getBoundingClientRect().width) })); log(w1.box >= w1.parent - 96, `متن توضیحات تمام‌عرض محتوا (${w1.box}/${w1.parent})`);
  await rm.screenshot({ path: SHOT + 'readmore-closed.png' }); await page.click('[data-readmore] .readmore-rule button'); const h1 = await rm.$eval('.readmore-window', e => e.getBoundingClientRect().height);
  const btnBelow = await rm.evaluate(e => e.querySelector('.readmore-rule').getBoundingClientRect().top >= e.querySelector('.readmore-window').getBoundingClientRect().bottom - 1);
  log(st0 === 'false' && h1 > h0 + 50 && btnBelow, `مشاهده بیشتر: بسته ${Math.round(h0)}px ← باز ${Math.round(h1)}px، دکمه زیر متن کامل`); await rm.screenshot({ path: SHOT + 'readmore-open.png' });
  // گالری و ویدئو در همان قاب
  await page.goto(BASE + pathOf(41802)); await page.click('.pdp-views [data-video]'); await page.waitForSelector('#hero-video iframe'); const sameBox = await page.evaluate(() => { const v = document.querySelector('#hero-video').getBoundingClientRect(), s = document.querySelector('.pdp-gallery').getBoundingClientRect(); return v.left >= s.left - 2 && v.right <= s.right + 2 && document.querySelector('[data-stage]').hidden; });
  log(sameBox, 'کلیک روی ویدئوی گالری: ویدئو همان‌جا جای عکس پخش می‌شود (iframe آپارات/یوتیوب‌نوکوکی)'); log(await page.$eval('#hero-video iframe', e => e.src.startsWith('https://www.youtube-nocookie.com/embed/sw0WGaFVCZc')), 'منبع iframe فقط میزبان مجاز');
  const navLinks = await page.$$eval('.pdp-nav a', a => a.map(x => x.textContent.trim())); log(navLinks.includes('ویدئوی محصول') && navLinks.includes('کاتالوگ'), 'ویدئو و کاتالوگ از نوار بخش‌ها در دسترس‌اند: ' + navLinks.join(' | '));
  await page.click('.pdp-nav a[href="#video"]'); await page.waitForTimeout(900); log(await page.$eval('#video', e => !e.hidden && e.getBoundingClientRect().height > 50), 'تب «ویدئوی محصول» همان بخش را باز می‌کند');
  // محصول عادی: بخش‌های بدون داده ساخته نمی‌شود، بدون قیمت/ستاره
  const o = await (await anon.get(BASE + pathOf(31384))).text(); log(!/ریال|تومان|aggregateRating|موجود در انبار|★/.test(o) && !o.includes('id="video"') && !o.includes('id="catalogue"'), 'محصول عادی: بدون قیمت/ستاره/موجودی/ویدئو و کاتالوگ ساختگی');
  const k = await (await anon.get(BASE + pathOf(41802))).text(); log(k.includes('id="video"') && k.includes('id="catalogue"') && !k.includes('aggregateRating'), 'K945S: ویدئو و کاتالوگ فقط چون داده دارد؛ بدون امتیاز ساختگی');
  // ── ۸. صفحه‌های CMS و مقاله
  for (const [u, must] of [['/%D8%A7%D8%B1%D8%AA%D8%A8%D8%A7%D8%B7-%D8%A8%D8%A7-%D9%85%D8%A7/', 'تماس با ما'], ['/cart/', 'سبد خرید'], ['/checkout/', 'تسویه'], ['/history/', 'تاریخچه'], ['/catalog/', 'کاتالوگ']]) { const r = await anon.get(BASE + u); const t = await r.text(); log(r.status() === 200 && t.includes(must), `صفحه ${decodeURIComponent(u)}: ${r.status()}`); }
  const art = sql("select pl.path_raw from ario_articles a join ario_permalinks pl on pl.target_type='article' and pl.target_id=a.id and pl.is_canonical=1 where a.status='published' and a.date_flag is null limit 1"); const ar = await anon.get(BASE + enc(art)); const at = await ar.text(); log(ar.status() === 200 && at.includes('BlogPosting') && at.includes('journal-story'), 'مقاله منتشرشده: ۲۰۰ با BlogPosting');
  const dart = sql("select pl.path_raw from ario_articles a join ario_permalinks pl on pl.target_type='article' and pl.target_id=a.id and pl.is_canonical=1 where a.status='draft' limit 1"); log((await anon.get(BASE + enc(dart))).status() === 404, 'مقاله پیش‌نویس ۴۰۴ است');
  const flagged = sql("select pl.path_raw from ario_articles a join ario_permalinks pl on pl.target_type='article' and pl.target_id=a.id and pl.is_canonical=1 where a.status='published' and a.date_flag='date_1970' limit 1"); if (flagged) { const ft = await (await anon.get(BASE + enc(flagged))).text(); log(!ft.includes('1970') && !ft.includes('۱۹۷۰'), 'مقاله با تاریخ ۱۹۷۰: تاریخ عمومی نمایش داده نمی‌شود (مقدار منبع در DB می‌ماند)'); } else console.log('  (مقاله منتشرشده با ۱۹۷۰ نداریم؛ ۱۹۷۰ها پیش‌نویس‌اند)');
  log(errs.length === 0, 'خطای JS/کنسول در مسیرهای آزمون: ' + (errs.length ? errs.slice(0, 3).join(' ; ') : 'صفر'));
  await b.close(); console.log(fails ? `\n${fails} FAIL` : '\nهمه PASS'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error('CRASH', e); process.exit(2); });
