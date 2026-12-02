p = '/home/user/ario-cms/tests/e2e-extra.js'
s = open(p, encoding='utf-8').read()
old = """const csrf = home.match(/name="csrf" value="([^"]+)"/)[1];"""
new = """const csrf = home.split('id="inquiry-dialog"')[1].match(/name="csrf" value="([^"]+)"/)[1];"""
assert old in s
s = s.replace(old, new)
# آزمون کاروسل مدل‌های مشابه (RTL، بدون شمارنده)
marker = "  // پیش‌نمایش خصوصی پیش‌نویس"
add = """  // کاروسل: ردیف مشابه‌ها افقی، دکمه قبلی/بعدی، بدون شمارنده «۱ تا ۳ از ۱۲»
  const cp = await b.newPage({ viewport: { width: 1440, height: 900 } }); await cp.goto(BASE + P); await cp.waitForTimeout(400);
  const rail = await cp.$eval('.pdp-related .units', e => ({ cls: e.className, role: e.getAttribute('role'), tab: e.tabIndex, ov: getComputedStyle(e).overflowX, dir: getComputedStyle(e).direction, tools: !!e.parentElement.querySelector('.rail-tools') }));
  log(/model-rail/.test(rail.cls) && rail.ov !== 'visible' && rail.dir === 'rtl' && rail.tab === 0, 'ردیف مدل‌های مشابه کاروسل افقی RTL است و با صفحه‌کلید فوکوس می‌گیرد ' + JSON.stringify(rail));
  const txt = await cp.$eval('.pdp-related', e => e.textContent); log(!/\\d+\\s*(تا|\\/)\\s*\\d+\\s*از\\s*\\d+/.test(txt.replace(/[۰-۹]/g, c => '۰۱۲۳۴۵۶۷۸۹'.indexOf(c))), 'زیر کاروسل شمارنده «۱ تا ۳ از ۱۲» نیست');
  await cp.close();
"""
assert marker in s
s = s.replace(marker, add + marker, 1)
open(p, 'w', encoding='utf-8').write(s)
print('ok')
