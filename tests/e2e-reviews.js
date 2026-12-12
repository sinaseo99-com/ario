// مدیریت دیدگاه/پرسش محصول در پنل: ارسال عمومی ← انتظار ← تأیید/پاسخ ← اثر عمومی ← رد
const { chromium } = require('playwright'); const cp = require('child_process');
const BASE = process.env.BASE || 'http://127.0.0.1:8081/sina', DB = process.env.DB || 'ario_test';
const sql = q => cp.execFileSync('mysql', ['--default-character-set=utf8mb4', DB, '-N', '-e', q], { encoding: 'utf8' }).trim();
let bad = 0; const T = (ok, m) => { console.log((ok ? '  OK  ' : '  FAIL ') + m); if (!ok) bad++; };
const ld = h => [...h.matchAll(/<script type="application\/ld\+json">(.*?)<\/script>/gs)].map(m => JSON.parse(m[1])).flatMap(g => g['@graph'] || [g]);
(async () => {
  const b = await chromium.launch(); const a = await (await b.newContext()).newPage(); const pub = await b.newContext(); const st = 'rv' + Date.now().toString(36);
  sql('delete from ario_rate_limits');
  const pid = sql("select id from ario_products where status='published' and deleted_at is null order by id desc limit 1");
  const before = +sql(`select count(*) from ario_feedback where product_id=${pid}`);
  const path = sql(`select path_raw from ario_permalinks where target_type='product' and target_id=${pid} and is_canonical=1 limit 1`); const url = BASE + '/' + path.split('/').map(encodeURIComponent).join('/') + '/';
  const html0 = await (await pub.request.get(url)).text(); const csrf = html0.match(/action="[^"]*feedback"[^>]*>.*?name="csrf" value="([^"]+)"/s)[1];
  const base = { product: pid, csrf, website: '' };
  const send = async (f) => pub.request.post(BASE + '/feedback', { headers: { Accept: 'application/json' }, form: { ...base, ...f } });
  const r1 = await send({ kind: 'review', body: 'دیدگاه آزمون ' + st, rating: '4', name: 'کاربر آزمون' }); const r2 = await send({ kind: 'review', body: 'دیدگاه دوم آزمون ' + st, rating: '2', name: 'کاربر دو' }); const r3 = await send({ kind: 'question', body: 'پرسش آزمون ' + st + ' چقدر است؟', name: 'پرسنده' });
  T([r1, r2, r3].every(r => r.status() === 200), 'سه ارسال عمومی پذیرفته شد (' + [r1, r2, r3].map(r => r.status()) + ')');
  T(!(await (await pub.request.get(url)).text()).includes('دیدگاه آزمون ' + st), 'پیش از تأیید در صفحهٔ عمومی نیست');
  await a.goto(BASE + '/admin/login'); await a.fill('[name=username]', 'admin'); await a.fill('[name=password]', process.env.ADMIN_PASS || 'Adm1n-Secret-77'); await Promise.all([a.waitForURL('**/admin/**'), a.click('button.primary')]);
  await a.goto(BASE + '/admin/feedback?st=pending&product=' + pid);
  const row = t => a.locator('tr', { hasText: t }).first();
  T(await row('دیدگاه آزمون ' + st).count() > 0 && (await a.content()).includes('صفحهٔ عمومی'), 'در صف انتظار با پیوند محصول و صفحهٔ عمومی دیده می‌شود');
  const act = async (t, v, ans) => { const r = row(t); if (ans) await r.locator('textarea[name=answer]').fill(ans); await Promise.all([a.waitForNavigation(), r.locator(`button[value=${v}]`).click()]); };
  await act('دیدگاه آزمون ' + st, 'published'); await act('دیدگاه دوم آزمون ' + st, 'published'); await act('پرسش آزمون ' + st, 'published', 'پاسخ مدیر ' + st);
  let h = await (await pub.request.get(url)).text();
  T(h.includes('دیدگاه آزمون ' + st) && h.includes('پاسخ مدیر ' + st), 'پس از تأیید، دیدگاه و پاسخ در صفحهٔ عمومی آمد');
  const p1 = ld(h).find(n => n['@type'] === 'Product'); const baseRated = +sql(`select count(*) from ario_feedback where product_id=${pid} and kind='review' and status='published' and rating is not null`);
  const avg = +sql(`select round(avg(rating),1) from ario_feedback where product_id=${pid} and kind='review' and status='published' and rating is not null`);
  T(p1 && p1.aggregateRating && +p1.aggregateRating.reviewCount === baseRated && Math.abs(+p1.aggregateRating.ratingValue - avg) < 0.11, 'aggregateRating: تعداد ' + (p1 && p1.aggregateRating && p1.aggregateRating.reviewCount) + ' = ' + baseRated + '، میانگین ' + (p1 && p1.aggregateRating && p1.aggregateRating.ratingValue) + ' = ' + avg);
  await a.goto(BASE + '/admin/feedback?st=published&product=' + pid); await act('دیدگاه دوم آزمون ' + st, 'rejected');
  h = await (await pub.request.get(url)).text(); const p2 = ld(h).find(n => n['@type'] === 'Product');
  const rated2 = +sql(`select count(*) from ario_feedback where product_id=${pid} and kind='review' and status='published' and rating is not null`);
  T(!h.includes('دیدگاه دوم آزمون ' + st) && h.includes('دیدگاه آزمون ' + st), 'رد، فقط همان دیدگاه را از صفحه برداشت');
  T(rated2 === baseRated - 1 && (!p2.aggregateRating || +p2.aggregateRating.reviewCount === rated2), 'تعداد/میانگین امتیاز پس از رد به‌روز شد (' + rated2 + ')');
  // پاک‌سازی
  sql(`delete from ario_feedback where body like '%${st}%'`); sql("update ario_settings set v=v+1 where k='cache_version'");
  T(+sql(`select count(*) from ario_feedback where product_id=${pid}`) === before, 'داده‌های آزمون پاک شد؛ داده‌های قبلی دست‌نخورده');
  console.log(bad ? 'FAILED ' + bad : 'ALL OK'); await b.close(); process.exit(bad ? 1 : 0);
})().catch(e => { console.log('CRASH', e.message.split('\n')[0]); process.exit(1); });
