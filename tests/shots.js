// اسکرین‌شات مرجع طراحی و پیاده‌سازی در ۳۹۰/۷۶۸/۱۴۴۰ + خطاهای کنسول + منابع خراب + سرریز افقی.
// BASE=http://127.0.0.1:8081 DESIGN=/path/to/design node tests/shots.js
const { chromium } = require('playwright'); const fs = require('fs');
const BASE = process.env.BASE || 'http://127.0.0.1:8081', DESIGN = process.env.DESIGN || '/home/user/ario-src/design';
const OUT = __dirname + '/shots'; fs.mkdirSync(OUT, { recursive: true });
const P = '/woodmain/sliding-table-saw/%D8%AF%D8%B3%D8%AA%DA%AF%D8%A7%D9%87-%D8%AF%D9%88%D8%B1%DA%A9%D9%86-felder-k945s/';
const pages = [['home', 'file://' + DESIGN + '/index.html', BASE + '/'], ['product', 'file://' + DESIGN + '/product.html', BASE + P]];
const widths = [390, 768, 1440];
(async () => {
  const browser = await chromium.launch(); const report = [];
  for (const w of widths) for (const [name, ref, impl] of pages) for (const [kind, url] of [['ref', ref], ['impl', impl]]) {
    const ctx = await browser.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 1, reducedMotion: 'reduce' });
    const page = await ctx.newPage(); const errs = [], bad = [];
    page.on('console', m => { if (m.type() === 'error') errs.push(m.text().slice(0, 160)); });
    page.on('pageerror', e => errs.push('pageerror: ' + e.message.slice(0, 160)));
    page.on('requestfailed', r => { if (!r.url().startsWith('data:')) bad.push(r.url().slice(0, 120)); });
    page.on('response', r => { if (r.status() >= 400 && r.url().startsWith(kind === 'impl' ? BASE : 'file:')) bad.push(r.status() + ' ' + r.url().slice(0, 120)); });
    await page.goto(url, { waitUntil: 'load' });
    await page.evaluate(async () => { for (const i of document.images) { i.loading = 'eager'; } await new Promise(r => setTimeout(r, 400)); });
    // پیمایش تا پایین برای بارگذاری تصاویر lazy، سپس انتظار تا همه تصاویر کامل شوند (نتیجه قطعی و قابل مقایسه)
    await page.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 500) { scrollTo(0, y); await new Promise(r => setTimeout(r, 80)); } scrollTo(0, 0);
      await Promise.all([...document.images].map(i => i.complete ? 0 : new Promise(r => { i.onload = i.onerror = r; setTimeout(r, 4000); }))); await new Promise(r => setTimeout(r, 400)); });
    const m = await page.evaluate(() => ({ scrollW: document.documentElement.scrollWidth, innerW: innerWidth, h: document.documentElement.scrollHeight,
      brokenImgs: [...document.images].filter(i => i.complete && i.naturalWidth === 0 && i.src && !i.src.startsWith('data:')).map(i => i.src.slice(-80)).slice(0, 8) }));
    await page.screenshot({ path: `${OUT}/${name}-${w}-${kind}.png`, fullPage: true });
    report.push({ page: name, width: w, kind, height: m.h, overflowX: m.scrollW > m.innerW, brokenImgs: m.brokenImgs, errs: errs.slice(0, 4), failed: [...new Set(bad)].slice(0, 6) });
    await ctx.close();
  }
  fs.writeFileSync(OUT + '/report.json', JSON.stringify(report, null, 1)); console.log(JSON.stringify(report, null, 1));
  await browser.close();
})();
