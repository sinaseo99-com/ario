const { chromium } = require('playwright'); const fs = require('fs');
const BASE = process.env.BASE || 'http://127.0.0.1:8081', DESIGN = process.env.DESIGN || '/home/user/ario-src2/design', OUT = __dirname + '/shots4'; fs.mkdirSync(OUT, { recursive: true });
const pairs = [['wood', 'wood.html', '/wood/'], ['metal', 'metal.html', '/metal/'], ['brand-felder', 'brand.html', '/product/?filter_brand=felder'], ['category-dorkan', 'category.html', '/category/woodmain/sliding-table-saw/'], ['brand-hammer', null, '/product/?filter_brand=hammer'], ['home', 'index.html', '/']];
(async () => {
  const b = await chromium.launch(); const rep = [];
  for (const w of [390, 768, 1440]) for (const [name, ref, impl] of pairs) for (const [kind, url] of [['impl', BASE + impl], ['ref', ref ? 'file://' + DESIGN + '/' + ref : null]]) {
    if (!url) continue; const ctx = await b.newContext({ viewport: { width: w, height: 900 }, reducedMotion: 'reduce' }); const pg = await ctx.newPage(); const errs = [];
    pg.on('pageerror', e => errs.push(e.message.slice(0, 120))); pg.on('console', m => { if (m.type() === 'error' && !/Failed to load|Permissions/.test(m.text())) errs.push(m.text().slice(0, 120)); });
    await pg.goto(url, { waitUntil: 'load' }); await pg.waitForTimeout(300);
    await pg.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 700) { scrollTo(0, y); await new Promise(r => setTimeout(r, 50)); } scrollTo(0, 0); await Promise.all([...document.images].map(i => i.complete ? 0 : new Promise(r => { i.onload = i.onerror = r; setTimeout(r, 2500); }))); });
    const m = await pg.evaluate(() => ({ sw: document.documentElement.scrollWidth, iw: innerWidth, h: document.documentElement.scrollHeight }));
    await pg.screenshot({ path: `${OUT}/${name}-${w}-${kind}.png`, fullPage: true }); if (kind === 'impl') rep.push(`${name} ${w} h=${m.h} ${m.sw > m.iw ? 'OVERFLOW' : ''} ${errs.length ? JSON.stringify(errs) : ''}`); await ctx.close();
  }
  console.log(rep.join('\n')); await b.close();
})();
