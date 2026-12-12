// فرم‌های واقعی صفحه‌های شرکتی (خدمات/مشاوره/عاملیت): اعتبارسنجی سمت سرور، CSRF، خطای هر فیلد، حفظ ورودی، موفقیت فقط پس از ذخیره، ضد ارسال تکراری
const { chromium, request } = require('playwright'); const { execSync } = require('child_process');
const BASE = process.env.BASE || 'http://127.0.0.1:8081/sina'; const enc = s => '/' + s.split('/').map(encodeURIComponent).join('/') + '/';
const sql = q => execSync(`mysql --default-character-set=utf8mb4 -N -B ${process.env.TDB||process.env.DB||"ario_test"} -e ${JSON.stringify(q)}`).toString().trim();
let fails = 0; const log = (ok, m) => { console.log((ok ? 'PASS ' : 'FAIL ') + m); if (!ok) fails++; };
const T = [['service', enc('تعمیر-سرویس-نگهداری-ماشین-آلات-چوب'), { name: 'آزمون سرویس', mobile: '09125550001', service: 'سرویس و نگهداری', model: 'Felder K945S' }],
  ['consult', enc('ارتباط-با-ما'), { name: 'آزمون مشاوره', mobile: '09125550002', industry: 'wood', subject: 'انتخاب دستگاه' }],
  ['agency', '/agency/', { name: 'آزمون عاملیت', mobile: '09125550003', company: 'شرکت آزمون', city: 'اصفهان', field: 'چوب' }]];
(async () => {
  sql('delete from ario_rate_limits');   // محدودیت نرخ بین اجراهای پیاپی آزمون پاک می‌شود (خود محدودیت پاسخ ۴۲۹ می‌دهد)
  const b = await chromium.launch(); const anon = await request.newContext();
  for (const [type, path, v] of T) {
    const html = await (await anon.get(BASE + path)).text();
    log(html.includes(`data-live-form="${type}"`) && /name="csrf" value="[^"]+"/.test(html) && !html.includes('پیش‌نمایش فرم'), `${type}: فرم واقعی با CSRF (نه نمایشی)`);
    const csrf = html.match(/name="csrf" value="([^"]+)"/)[1];
    const noCsrf = await anon.post(BASE + '/service-request', { form: { ...v, type, key: 'a' + type }, headers: { Accept: 'application/json' } }); log(noCsrf.status() === 400, `${type}: بدون CSRF رد می‌شود (${noCsrf.status()})`);
    const bad = await anon.post(BASE + '/service-request', { form: { ...v, type, csrf, key: 'b' + type + Date.now(), name: '', mobile: '123' }, headers: { Accept: 'application/json' } }); const bj = await bad.json();
    log(bad.status() === 422 && bj.fields?.name && bj.fields?.mobile, `${type}: خطای هر فیلد از سرور (${Object.keys(bj.fields || {}).join(',')})`);
    // رابط واقعی با JS
    const ctx = await b.newContext(); const p = await ctx.newPage(); await p.goto(BASE + path, { waitUntil: 'networkidle' });
    const f = p.locator(`form[data-live-form="${type}"]`); await f.scrollIntoViewIfNeeded();
    await f.locator('[name=name]').fill(v.name); await f.locator('[name=mobile]').fill('123');
    for (const k of Object.keys(v)) if (!['name', 'mobile'].includes(k)) { const el = f.locator(`[name=${k}]`); if (await el.count()) { const tag = await el.evaluate(e => e.tagName); tag === 'SELECT' ? await el.selectOption(v[k]) : await el.fill(v[k]); } }
    const before = sql(`select count(*) from ario_leads where mobile='${v.mobile}'`);
    await f.locator('button[type=submit]').click(); await p.waitForTimeout(1200);
    log(await f.locator('[name=name]').inputValue() === v.name && (await f.locator('output').textContent()).trim() !== '' && sql(`select count(*) from ario_leads where mobile='${v.mobile}'`) === before, `${type}: موبایل نامعتبر → پیام خطا، ورودی‌ها حفظ شد، چیزی ذخیره نشد`);
    await f.locator('[name=mobile]').fill(v.mobile); await f.locator('button[type=submit]').click(); await p.waitForTimeout(1500);
    const saved = sql(`select count(*) from ario_leads where mobile='${v.mobile}'`); const msg = (await f.locator('output').textContent()).trim();
    log(saved === '1' && msg !== '', `${type}: موفقیت فقط پس از ذخیره (لید=${saved}؛ «${msg.slice(0, 40)}»)`);
    await f.locator('button[type=submit]').click().catch(() => {}); await p.waitForTimeout(1200);
    log(sql(`select count(*) from ario_leads where mobile='${v.mobile}'`) === '1', `${type}: کلیک دوباره لید تکراری نساخت`);
    await ctx.close();
  }
  await b.close(); console.log(fails ? 'FAILED ' + fails : 'ALL OK'); process.exit(fails ? 1 : 0);
})();
