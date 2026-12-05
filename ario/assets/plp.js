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
})();
