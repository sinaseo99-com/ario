/* تب‌های صفحه محصول: فقط یک بخش دیده می‌شود؛ بدون JS همه بخش‌ها پشت‌سرهم دیده می‌شوند */
(() => {
  const root = document.querySelector('[data-pdp-tabs]');
  if (!root) return;
  const tabs = [...root.querySelectorAll('[data-pdp-nav] a')];
  const panels = tabs.map(a => root.querySelector(a.hash));
  if (!tabs.length || panels.some(p => !p)) return;
  root.classList.add('tabs-on');
  const nav = root.querySelector('[data-pdp-nav]');
  function show(i, push) {
    tabs.forEach((a, k) => { a.setAttribute('aria-selected', String(k === i)); a.tabIndex = k === i ? 0 : -1; panels[k].hidden = k !== i; panels[k].setAttribute('role', 'tabpanel'); });
    if (push) history.replaceState(null, '', tabs[i].hash);
  }
  const fromHash = () => { const k = tabs.findIndex(a => a.hash === location.hash); if (k >= 0) return k; const t = location.hash && root.querySelector(location.hash); return t ? panels.findIndex(p => p.contains(t)) : -1; };
  tabs.forEach((a, i) => a.addEventListener('click', e => {
    e.preventDefault(); show(i, true);
    const top = nav.getBoundingClientRect().top; if (top < 0 || top > innerHeight * 0.5) scrollTo({ top: scrollY + top - 12, behavior: 'smooth' });
  }));
  nav.addEventListener('keydown', e => {
    const i = tabs.indexOf(document.activeElement); if (i < 0) return;
    const d = e.key === 'ArrowLeft' ? 1 : e.key === 'ArrowRight' ? -1 : 0; if (!d) return;
    e.preventDefault(); const n = (i + d + tabs.length) % tabs.length; tabs[n].focus(); show(n, true);
  });
  const k0 = fromHash(); show(k0 >= 0 ? k0 : 0, false);
  addEventListener('hashchange', () => { const k = fromHash(); if (k >= 0) { show(k, false); const t = location.hash && root.querySelector(location.hash); (t || nav).scrollIntoView({ behavior: 'smooth', block: 'start' }); } });
  // لینک‌های داخل صفحه به بخش‌ها (مثل «کاتالوگ») همان تب را باز می‌کنند
  document.addEventListener('click', e => {
    const a = e.target.closest('a[href^="#"]'); if (!a || a.closest('[data-pdp-nav]')) return;
    const k = tabs.findIndex(t => t.hash === a.hash); if (k >= 0) { e.preventDefault(); show(k, true); nav.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
  });
})();

/* جست‌وجوی تجهیزات فلدر */
(() => {
  const inp = document.querySelector('[data-fx-filter]'); if (!inp) return;
  const secs = [...document.querySelectorAll('[data-fx-sec]')];
  inp.addEventListener('input', () => {
    const q = inp.value.trim().toLowerCase();
    secs.forEach(s => { let n = 0; s.querySelectorAll('[data-fx-row]').forEach(r => { const hit = !q || r.textContent.toLowerCase().includes(q); r.hidden = !hit; if (hit) n++; }); s.hidden = !!q && !n; if (q && n) s.open = true; });
  });
})();
