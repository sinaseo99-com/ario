// اسکرین‌شات صفحات اصلی جدید در ۳۹۰/۷۶۸/۱۴۴۰ + خطاهای کنسول/منبع خراب/سرریز.  BASE=... node tests/shots2.js
const { chromium } = require('playwright'); const fs = require('fs'); const { execSync } = require('child_process');
const BASE = process.env.BASE || 'http://127.0.0.1:8081', OUT = __dirname + '/shots2'; fs.mkdirSync(OUT, { recursive: true });
const sql = q => execSync(`mysql --default-character-set=utf8mb4 -N -B ario_test -e ${JSON.stringify(q)}`).toString().trim();
const K = sql("select concat('/',replace(path_raw,' ','%20')) from ario_permalinks pl join ario_products p on p.id=pl.target_id and pl.target_type='product' where p.legacy_id=41802");
const enc = p => '/' + p.replace(/^\//, '').split('/').map(encodeURIComponent).join('/') + '/';
const ordinary = enc(sql("select path_raw from ario_permalinks pl join ario_products p on p.id=pl.target_id and pl.target_type='product' where p.legacy_id=31384"));
const pages = [['plp', '/product/'], ['plp-filtered', '/product/?f%5B%D8%A8%D8%B1%D9%86%D8%AF%5D%5B%5D=%D9%81%D9%84%D8%AF%D8%B1'], ['category', '/category/woodmain/sliding-table-saw/'], ['pdp-k945s', enc(K.replace(/^\//, ''))], ['pdp-ordinary', ordinary], ['search', '/?s=K945S'], ['search-empty', '/?s=zzqqxx'], ['contact', '/%D8%A7%D8%B1%D8%AA%D8%A8%D8%A7%D8%B7-%D8%A8%D8%A7-%D9%85%D8%A7/'], ['home', '/']];
(async () => {
  const b = await chromium.launch(); const report = [];
  for (const w of [390, 768, 1440]) for (const [name, url] of pages) {
    const ctx = await b.newContext({ viewport: { width: w, height: 900 }, reducedMotion: 'reduce' }); const pg = await ctx.newPage(); const errs = [], bad = [];
    pg.on('console', m => { if (m.type() === 'error') errs.push(m.text().slice(0, 140)); }); pg.on('pageerror', e => errs.push('pageerror: ' + e.message.slice(0, 140)));
    pg.on('response', r => { if (r.status() >= 400 && r.url().startsWith(BASE)) bad.push(r.status() + ' ' + decodeURI(r.url()).slice(0, 100)); });
    await pg.goto(BASE + url, { waitUntil: 'load' });
    await pg.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 600) { scrollTo(0, y); await new Promise(r => setTimeout(r, 60)); } scrollTo(0, 0); await Promise.all([...document.images].map(i => i.complete ? 0 : new Promise(r => { i.onload = i.onerror = r; setTimeout(r, 3000); }))); });
    const m = await pg.evaluate(() => ({ sw: document.documentElement.scrollWidth, iw: innerWidth, h: document.documentElement.scrollHeight, broken: [...document.images].filter(i => i.complete && !i.naturalWidth && i.getAttribute("src")).map(i => i.src.slice(-70)).slice(0, 5) }));
    await pg.screenshot({ path: `${OUT}/${name}-${w}.png`, fullPage: true });
    report.push({ page: name, w, h: m.h, overflowX: m.sw > m.iw, broken: m.broken, errs: errs.slice(0, 3), bad: [...new Set(bad)].slice(0, 3) }); await ctx.close();
  }
  fs.writeFileSync(OUT + '/report.json', JSON.stringify(report, null, 1));
  for (const r of report) console.log(r.page.padEnd(14), r.w, 'h=' + r.h, r.overflowX ? 'OVERFLOW' : '', r.broken.length ? 'broken=' + r.broken.length : '', r.errs.length ? JSON.stringify(r.errs) : '', r.bad.length ? JSON.stringify(r.bad) : '');
  await b.close();
})();
