// مقایسه طرح (Refined Plus) و اجرای واقعی در یک عرض و یک حالت. BASE=… DESIGN=… OUT=… node tests/shots-r4.js [نام‌ها…]
const { chromium } = require('playwright');
const BASE = process.env.BASE || 'http://127.0.0.1:8081', DESIGN = process.env.DESIGN || 'http://127.0.0.1:8090', OUT = process.env.OUT || __dirname + '/shots-r4';
require('fs').mkdirSync(OUT, { recursive: true });
const PAGES = [
  ['index', 'index.html', '/'], ['wood', 'wood.html', '/wood/'], ['metal', 'metal.html', '/metal/'],
  ['search', 'search.html?q=K945S', '/?s=K945S'], ['service', 'service.html', '/تعمیر-سرویس-نگهداری-ماشین-آلات-چوب/'], ['contact', 'contact.html', '/ارتباط-با-ما/'],
  ['agency', 'agency.html', '/agency/'], ['about', 'about.html', '/درباره-گروه-صنعتی-آریو-ماشین/'], ['history', 'history.html', '/history/'], ['catalog-library', 'catalog-library.html', '/catalog/'],
  ['terms', 'terms.html', '/شرایط-و-ضوابط/'], ['cookies', 'cookies.html', '/سیاست-استفاده-از-فایلهای-کوکی/'], ['cart', 'cart.html', '/cart/'], ['checkout', 'checkout.html', '/checkout/'],
  ['proforma', 'proforma.html', '/پیش-فاکتور-سبد-خرید/'], ['404', '404.html', '/no-such-page-xyz/'],
];
(async () => {
  const want = process.argv.slice(2); const browser = await chromium.launch();
  for (const w of [390, 768, 1440]) {
    const ctx = await browser.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 1, reducedMotion: 'reduce' });
    for (const [name, d, r] of PAGES) {
      if (want.length && !want.includes(name)) continue;
      for (const [kind, url] of [['design', DESIGN + '/' + d], ['impl', BASE + r]]) {
        const p = await ctx.newPage();
        try { await p.goto(url, { waitUntil: 'load', timeout: 30000 }); await p.addStyleTag({ content: '*{animation:none!important;transition:none!important;scroll-behavior:auto!important}.seven-form,.seven-doc,.seven-era,.seven-note,.seven-cards>a,.atlas-strip,.atlas-guide,.atlas-chapter,.atlas-index,.seven-hero>div{opacity:1!important;transform:none!important}' }); await p.waitForTimeout(500); await p.screenshot({ path: `${OUT}/${name}-${w}-${kind}.png`, fullPage: true }); }
        catch (e) { console.log('ERR', name, w, kind, e.message.slice(0, 80)); }
        await p.close();
      }
    }
    await ctx.close();
  }
  await browser.close(); console.log('done');
})();
