// جدول پوشش مسیرها از tests/routes-registry.js + نتیجهٔ آخرین جاروی اسکرین‌شات.  node tools/gen-routes-doc.js <after-report.json> <before-report.json> > docs/admin/ROUTES-fa.md
const { execSync } = require('child_process'); const fs = require('fs');
const sql = q => execSync(`mysql --default-character-set=utf8mb4 -N -B ${process.env.TDB || 'ario_test'}`, { input: q }).toString().trim();
const PAT = { L: 'فهرست مشترک', E: 'ویرایشگر برگه‌ای', F: 'فرم بخش‌بندی‌شده', I: 'فهرست آیتم بازشو', W: 'ابزار/جادوگر', D: 'پیشخوان/جزئیات', S: 'ویرایشگر/صفحهٔ ویژه' };
(async () => {
  const routes = (await require('../tests/routes-registry')(sql)).filter(Boolean);
  const aft = JSON.parse(fs.readFileSync(process.argv[2])), bef = process.argv[3] ? JSON.parse(fs.readFileSync(process.argv[3])) : [];
  const by = (arr, p, w) => arr.find(x => x.path === p && x.w === w);
  const key = p => (p || 'dashboard').replace(/[^a-z0-9]+/gi, '_').replace(/^_|_$/g, '');
  let o = '# جدول پوشش مسیرهای پنل — نسخهٔ 0.5.2-sina\n\nمنبع: `tests/routes-registry.js` (همان فهرستی که آزمون و اسکرین‌شات‌ها استفاده می‌کنند) + نتیجهٔ اجرای `tests/shots-workspace.js` در سه عرض ۳۹۰/۷۶۸/۱۴۴۰.\n\n';
  o += '- «مؤلفهٔ مشترک»: صفحه با اجزای PHP/CSS مشترک جدید (AdminList، AdminUi، admin-ws.css/js) بازنویسی شد.\n- «سبک مشترک»: ساختار و رفتار قبلی حفظ شد؛ فقط ظاهر، فاصله‌ها، فوکوس و حالت کارتی موبایل از سبک مشترک آمد.\n- ستون‌های ۳۹۰/۷۶۸/۱۴۴۰: وضعیت HTTP، سرریز افقی صفحه (px)، و خطای JS/نشانهٔ خام؛ ✓ یعنی بدون مشکل.\n\n';
  o += '| مسیر | صفحه | الگو | مجوز | کنترلر | وضعیت پیاده‌سازی | کنترل‌ها | ۳۹۰ | ۷۶۸ | ۱۴۴۰ | تصویر قبل/بعد |\n|---|---|---|---|---|---|---|---|---|---|---|\n';
  let bad = 0;
  for (const r of routes) {
    const cell = w => { const x = by(aft, r.path, w); if (!x) return '—'; const ok = x.status === 200 && x.over <= 0 && !x.rawMarkup && !(x.errs || []).length; if (!ok) bad++; return ok ? '✓' : `✗ ${x.status}/${x.over}`; };
    const k = key(r.path); const hasBefore = by(bef, r.path, 1440);
    o += `| \`/admin/${r.path}\` | ${r.name} | ${PAT[r.pattern] || r.pattern} | \`${r.perm}\` | ${r.ctl} | ${r.status} | ${r.controls} | ${cell(390)} | ${cell(768)} | ${cell(1440)} | ${hasBefore ? `[قبل](ws-shots/before-${k}-1440.png) · ` : ''}[بعد](ws-shots/after-${k}-1440.png) |\n`;
  }
  o += `\nجمع: ${routes.length} مسیر × ۳ عرض = ${routes.length * 3} بررسی؛ مورد مشکل‌دار: ${bad}.\n`;
  const bp = bef.filter(x => x.status !== 200 || x.over > 0 || x.rawMarkup || (x.errs || []).length).length;
  if (bef.length) o += `\nپیش از تغییر (نسخهٔ 0.4.1 روی همان داده): ${bef.length} بررسی، مشکل‌دار: ${bp} (سرریز افقی صفحهٔ منوها/ریدایرکت‌ها، و نمایش رشتهٔ خام «<a href…» در بنر دامنهٔ اثر محصول/مقاله).\n`;
  console.log(o);
})();
