// مقایسه رندر مرجع طراحی (file://) با صفحه واقعی برنامه، در ۳۹۰/۷۶۸/۱۴۴۰. خروجی: tests/shots2/cmp-*.png
const { chromium } = require('playwright'); const fs = require('fs'); const { execSync } = require('child_process');
const BASE = process.env.BASE || 'http://127.0.0.1:8081', DESIGN = process.env.DESIGN || '/home/user/ario-src2/design', OUT = __dirname + '/shots2'; fs.mkdirSync(OUT, { recursive: true });
const sql = q => execSync(`mysql --default-character-set=utf8mb4 -N -B ario_test -e ${JSON.stringify(q)}`).toString().trim();
const enc = p => '/' + p.replace(/^\//, '').split('/').map(encodeURIComponent).join('/') + '/';
const prod = id => enc(sql(`select path_raw from ario_permalinks pl join ario_products p on p.id=pl.target_id and pl.target_type='product' where p.legacy_id=${id}`));
const pairs = [['plp', 'products.html', '/product/'], ['category', 'category.html', '/category/woodmain/sliding-table-saw/'], ['pdp-k945s', 'product.html', prod(41802)], ['pdp-ordinary', 'machine-31384.html', prod(31384)], ['contact', 'contact.html', '/%D8%A7%D8%B1%D8%AA%D8%A8%D8%A7%D8%B7-%D8%A8%D8%A7-%D9%85%D8%A7/']];
(async () => {
  const b = await chromium.launch();
  for (const w of [390, 768, 1440]) for (const [name, ref, impl] of pairs) for (const [kind, url] of [['ref', 'file://' + DESIGN + '/' + ref], ['impl', BASE + impl]]) {
    const ctx = await b.newContext({ viewport: { width: w, height: 900 }, reducedMotion: 'reduce' }); const pg = await ctx.newPage();
    await pg.goto(url, { waitUntil: 'load' }); await pg.waitForTimeout(500);
    await pg.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 700) { scrollTo(0, y); await new Promise(r => setTimeout(r, 50)); } scrollTo(0, 0); await Promise.all([...document.images].map(i => i.complete ? 0 : new Promise(r => { i.onload = i.onerror = r; setTimeout(r, 2500); }))); });
    await pg.screenshot({ path: `${OUT}/cmp-${name}-${w}-${kind}.png`, fullPage: true }); await ctx.close();
  }
  await b.close(); console.log('done');
})();
