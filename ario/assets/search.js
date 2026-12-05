/* جست‌وجوی منو: پیشنهاد زنده از سرور (محصول، دسته، برند، مقاله، صفحه) + ارسال به /?s= */
(() => {
  const box = document.getElementById('menu'); if (!box) return;
  const dir = box.querySelector('.directory'), old = box.querySelector('input[type=search]');
  if (!old) return;
  const form = document.createElement('form'); form.method = 'get'; form.action = (window.ARIO_BASE || '') + '/'; form.setAttribute('role', 'search'); form.className = 'menu-search';
  const input = document.createElement('input'); input.type = 'search'; input.name = 's'; input.autocomplete = 'off'; input.placeholder = 'نام دستگاه، کد مدل، برند یا موضوع مقاله'; input.setAttribute('aria-label', 'جست‌وجو در آریو');
  const go = document.createElement('button'); go.className = 'action'; go.textContent = 'جست‌وجو';
  form.append(input, go); old.replaceWith(form);
  const out = document.createElement('div'); out.className = 'menu-suggest'; out.setAttribute('role', 'listbox'); out.hidden = true; form.after(out);
  const live = document.createElement('p'); live.className = 'menu-status'; live.setAttribute('role', 'status'); out.before(live);
  let t, ctl;
  input.addEventListener('input', () => {
    clearTimeout(t); const q = input.value.trim();
    if (q.length < 2) { out.hidden = true; out.replaceChildren(); live.textContent = ''; dir.hidden = false; return; }
    t = setTimeout(async () => {
      ctl?.abort(); ctl = new AbortController();
      try {
        const r = await fetch((window.ARIO_BASE || '') + '/search/suggest?q=' + encodeURIComponent(q), { signal: ctl.signal }); const d = await r.json();
        dir.hidden = true; out.hidden = false; out.replaceChildren();
        live.textContent = d.items.length ? d.items.length.toLocaleString('fa') + ' پیشنهاد' : 'نتیجه‌ای پیدا نشد. نام کوتاه‌تر یا کد مدل را امتحان کنید.';
        for (const it of d.items) { const a = document.createElement('a'); a.href = it.url; a.setAttribute('role', 'option'); const s = document.createElement('small'); s.textContent = it.type; const b = document.createElement('b'); b.textContent = it.title; a.append(s, b); out.append(a); }
      } catch (e) { if (e.name !== 'AbortError') live.textContent = 'جست‌وجو در دسترس نیست؛ با Enter صفحهٔ نتایج را باز کنید.'; }
    }, 200);
  });
  input.addEventListener('keydown', e => { if (e.key === 'ArrowDown') { const f = out.querySelector('a'); if (f) { e.preventDefault(); f.focus(); } } });
  out.addEventListener('keydown', e => { const a = [...out.querySelectorAll('a')], i = a.indexOf(document.activeElement); if (e.key === 'ArrowDown') { e.preventDefault(); a[Math.min(i + 1, a.length - 1)].focus(); } if (e.key === 'ArrowUp') { e.preventDefault(); (a[i - 1] || input).focus(); } });
  window.openMenu = () => { box.showModal(); input.focus(); };
})();
