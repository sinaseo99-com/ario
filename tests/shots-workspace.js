// اسکرین‌شات همهٔ مسیرهای ثبت‌شده در ۳۹۰/۷۶۸/۱۴۴۰ + اندازه‌گیری سرریز افقی و خطای کنسول. خروجی: OUT/<prefix>-<نام>-<عرض>.png و OUT/report.json
// استفاده: BASE=... TDB=... PREFIX=after OUT=docs/admin/ws-shots node tests/shots-workspace.js
const { chromium } = require('playwright'); const { execSync } = require('child_process'); const fs = require('fs');
const BASE = process.env.BASE || 'http://127.0.0.1:8081/sina'; const OUT = process.env.OUT || '/tmp/ws-shots'; const PREFIX = process.env.PREFIX || 'after';
const sql = q => execSync(`mysql --default-character-set=utf8mb4 -N -B ${process.env.TDB || 'ario_test'} -e ${JSON.stringify(q)}`).toString().trim();
(async () => {
  fs.mkdirSync(OUT, { recursive: true }); const routes = await require('./routes-registry')(sql); const rep = [];
  const b = await chromium.launch();
  for (const w of [1440, 768, 390]) {
    const ctx = await b.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, isMobile: w === 390, deviceScaleFactor: 1 }); const p = await ctx.newPage(); const errs = [];
    p.on('pageerror', e => errs.push(String(e).slice(0, 120)));
    await p.goto(BASE + '/admin/login'); await p.fill('[name=username]', 'admin'); await p.fill('[name=password]', 'Adm1n-Secret-77'); await Promise.all([p.waitForNavigation(), p.click('button[type=submit], button.primary')]);
    for (const r of routes) {
      errs.length = 0; let status = 0;
      try { const resp = await p.goto(BASE + '/admin/' + r.path, { waitUntil: 'load' }); status = resp ? resp.status() : 0; await p.waitForTimeout(250); } catch (e) { status = -1; }
      const m = await p.evaluate(() => ({ over: document.documentElement.scrollWidth - innerWidth, h1: (document.querySelector('h1') || {}).textContent || '', raw: /&lt;a |<a href=/.test(document.querySelector('main') ? document.querySelector('main').innerText : '') })).catch(() => ({ over: -1, h1: '', raw: false }));
      const file = `${PREFIX}-${r.path.replace(/[^a-z0-9]+/gi, '_') || 'dashboard'}-${w}.png`;
      await p.screenshot({ path: `${OUT}/${file}`, fullPage: false });
      rep.push({ path: r.path, w, status, over: m.over, h1: m.h1.trim(), rawMarkup: m.raw, errs: errs.slice(), file });
    }
    await ctx.close();
  }
  await b.close(); fs.writeFileSync(`${OUT}/${PREFIX}-report.json`, JSON.stringify(rep, null, 1));
  const bad = rep.filter(x => x.status !== 200 || x.over > 0 || x.rawMarkup || x.errs.length);
  console.log(`${PREFIX}: ${rep.length} صفحه، مشکل‌دار: ${bad.length}`); bad.forEach(x => console.log('  ', x.path || '(پیشخوان)', x.w, 'status', x.status, 'overflow', x.over, x.rawMarkup ? 'RAW' : '', x.errs.join('|')));
})();
