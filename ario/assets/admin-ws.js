/* پنل آریو — فضای کار: منوی اقدام، انتخاب گروهی، برگه‌ها، جست‌وجوی دسته، جدول‌های موبایل. بدون وابستگی؛ بدون JS همهٔ فرم‌ها و پیوندها کار می‌کنند. */
(() => {
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const fa = n => String(n).replace(/\d/g, d => '۰۱۲۳۴۵۶۷۸۹'[d]);

  // منوهای بازشو (اقدام ردیف، ستون‌ها): Escape می‌بندد و فوکوس به دکمهٔ منو برمی‌گردد؛ کلیک بیرون هم می‌بندد
  const pops = () => $$('details.rowmenu[open], details.colset[open]');
  document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    const open = pops(); if (!open.length) return;
    const d = open.find(x => x.contains(document.activeElement)) || open[0];
    d.open = false; const s = d.querySelector('summary'); if (s) s.focus(); e.preventDefault();
  });
  document.addEventListener('click', e => { pops().forEach(d => { if (!d.contains(e.target)) d.open = false; }); });
  document.addEventListener('toggle', e => { const t = e.target; if (t.matches && t.matches('details.rowmenu, details.colset') && t.open) pops().forEach(d => { if (d !== t) d.open = false; }); }, true);
  // حرکت با پیکان‌ها داخل منوی اقدام
  document.addEventListener('keydown', e => {
    if (!['ArrowDown', 'ArrowUp'].includes(e.key)) return;
    const pop = e.target.closest && e.target.closest('.menu-pop'); const sum = e.target.matches && e.target.matches('details.rowmenu > summary') ? e.target : null;
    const d = (pop || sum || {}).closest ? (pop || sum).closest('details.rowmenu') : null; if (!d) return;
    const items = $$('.menu-pop a', d); if (!items.length) return;
    if (sum && !d.open) { d.open = true; }
    const i = items.indexOf(document.activeElement); const n = e.key === 'ArrowDown' ? (i + 1) % items.length : (i <= 0 ? items.length - 1 : i - 1);
    items[n].focus(); e.preventDefault();
  });

  // انتخاب سطرها و اقدام گروهی با شمار دقیق
  $$('form[data-bulk]').forEach(f => {
    const bar = f.querySelector('[data-selbar]'), cnt = f.querySelector('[data-selcount]'), all = f.querySelector('[data-selall]');
    const boxes = () => $$('[data-sel]', f); const upd = () => { const n = boxes().filter(b => b.checked).length; if (bar) bar.hidden = n === 0; if (cnt) cnt.textContent = fa(n); if (all) { all.checked = n > 0 && n === boxes().length; all.indeterminate = n > 0 && n < boxes().length; } };
    if (all) all.addEventListener('change', () => { boxes().forEach(b => b.checked = all.checked); upd(); });
    f.addEventListener('change', e => { if (e.target.matches('[data-sel]')) upd(); });
    f.addEventListener('submit', e => {
      const sel = f.querySelector('select[name=bulk]'); const n = boxes().filter(b => b.checked).length;
      if (!sel || !sel.value) { e.preventDefault(); alert('نخست یک اقدام گروهی را انتخاب کنید.'); return; }
      if (!n) { e.preventDefault(); alert('هیچ موردی انتخاب نشده است.'); return; }
      if (!confirm('اقدام «' + sel.options[sel.selectedIndex].text + '» روی ' + fa(n) + ' مورد اجرا شود؟')) e.preventDefault();
    });
    upd();
  });

  // برگه‌های ویرایشگر: همهٔ بخش‌ها در همان فرم می‌مانند، فقط پنهان می‌شوند؛ بنابراین تعویض برگه هیچ مقداری را پاک نمی‌کند
  $$('[data-tabs]').forEach(root => {
    const btns = $$('[role=tab]', root), panes = $$('[role=tabpanel]', root.closest('form') || document);
    const show = (id, focus) => {
      btns.forEach(b => { const on = b.dataset.tab === id; b.classList.toggle('active', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); b.tabIndex = on ? 0 : -1; if (on && focus) b.focus(); });
      panes.forEach(p => { p.hidden = p.dataset.pane !== id; });
      try { history.replaceState(null, '', '#' + id); } catch (e) {}
    };
    btns.forEach((b, i) => {
      b.addEventListener('click', () => show(b.dataset.tab, false));
      b.addEventListener('keydown', e => { if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') { const n = (i + (e.key === 'ArrowLeft' ? 1 : -1) + btns.length) % btns.length; show(btns[n].dataset.tab, true); e.preventDefault(); } });
    });
    const h = location.hash.slice(1); show(btns.some(b => b.dataset.tab === h) ? h : btns[0].dataset.tab, false);
    // اگر فیلد نامعتبر در برگهٔ پنهان باشد، همان برگه باز شود
    const form = root.closest('form'); if (form) form.addEventListener('invalid', e => { const p = e.target.closest('[role=tabpanel]'); if (p && p.hidden) show(p.dataset.pane, false); }, true);
  });

  // جست‌وجوی دسته‌ها + برچسب‌های انتخاب‌شده + یک دستهٔ اصلی
  $$('[data-catbox]').forEach(box => {
    const q = box.querySelector('input[type=search]'), rows = $$('.cat-row', box), chips = (box.closest('fieldset') || box).querySelector('.chips');
    const render = () => {
      if (!chips) return; chips.textContent = '';
      let prim = rows.find(r => r.querySelector('input[type=radio]').checked && r.querySelector('input[type=checkbox]').checked);
      rows.filter(r => r.querySelector('input[type=checkbox]').checked).forEach(r => { const s = document.createElement('span'); s.className = 'chip-sel' + (r === prim ? ' primary-cat' : ''); s.textContent = r.dataset.title + (r === prim ? ' (اصلی)' : ''); chips.appendChild(s); });
      if (!chips.children.length) { const s = document.createElement('small'); s.textContent = 'هنوز دسته‌ای انتخاب نشده است.'; chips.appendChild(s); }
    };
    if (q) q.addEventListener('input', () => { const t = q.value.trim().toLowerCase().replace(/ي/g, 'ی').replace(/ك/g, 'ک'); rows.forEach(r => { r.hidden = t !== '' && !r.dataset.title.toLowerCase().replace(/ي/g, 'ی').replace(/ك/g, 'ک').includes(t); }); });
    box.addEventListener('change', e => {
      const r = e.target.closest('.cat-row'); if (!r) return;
      const cb = r.querySelector('input[type=checkbox]'), rd = r.querySelector('input[type=radio]');
      if (e.target === rd) cb.checked = true;
      if (e.target === cb && !cb.checked && rd.checked) { rd.checked = false; const first = rows.find(x => x.querySelector('input[type=checkbox]').checked); if (first) first.querySelector('input[type=radio]').checked = true; }
      if (e.target === cb && cb.checked && !rows.some(x => x.querySelector('input[type=radio]').checked)) rd.checked = true;
      render();
    });
    render();
  });

  // حذف ردیف مشخصه: ردیف را خالی و پنهان می‌کند (سرور ردیف خالی را حذف می‌کند)
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-clear-row]'); if (!b) return;
    const tr = b.closest('tr'); if (!tr) return;
    tr.querySelectorAll('input:not([type=checkbox])').forEach(i => i.value = ''); tr.hidden = true;
    const n = document.querySelector('[data-attr-note]'); if (n) n.textContent = 'ردیف حذف شد؛ با «ذخیره» نهایی می‌شود.';
  });

  // جدول‌های قدیمی بدون فهرست مشترک: نام فیلد برای کارت‌شدن در موبایل
  $$('.adm table:not(.inventory)').forEach(t => {
    const hs = $$('thead th', t).map(th => th.textContent.trim()); if (!hs.length) return;
    t.classList.add('cardify'); $$('tbody tr', t).forEach(tr => $$(':scope > td', tr).forEach((td, i) => { if (hs[i] && !td.dataset.label) td.dataset.label = hs[i]; }));
  });

  // جابه‌جایی بالا/پایین آیتم‌ها (منو و فوتر): با صفحه‌کلید و موبایل؛ ترتیب در فیلد پنهان `ord` نوشته می‌شود
  $$('[data-sortlist]').forEach(list => {
    const items = () => $$(':scope > li', list).filter(li => li.querySelector('[data-move]'));
    const renum = () => items().forEach((li, i) => { const f = li.querySelector('input[name$="[position]"]'); if (f) f.value = String((i + 1) * 10); });
    list.addEventListener('click', e => {
      const b = e.target.closest('[data-move]'); if (!b) return; const li = b.closest('li'); const up = b.dataset.move === 'up';
      const sib = up ? li.previousElementSibling : li.nextElementSibling; if (!sib) return;
      up ? list.insertBefore(li, sib) : list.insertBefore(sib, li); renum(); b.focus();
      const live = document.getElementById('live'); if (live) live.textContent = 'آیتم جابه‌جا شد؛ برای ثبت، «ذخیره» را بزنید.';
    });
  });
  // دروازهٔ تأیید: دکمه تا تیک‌خوردن چک‌باکس غیرفعال است
  $$('[data-gate]').forEach(cb => { const btn = document.querySelector(cb.dataset.gate); if (!btn) return; const sync = () => { btn.disabled = !cb.checked; }; cb.addEventListener('change', sync); sync(); });
  // فرم‌های قدیمی (box): دکمهٔ ذخیرهٔ پایانی در یک نوار چسبیده به پایین قرار می‌گیرد تا همیشه در دید باشد
  $$('form.box:not(.editor):not([data-nosticky])').forEach(f => {
    const last = f.lastElementChild; if (!last || last.tagName !== 'BUTTON' || last.type === 'button' || last.closest('.stickysave')) return;
    const bar = document.createElement('div'); bar.className = 'stickysave'; f.appendChild(bar); bar.appendChild(last);
    const note = document.createElement('small'); note.className = 'meta'; note.setAttribute('role', 'status'); bar.appendChild(note);
    f.addEventListener('input', () => { note.textContent = 'تغییر ذخیره‌نشده دارید.'; }, { once: true });
  });
})();

// نشانگر تغییر ذخیره‌نشده در فرم‌های ویرایشگر
(() => {
  document.querySelectorAll('form.editor').forEach(f => {
    const n = f.querySelector('[data-dirty]'); if (!n) return;
    const on = () => { n.hidden = false; };
    f.addEventListener('input', on); f.addEventListener('change', on); f.addEventListener('submit', () => { n.hidden = true; });
  });
})();

/* ویرایشگر سایت: باز/بستن همهٔ بخش‌ها، و باز شدن بخش دارای فیلد نامعتبر */
(function(){
  document.addEventListener('click',function(e){var b=e.target.closest('[data-sec-all]');if(!b)return;var d=[].slice.call(document.querySelectorAll('#sections details.mi'));var any=d.some(function(x){return !x.open});d.forEach(function(x){x.open=any});});
  document.addEventListener('invalid',function(e){var d=e.target.closest&&e.target.closest('details');if(d&&!d.open)d.open=true;},true);
})();
