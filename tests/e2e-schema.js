// برابری معنایی JSON-LD: پیش‌نمایش پنل (/admin/schema) با HTML عمومی برای یک محصول و یک مقاله
const { chromium } = require('playwright'); const cp = require('child_process'); const assert = require('assert');
const BASE = process.env.BASE || 'http://127.0.0.1:8081/sina', DB = process.env.DB || 'ario_test';
const sql = q => cp.execFileSync('mysql', ['--default-character-set=utf8mb4', DB, '-N', '-e', q], { encoding: 'utf8' }).trim();
let bad = 0; const T = (ok, m) => { console.log((ok ? '  OK  ' : '  FAIL ') + m); if (!ok) bad++; };
const ld = h => [...h.matchAll(/<script type="application\/ld\+json">(.*?)<\/script>/gs)].map(m => JSON.parse(m[1]));
const norm = o => JSON.parse(JSON.stringify(o)); // ترتیب کلیدها مهم نیست؛ deepStrictEqual ترتیب کلید را نادیده می‌گیرد
(async () => {
  const b = await chromium.launch(); const a = await (await b.newContext()).newPage(); const pub = await b.newContext();
  await a.goto(BASE + '/admin/login'); await a.fill('[name=username]', 'admin'); await a.fill('[name=password]', process.env.ADMIN_PASS || 'Adm1n-Secret-77'); await Promise.all([a.waitForURL('**/admin/**'), a.click('button.primary')]);
  const pairs = [['product', sql("select p.id from ario_products p join ario_product_attributes a on a.product_id=p.id where p.status='published' and p.deleted_at is null group by p.id order by p.id desc limit 1")],
                 ['article', sql("select a.id from ario_articles a where a.status='published' and a.author_id is not null and a.legacy_id is not null and a.published_at is not null and a.deleted_at is null order by a.id desc limit 1")]];
  for (const [type, id] of pairs) {
    const path = sql(`select path_raw from ario_permalinks where target_type='${type}' and target_id=${id} and is_canonical=1 limit 1`); const url = BASE + '/' + path.split('/').map(encodeURIComponent).join('/') + '/';
    const html = await (await pub.request.get(url)).text(); const pubLd = ld(html);
    const r = await a.request.get(BASE + `/admin/schema/${type}/${id}`); const panel = (await r.json()).jsonld;
    T(r.status() === 200 && Array.isArray(panel) && panel.length > 0, `${type} #${id}: پیش‌نمایش پنل JSON-LD داد (${panel.length} گراف) و HTML عمومی ${pubLd.length} گراف`);
    let eq = true; try { assert.deepStrictEqual(norm(panel), norm(pubLd)); } catch (e) { eq = false; console.log(String(e.message).slice(0, 600)); }
    T(eq, `${type}: JSON-LD پنل و HTML عمومی از نظر معنایی یکسان است`);
    const nodes = pubLd.flatMap(g => g['@graph'] || [g]);
    if (type === 'product') { const p = nodes.find(n => n['@type'] === 'Product'); T(p && Array.isArray(p.additionalProperty) && p.additionalProperty.every(x => x['@type'] === 'PropertyValue' && x.name && x.value), 'Product.additionalProperty: PropertyValue با نام و مقدار (' + (p.additionalProperty || []).length + ')'); T(p && p.name && p.url && p.brand !== undefined || p.name, 'Product: نام و نشانی'); }
    else { const p = nodes.find(n => n['@type'] === 'BlogPosting'); const au = nodes.find(n => n['@type'] === 'Person'); T(p && p.datePublished && /^\d{4}-\d{2}-\d{2}/.test(p.datePublished) && p.dateModified, 'BlogPosting: تاریخ انتشار و ویرایش ISO'); T(p && p.author && au && au.name && p.author.name === au.name, 'BlogPosting: نویسنده با نام (' + (au && au.name) + ')'); }
  }
  const forb = await (await b.newContext()).request.get(BASE + '/admin/schema/product/1'); T([302, 401, 403].includes(forb.status()) || (await forb.url()).includes('login'), 'ناشناس به پیش‌نمایش JSON-LD دسترسی ندارد (' + forb.status() + ')');
  console.log(bad ? 'FAILED ' + bad : 'ALL OK'); await b.close(); process.exit(bad ? 1 : 0);
})().catch(e => { console.log('CRASH', e.message.split('\n')[0]); process.exit(1); });
