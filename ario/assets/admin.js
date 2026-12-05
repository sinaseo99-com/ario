(() => {
  const add = document.getElementById('add-attr');
  if (add) add.addEventListener('click', () => {
    const body = document.getElementById('attr-rows'); const last = body.lastElementChild; const n = body.children.length;
    const row = last.cloneNode(true);
    row.querySelectorAll('input').forEach(i => { i.name = i.name.replace(/\[\d+\]/, '[' + n + ']'); if (i.type === 'checkbox') i.checked = i.name.includes('visible'); else i.value = ''; });
    body.appendChild(row); row.querySelector('input').focus();
  });
  const go = document.getElementById('run-go');
  if (go) go.addEventListener('click', async () => {
    go.disabled = true; const bar = document.getElementById('run-bar'), text = document.getElementById('run-text');
    for (;;) {
      const fd = new FormData(); fd.append('run', go.dataset.run); fd.append('_csrf', go.dataset.csrf);
      let d; try { const r = await fetch((window.ARIO_BASE || '') + '/admin/import/run', { method: 'POST', body: fd, credentials: 'same-origin' }); d = await r.json(); } catch (e) { text.textContent = 'اتصال قطع شد؛ دوباره «ادامه» بزنید.'; go.disabled = false; return; }
      if (!d.ok) { text.textContent = d.message; go.disabled = false; return; }
      bar.max = d.total; bar.value = d.cursor; text.textContent = d.cursor + ' / ' + d.total;
      if (d.done) { location.reload(); return; }
    }
  });
})();

/* ویرایشگر تصویری سبک: عنوان، پیوند، فهرست، جدول، تصویر + حالت کد HTML. اگر کاربر چیزی را تغییر ندهد، همان HTML اصلی بدون هیچ تغییری ذخیره می‌شود. */
(() => {
  document.querySelectorAll('[data-wys]').forEach(box => {
    const bar = box.querySelector('.wys-bar'), area = box.querySelector('.wys-area'), src = box.querySelector('textarea'), form = box.closest('form');
    const original = src.value; let dirty = false, source = false;
    area.innerHTML = original;
    area.addEventListener('input', () => { dirty = true; });
    const cmd = (c, v) => { area.focus(); document.execCommand(c, false, v); dirty = true; };
    const safe = u => /^(https?:\/\/|\/|#|tel:|mailto:|\{\{[a-z0-9_]+\}\})/i.test(u.trim());
    const btn = (label, title, fn) => { const b = document.createElement('button'); b.type = 'button'; b.textContent = label; b.title = title; b.setAttribute('aria-label', title); b.addEventListener('mousedown', e => e.preventDefault()); b.addEventListener('click', fn); bar.appendChild(b); return b; };
    btn('P', 'پاراگراف', () => cmd('formatBlock', 'p')); btn('H2', 'عنوان بزرگ', () => cmd('formatBlock', 'h2')); btn('H3', 'عنوان کوچک', () => cmd('formatBlock', 'h3'));
    btn('B', 'ضخیم', () => cmd('bold')); btn('I', 'مورب', () => cmd('italic'));
    btn('پیوند', 'افزودن پیوند', () => { const u = prompt('نشانی پیوند (https://… یا /مسیر یا tel:…)'); if (u === null) return; if (!safe(u)) { alert('نشانی نامعتبر است.'); return; } cmd('createLink', u.trim()); });
    btn('حذف پیوند', 'حذف پیوند', () => cmd('unlink'));
    btn('• فهرست', 'فهرست نقطه‌ای', () => cmd('insertUnorderedList')); btn('۱. فهرست', 'فهرست شماره‌دار', () => cmd('insertOrderedList')); btn('نقل‌قول', 'نقل‌قول', () => cmd('formatBlock', 'blockquote'));
    btn('جدول', 'درج جدول', () => { const v = prompt('تعداد ردیف و ستون (مثلاً 3x2)', '3x2'); const m = /^(\d{1,2})\s*[x×]\s*(\d{1,2})$/i.exec(v || ''); if (!m) return; const r = +m[1], c = +m[2]; let t = '<table><tbody>'; for (let i = 0; i < r; i++) { t += '<tr>'; for (let j = 0; j < c; j++) t += (i === 0 ? '<th>عنوان</th>' : '<td>متن</td>'); t += '</tr>'; } cmd('insertHTML', t + '</tbody></table><p><br></p>'); });
    btn('تصویر', 'درج تصویر (مسیر از کتابخانه رسانه)', () => { const u = prompt('مسیر تصویر (از «رسانه»: مثل /uploads/2026/12/x.webp)'); if (!u) return; if (!/^(\/|https:\/\/)/.test(u.trim())) { alert('مسیر باید با / یا https:// شروع شود.'); return; } const alt = prompt('متن جایگزین تصویر') || ''; const img = document.createElement('img'); img.src = u.trim(); img.alt = alt; img.loading = 'lazy'; cmd('insertHTML', img.outerHTML); });
    btn('↶', 'برگرداندن', () => cmd('undo')); btn('↷', 'ازنو', () => cmd('redo')); btn('پاک‌سازی', 'پاک کردن قالب‌بندی', () => cmd('removeFormat'));
    const tog = btn('کد HTML', 'نمایش/پنهان‌کردن کد HTML', () => {
      source = !source;
      if (source) { if (dirty) src.value = area.innerHTML; src.hidden = false; area.hidden = true; tog.setAttribute('aria-pressed', 'true'); }
      else { area.innerHTML = src.value; src.hidden = true; area.hidden = false; tog.setAttribute('aria-pressed', 'false'); }
    });
    src.addEventListener('input', () => { dirty = true; });
    form.addEventListener('submit', () => { if (!source && dirty) src.value = area.innerHTML; });   // دست‌نخورده = HTML اصلی
    form.addEventListener('formdata', () => { if (!source && dirty) src.value = area.innerHTML; });
  });
})();
