/* فهرست محصولات: ارسال خودکار فیلتر، پنل فیلتر موبایل، جست‌وجوی گروه، نمایش همه، مقایسه (۲–۳ مدل) */
(() => {
  const page = document.querySelector('.shop-list'); if (!page) return;
  const form = page.querySelector('[data-facet-form]'), tools = page.querySelector('form.tools');
  const sidebar = page.querySelector('.facet-sidebar'), slot = page.querySelector('.sidebar-slot');
  const drawer = document.getElementById('mobile-filters'), drawerSlot = drawer.querySelector('.drawer-slot');
  const fa = n => Number(n).toLocaleString('fa');
  const norm = s => s.toLowerCase().replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/[۰-۹]/g, c => '۰۱۲۳۴۵۶۷۸۹'.indexOf(c)).replace(/[\s‌_-]/g, '');

  // ── فیلتر: هر تغییر → ارسال GET (صفحه از ۱ شروع می‌شود چون page در فرم نیست)
  function submitFilters() {
    const params = new URLSearchParams(); for (const [k, v] of new FormData(form)) if (String(v).trim() !== '') params.append(k, v);   // مقدار خالی (مثل حداقل ظرفیت) ارسال نمی‌شود
    const t = new FormData(tools); for (const [k, v] of t) if (!k.startsWith('f[') && !k.startsWith('r[') && v !== '') params.set(k, v);
    const url = location.pathname + (params.toString() ? '?' + params : '');
    sessionStorage.setItem('ario-focus', document.activeElement?.name ? document.activeElement.name + '|' + (document.activeElement.value || '') : '');
    location.href = url;
  }
  let timer; const later = () => { clearTimeout(timer); timer = setTimeout(submitFilters, 350); };
  page.addEventListener('change', e => { const el = e.target; if (el.closest('[data-facet-form]') && (el.type === 'checkbox')) submitFilters(); else if (el.closest('[data-facet-form]') && el.type === 'number') submitFilters(); else if (el.matches('.sort')) tools.submit(); });
  page.addEventListener('input', e => { if (e.target.matches('.facet-search')) filterOptions(e.target.closest('.facet-group'), e.target.value); });
  tools.addEventListener('submit', e => { e.preventDefault(); submitFilters(); });
  const f = sessionStorage.getItem('ario-focus'); sessionStorage.removeItem('ario-focus');
  if (f) { const [n, v] = f.split('|'); const el = [...page.querySelectorAll('input')].find(i => i.name === n && (i.type !== 'checkbox' || i.value === v)); el?.focus({ preventScroll: true }); }

  // ── گروه‌ها: جست‌وجو و «نمایش همه»
  function filterOptions(group, q) {
    const nq = norm(q); let any = false;
    group.querySelectorAll('.facet-options label').forEach(l => { const ok = !nq || norm(l.querySelector('span').textContent).includes(nq); l.hidden = !ok; if (ok) any = true; });
    const more = group.querySelector('[data-facet-more]'); if (more) more.hidden = !!nq;
  }
  page.addEventListener('click', e => {
    const more = e.target.closest('[data-facet-more]');
    if (more) { const g = more.closest('.facet-group'), open = more.dataset.open === '1'; g.querySelectorAll('.facet-hidden').forEach(l => l.hidden = open); more.dataset.open = open ? '0' : '1'; more.textContent = open ? 'نمایش همه (' + fa(more.dataset.all) + ')' : 'نمایش کمتر'; }
    const gm = e.target.closest('[data-groups-more]');
    if (gm) { const open = gm.dataset.open === '1'; document.querySelectorAll('.facet-extra').forEach(g => g.hidden = open); gm.dataset.open = open ? '0' : '1'; gm.textContent = open ? 'همهٔ گروه‌های فیلتر' : 'ویژگی‌های کمتر'; }
  });

  // ── پنل بازشوندهٔ سمت راست در موبایل: همان فرم به پنل منتقل می‌شود
  const opener = page.querySelector('[data-open-filters]'); let lastOpener = opener;
  opener.addEventListener('click', () => { drawerSlot.append(sidebar); drawer.showModal(); });
  const closeDrawer = () => { drawer.close(); };
  drawer.addEventListener('close', () => { slot.append(sidebar); lastOpener.focus(); });
  drawer.querySelectorAll('[data-close-filters]').forEach(b => b.addEventListener('click', closeDrawer));
  drawer.addEventListener('click', e => { if (e.target === drawer) closeDrawer(); });
  matchMedia('(min-width: 861px)').addEventListener('change', e => { if (e.matches && drawer.open) closeDrawer(); });

  // ── مقایسه
  const KEY = 'ario-compare'; const bar = page.querySelector('[data-compare-bar]');
  const status = bar.querySelector('[data-compare-status]'), open = bar.querySelector('[data-compare-open]'), clear = bar.querySelector('[data-compare-clear]');
  const dlg = document.getElementById('comparison'), body = dlg.querySelector('[data-compare-body]'), diff = dlg.querySelector('#differences');
  const load = () => { try { return JSON.parse(sessionStorage.getItem(KEY) || '[]'); } catch { return []; } };
  const save = a => { try { sessionStorage.setItem(KEY, JSON.stringify(a)); } catch { } };
  let sel = load();
  function update() {
    page.querySelectorAll('.pick').forEach(p => { p.checked = sel.some(s => s.id === p.value); p.disabled = !p.checked && sel.length >= 3; p.closest('label').classList.toggle('is-disabled', p.disabled); });
    bar.hidden = sel.length === 0; document.body.classList.toggle('has-compare', sel.length > 0);
    open.disabled = sel.length < 2;
    status.textContent = sel.length === 0 ? '' : sel.length === 1 ? 'یک مدل دیگر برای مقایسه انتخاب کنید' : fa(sel.length) + ' مدل انتخاب شده';
    if (sel.length === 3) status.textContent += ' (حداکثر)';
    save(sel);
  }
  page.addEventListener('change', e => { const p = e.target.closest('.pick'); if (!p) return; if (p.checked && sel.length < 3) sel.push({ id: p.value, title: p.dataset.title }); else sel = sel.filter(s => s.id !== p.value); update(); });
  clear.addEventListener('click', () => { sel = []; update(); });
  open.addEventListener('click', async () => {
    body.textContent = 'در حال بارگذاری…'; dlg.showModal();
    try { const r = await fetch((window.ARIO_BASE || '') + '/compare/?ids=' + sel.map(s => s.id).join(','), { headers: { Accept: 'text/html' } }); body.innerHTML = await r.text(); applyDiff(); } catch { body.textContent = 'بارگذاری مقایسه ممکن نشد. دوباره تلاش کنید.'; }
  });
  function applyDiff() { body.querySelectorAll('tr[data-same="1"]').forEach(tr => tr.hidden = diff.checked); }
  diff.addEventListener('change', applyDiff);
  dlg.querySelector('[data-close]').addEventListener('click', () => dlg.close());
  dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
  dlg.addEventListener('close', () => open.focus());        // برگشت فوکوس به دکمه مقایسه
  // انتخاب‌ها هنگام تغییر فیلتر/صفحه حفظ می‌شود (sessionStorage)؛ محصولی که دیگر عمومی نیست از جدول نمی‌آید
  update();

  // ── اسکرول پیوسته: همان کوئری و همان کارت (پاسخ ?_cards=1)؛ بدون JS لینک‌های صفحه‌بندی واقعی کار می‌کنند
  const sbox = page.querySelector('[data-scroll-status]'), sentinel = page.querySelector('[data-sentinel]'), units = page.querySelector('.units');
  if (sbox && units && sentinel && 'IntersectionObserver' in window) {
    const msg = sbox.querySelector('[data-scroll-msg]'), retry = sbox.querySelector('[data-scroll-retry]');
    const pager = page.querySelector('.list-pages');
    const first = +sbox.dataset.page, pages = +sbox.dataset.pages;
    const loaded = new Set([first]); let last = first, busy = false, failed = false, ctrl = null;
    const urlFor = n => { const u = new URL(location.href); u.searchParams.delete('_cards'); n > 1 ? u.searchParams.set('page', n) : u.searchParams.delete('page'); return u; };
    const say = (t, err) => { sbox.hidden = !t; msg.textContent = t || ''; retry.hidden = !err; };
    const mem = () => { try { history.replaceState({ ...history.state, arioScroll: { first: Math.min(first, history.state?.arioScroll?.first ?? first), last } }, ''); } catch { } };
    async function more() {
      if (busy || failed || last >= pages) return; busy = true;
      const n = last + 1; if (loaded.has(n)) { busy = false; return; }
      say('در حال بارگذاری مدل‌های بیشتر…'); ctrl = new AbortController();
      try {
        const u = urlFor(n); u.searchParams.set('_cards', '1');
        const r = await fetch(u, { headers: { Accept: 'application/json' }, signal: ctrl.signal });
        if (!r.ok) throw new Error(r.status);
        const d = await r.json();
        const have = new Set([...units.children].map(c => c.dataset.item));
        const tpl = document.createElement('template'); tpl.innerHTML = d.html;
        [...tpl.content.children].forEach(c => { if (!have.has(c.dataset.item)) units.append(c); });   // هر محصول فقط یک‌بار
        loaded.add(n); last = n; mem(); history.replaceState(history.state, '', urlFor(n));
        page.querySelector('.count').textContent = (units.children.length).toLocaleString('fa') + ' از ' + (+d.total).toLocaleString('fa') + ' محصول';
        update();
        say(last >= pages ? 'همهٔ مدل‌ها نمایش داده شد.' : '');
        if (last >= pages) { sentinel.hidden = true; obs.disconnect(); }
      } catch (e) {
        if (e.name === 'AbortError') { busy = false; return; }
        failed = true; const next = urlFor(n);
        say('بارگذاری مدل‌های بعدی انجام نشد. ', true);
        const a = document.createElement('a'); a.href = next.pathname + next.search; a.textContent = 'رفتن به صفحهٔ بعد'; msg.append(a);
      }
      busy = false;
      if (!failed && last < pages && sentinel.getBoundingClientRect().top < innerHeight + 200 && document.documentElement.scrollHeight > innerHeight * 1.2) obs2();
    }
    const obs2 = () => setTimeout(() => more(), 120);
    const obs = new IntersectionObserver(es => { if (es.some(e => e.isIntersecting)) more(); }, { rootMargin: '600px 0px' });
    retry.addEventListener('click', () => { failed = false; msg.textContent = ''; more(); });
    addEventListener('pagehide', () => ctrl?.abort());
    // بازگشت از صفحهٔ محصول: همان محدودهٔ باز‌شده و جای اسکرول بازیابی می‌شود
    const saved = history.state?.arioScroll;
    const fetchCards = async n => { const u = urlFor(n); u.searchParams.set('_cards', '1'); const r = await fetch(u, { headers: { Accept: 'application/json' } }); if (!r.ok) throw new Error(r.status); return (await r.json()).html; };
    (async () => {
      if (saved && history.scrollRestoration && (saved.first < first || saved.last > first)) {
        history.scrollRestoration = 'manual';
        try {
          // صفحه‌هایی که پیش از صفحهٔ فعلیِ نشانی بارگیری شده بودند، به ابتدای فهرست برمی‌گردند
          let before = ''; for (let n = saved.first; n < first; n++) { before += await fetchCards(n); loaded.add(n); }
          if (before) { const t = document.createElement('template'); t.innerHTML = before; const have = new Set([...units.children].map(c => c.dataset.item)); units.prepend(...[...t.content.children].filter(c => !have.has(c.dataset.item))); }
        } catch { }
        while (last < saved.last && !failed) { await more(); }
        scrollTo(0, history.state?.arioY || 0); update();
      }
      obs.observe(sentinel);
    })();
    addEventListener('scroll', () => { clearTimeout(window.__aY); window.__aY = setTimeout(() => { try { history.replaceState({ ...history.state, arioY: scrollY }, ''); } catch { } }, 150); }, { passive: true });
    if (pager) pager.setAttribute('data-keep', '');       // لینک‌های صفحه‌بندی برای صفحه‌کلید و حالت خطا باقی می‌مانند
  }
})();

/* ریل خانواده‌ها (اطلس): دکمه‌های قبلی/بعدی، راست‌به‌چپ */
document.addEventListener('click', e => {
  const b = e.target.closest('[data-rail]'); if (!b) return;
  const rail = document.getElementById(b.getAttribute('aria-controls')); if (!rail) return;
  const w = rail.clientWidth * 0.8, dir = b.dataset.rail === 'next' ? -1 : 1;
  rail.scrollBy({ left: dir * w, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
});
