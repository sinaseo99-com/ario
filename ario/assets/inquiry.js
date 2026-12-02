/* استعلام: یک دیالوگ مشترک؛ هر دکمه [data-inquire] محصول را مشخص می‌کند. ثبت واقعی در سرور؛ هر باز کردن یک کلید یکتا دارد. */
/* فرم‌های صفحه‌ای (خدمات، مشاوره، عاملیت، مشاوره صنعت): ثبت واقعی با کلید یکتا؛ موفقیت فقط پس از ذخیره در سرور نمایش داده می‌شود */
(() => {
  const fa = s => s.replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d));
  const newKey = () => (crypto.randomUUID ? crypto.randomUUID().replace(/-/g, '') : Math.random().toString(16).slice(2) + Date.now().toString(16));
  document.querySelectorAll('[data-service-form],[data-live-form]').forEach(f => {
    const out = f.querySelector('output'), btn = f.querySelector('button[type=submit]'); let busy = false; f.key.value = newKey();
    const bad = (m, el) => { out.className = 'bad'; out.textContent = m; if (el) { el.setAttribute('aria-invalid', 'true'); el.focus(); } };
    f.addEventListener('submit', async e => {
      e.preventDefault(); if (busy) return; f.querySelectorAll('[aria-invalid]').forEach(i => i.removeAttribute('aria-invalid'));
      if (!f.checkValidity()) { const first = f.querySelector(':invalid'); if (first && first.name !== 'mobile') { bad('فیلدهای ضروری را کامل کنید.', first); return; } }
      if (!/^(?:\+?98|0)?9\d{9}$/.test(fa(f.mobile.value.trim()).replace(/[\s\-]/g, ''))) return bad('شماره موبایل معتبر نیست (نمونه: 09123456789).', f.mobile);
      busy = true; btn.disabled = true; out.className = ''; out.textContent = 'در حال ثبت…';
      try {
        const r = await fetch(f.action, { method: 'POST', headers: { Accept: 'application/json' }, body: new FormData(f), credentials: 'same-origin' }); const d = await r.json().catch(() => ({}));
        if (r.ok && d.ok) { out.className = 'ok'; out.textContent = d.message + (d.ref ? ' کد پیگیری: ' + d.ref : ''); f.querySelectorAll('input:not([type=hidden]),textarea,select,button').forEach(i => i.disabled = true); }
        else { out.className = 'bad'; out.textContent = d.message || 'ثبت انجام نشد.'; for (const k of Object.keys(d.fields || {})) f.querySelector('[name=' + k + ']')?.setAttribute('aria-invalid', 'true'); btn.disabled = false; }
      } catch { out.className = 'bad'; out.textContent = 'اتصال برقرار نشد. دوباره بزنید؛ درخواست تکراری ثبت نمی‌شود.'; btn.disabled = false; } finally { busy = false; }
    });
  });
  /* کارت‌های «نوع خدمت»: انتخاب کارت، نوع خدمت فرم را تعیین می‌کند */
  const sel = document.querySelector('[data-live-form=service] select[name=service]');
  if (sel) {
    const pick = t => { const o = [...sel.options].find(x => x.textContent.trim() === t.trim()); if (o) sel.value = o.value || o.textContent; };
    document.querySelectorAll('.seven-cards a[href="#request"]').forEach(a => a.addEventListener('click', () => { pick(a.querySelector('h3')?.textContent || ''); setTimeout(() => sel.focus({ preventScroll: true }), 400); }));
    const want = new URLSearchParams(location.search).get('service'); if (want) pick(want);
  }
})();

(() => {
  const dialog = document.getElementById('inquiry-dialog'); if (!dialog) return;
  const form = dialog.querySelector('form'), out = form.querySelector('output'), submit = form.querySelector('button[type=submit]');
  const faDigits = s => s.replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d));
  let busy = false, opener = null;
  const key = () => (crypto.randomUUID ? crypto.randomUUID().replace(/-/g, '') : Math.random().toString(16).slice(2) + Date.now().toString(16));
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-inquire]'); if (!b) return;
    opener = b; form.product.value = b.dataset.product; form.key.value = key();
    dialog.querySelector('[data-context]').textContent = (b.dataset.title || '') + (b.dataset.brand ? ' · برند ' + b.dataset.brand : '');
    out.textContent = ''; out.className = ''; form.querySelectorAll('input:not([type=hidden]),textarea,button[type=submit]').forEach(i => i.disabled = false);
    form.querySelectorAll('[aria-invalid]').forEach(i => i.removeAttribute('aria-invalid'));
    dialog.showModal(); form.name.focus();
  });
  dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', e => { if (e.target === dialog) dialog.close(); });
  dialog.addEventListener('close', () => opener?.focus());
  form.addEventListener('submit', async e => {
    e.preventDefault(); if (busy) return;
    form.querySelectorAll('[aria-invalid]').forEach(i => i.removeAttribute('aria-invalid'));
    const name = form.name.value.trim(), mobile = faDigits(form.mobile.value.trim()).replace(/[\s\-]/g, '');
    if (name.length < 2) { form.name.setAttribute('aria-invalid', 'true'); out.className = 'bad'; out.textContent = 'نام را بنویسید.'; form.name.focus(); return; }
    if (!/^(?:\+?98|0)?9\d{9}$/.test(mobile)) { form.mobile.setAttribute('aria-invalid', 'true'); out.className = 'bad'; out.textContent = 'شماره موبایل معتبر نیست (نمونه: 09123456789).'; form.mobile.focus(); return; }
    busy = true; submit.disabled = true; out.className = ''; out.textContent = 'در حال ثبت…';
    try {
      const res = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json' }, body: new FormData(form), credentials: 'same-origin' });
      const data = await res.json().catch(() => ({}));
      if (res.ok && data.ok) { out.className = 'ok'; out.textContent = data.message + (data.ref ? ' کد پیگیری: ' + data.ref : ''); form.querySelectorAll('input:not([type=hidden]),textarea,button[type=submit]').forEach(i => i.disabled = true); }
      else { out.className = 'bad'; out.textContent = data.message || 'ثبت انجام نشد. دوباره تلاش کنید.'; for (const k of Object.keys(data.fields || {})) form.querySelector('[name=' + k + ']')?.setAttribute('aria-invalid', 'true'); submit.disabled = false; }
    } catch { out.className = 'bad'; out.textContent = 'اتصال برقرار نشد. دوباره «ثبت درخواست» را بزنید؛ درخواست تکراری ثبت نمی‌شود.'; submit.disabled = false; }
    finally { busy = false; }
  });
})();
