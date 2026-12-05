// ممیزی URL/اسکیما/ایندکس: نمونهٔ هر نوع صفحه + نقشهٔ سایت + پیوندهای شکسته. خروجی: جدول Markdown
const B = process.env.BASE || 'http://127.0.0.1:8081/sina'; const enc = s => '/' + s.split('/').map(encodeURIComponent).join('/') + '/';
const T = [['خانه', '/'], ['صنعت چوب', '/wood/'], ['صنعت فلز', '/metal/'], ['برند (فلدر)', '/product/?filter_brand=felder'], ['دسته (دورکن)', '/category/woodmain/sliding-table-saw/'],
  ['دستهٔ صفحه ۲', '/category/woodmain/sliding-table-saw/?page=2'], ['فهرست محصولات', '/product/'], ['فهرست صفحه ۲', '/product/?page=2'], ['فهرست با مرتب‌سازی', '/product/?sort=az'], ['فهرست با جست‌وجو', '/product/?q=فلدر'],
  ['محصول', enc('woodmain/sliding-table-saw/دستگاه-دورکن-felder-k945s')], ['مقایسه', '/compare/?ids=1,2'], ['جست‌وجو', '/search/?q=دورکن'], ['عاملیت', '/agency/'], ['دربارهٔ ما', enc('درباره-گروه-صنعتی-آریو-ماشین')], ['تماس', enc('ارتباط-با-ما')],
  ['خدمات', enc('تعمیر-سرویس-نگهداری-ماشین-آلات-چوب')], ['تاریخچه', '/history/'], ['کتابخانه کاتالوگ', '/catalog/'], ['نمایشگاه', '/x-h/'], ['پیشنهاد ویژه', enc('پیشنهاد-ویژه')], ['پیش‌فاکتور', enc('پیش-فاکتور-سبد-خرید')], ['قوانین', enc('شرایط-و-ضوابط')], ['کوکی', enc('سیاست-استفاده-از-فایلهای-کوکی')],
  ['سبد', '/cart/'], ['تسویه', '/checkout/'], ['حساب', '/my-account/'], ['امنیت حساب', '/account-security/'], ['استعلام', '/inquiry/'], ['۴۰۴ واقعی', '/no-such-page-xyz/'], ['صفحهٔ خارج از محدوده', '/product/?page=999']];
const attr = (h, re) => (h.match(re) || [])[1] || '';
(async () => {
  const rows = []; const links = new Set();
  for (const [name, u] of T) {
    const r = await fetch(B + u, { redirect: 'manual' }); const h = await r.text(); const st = r.status;
    const blocks = [...h.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)]; let types = [], ok = true;
    for (const b of blocks) { try { const j = JSON.parse(b[1]); (j['@graph'] || [j]).forEach(x => types.push([].concat(x['@type']).join('+'))); } catch { ok = false; } }
    const h1 = (h.match(/<h1[\s>]/g) || []).length;
    rows.push({ name, u, st, robots: attr(h, /<meta name="robots" content="([^"]*)"/), canon: attr(h, /rel="canonical" href="([^"]*)"/).replace(B, ''), title: attr(h, /<title>([^<]*)<\/title>/).slice(0, 50), h1, dir: /<html dir="rtl" lang="fa"/.test(h) ? 'rtl/fa' : '—', ld: types.join(', ') || '—', ldOk: ok });
    if (st === 200) for (const m of h.matchAll(/<a [^>]*href="(\/sina\/[^"#]*)"/g)) links.add(m[1]);
  }
  console.log('| نوع صفحه | URL | کد | robots | canonical | H1 | JSON-LD (@type) | parse |\n|---|---|---|---|---|---|---|---|');
  for (const r of rows) console.log(`| ${r.name} | \`${r.u.length > 46 ? r.u.slice(0, 44) + '…' : r.u}\` | ${r.st} | ${r.robots || '—'} | \`${r.canon.length > 40 ? r.canon.slice(0, 38) + '…' : r.canon || '—'}\` | ${r.h1} | ${r.ld} | ${r.ldOk ? '✓' : '✗'} |`);
  // نقشهٔ سایت
  const sm = await (await fetch(B + '/sitemap.xml')).text(); const urls = [...sm.matchAll(/<loc>([^<]*)<\/loc>/g)].map(m => m[1]);
  const noidx = urls.filter(x => /\/(cart|checkout|my-account|account-security|search|compare|inquiry)\/?$/.test(x) || /[?&](sort|q|f)/.test(x));
  console.log(`\nنقشهٔ سایت: ${urls.length} نشانی؛ نشانی ناایندکسی/فیلتری داخل آن: ${noidx.length}${noidx.length ? ' → ' + noidx.slice(0, 3).join(' ') : ''}`);
  // پیوندهای شکستهٔ نمونه
  let bad = [], n = 0; for (const l of [...links].slice(0, 400)) { n++; const r = await fetch('http://127.0.0.1:8081' + l, { redirect: 'manual', method: 'HEAD' }).catch(() => ({ status: 0 })); if (r.status >= 400 || r.status === 0) bad.push(l + ' ← ' + r.status); }
  console.log(`پیوندهای داخلی بررسی‌شده: ${n}؛ شکسته: ${bad.length}`); bad.slice(0, 15).forEach(x => console.log('  ' + decodeURIComponent(x)));
})();
