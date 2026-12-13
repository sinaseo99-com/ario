// سازگاری آزمون‌های قدیمی با رابط برگه‌ای/بازشوی پنل 0.5: پیش از کار روی یک فیلد، برگهٔ حاوی آن را باز و details بستهٔ اطراف را باز می‌کند.
// رفتار سرور همان است؛ فقط کاربر آزمون مثل یک انسان به برگه می‌رود.
const pw = require('playwright');
async function reveal(page, sel) {
  if (typeof sel !== 'string' || /^(text=|xpath=|\/\/)/.test(sel)) return;
  try {
    const pane = await page.evaluate(s => {
      const e = document.querySelector(s); if (!e) return null;
      for (let d = e.closest('details'); d; d = d.parentElement && d.parentElement.closest('details')) d.open = true;
      const t = e.closest('[role=tabpanel]'); return t && t.hidden ? t.dataset.pane : null;
    }, sel);
    if (pane) await page.click('#tab-' + pane);
  } catch (e) {}
}
const METHODS = ['fill', 'selectOption', 'setInputFiles', 'check', 'uncheck', 'inputValue', 'click'];
function wrapPage(p) {
  if (!p || p.__compat) return p; p.__compat = true;
  for (const m of METHODS) { const o = p[m].bind(p); p[m] = async (sel, ...a) => { await reveal(p, sel); return o(sel, ...a); }; }
  return p;
}
function wrapCtx(c) {
  if (!c || c.__compat) return c; c.__compat = true;
  const np = c.newPage.bind(c); c.newPage = async (...a) => wrapPage(await np(...a));
  return c;
}
const launch = pw.chromium.launch.bind(pw.chromium);
pw.chromium.launch = async (...a) => {
  const b = await launch(...a);
  const nc = b.newContext.bind(b); b.newContext = async (...x) => wrapCtx(await nc(...x));
  const bp = b.newPage.bind(b); b.newPage = async (...x) => wrapPage(await bp(...x));
  return b;
};
module.exports = { reveal };
