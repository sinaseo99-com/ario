/* فرم استعلام محصول: دیالوگ + ارسال با fetch + ضد ارسال تکراری (کلید ثابت برای هر باز کردن فرم) */
(() => {
  const dialog = document.querySelector('#lead');
  const open = document.querySelector('#inquire');
  if (!dialog || !open) return;
  const form = dialog.querySelector('form');
  const out = form.querySelector('output');
  const submit = form.querySelector('button[type=submit]');
  const faDigits = s => s.replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d));
  let busy = false;

  open.addEventListener('click', () => {
    out.textContent = ''; out.className = '';
    if (typeof dialog.showModal === 'function') dialog.showModal(); else dialog.setAttribute('open', '');
    form.querySelector('[name=name]').focus();
  });
  dialog.querySelector('.dismiss').addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', e => { if (e.target === dialog) dialog.close(); });

  const clear = () => form.querySelectorAll('[aria-invalid]').forEach(i => i.removeAttribute('aria-invalid'));
  form.addEventListener('submit', async e => {
    e.preventDefault();
    if (busy) return;                      // دوبار کلیک: فقط یک درخواست در جریان
    clear();
    const name = form.name.value.trim(), mobile = faDigits(form.mobile.value.trim());
    if (name.length < 2) { form.name.setAttribute('aria-invalid', 'true'); out.className = 'bad'; out.textContent = 'نام را بنویسید.'; form.name.focus(); return; }
    if (!/^(?:\+?98|0)?9\d{9}$/.test(mobile.replace(/[\s\-]/g, ''))) { form.mobile.setAttribute('aria-invalid', 'true'); out.className = 'bad'; out.textContent = 'شماره موبایل معتبر نیست (نمونه: 09123456789).'; form.mobile.focus(); return; }
    busy = true; submit.disabled = true; out.className = ''; out.textContent = 'در حال ثبت…';
    try {
      const res = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json' }, body: new FormData(form), credentials: 'same-origin' });
      const data = await res.json().catch(() => ({}));
      if (res.ok && data.ok) {
        out.className = 'ok'; out.textContent = data.message + (data.ref ? ' کد پیگیری: ' + data.ref : '');
        form.querySelectorAll('input:not([type=hidden]),button[type=submit]').forEach(i => i.disabled = true);
      } else {
        out.className = 'bad'; out.textContent = data.message || 'ثبت انجام نشد. دوباره تلاش کنید.';
        for (const k of Object.keys(data.fields || {})) { const f = form.querySelector('[name=' + k + ']'); if (f) f.setAttribute('aria-invalid', 'true'); }
        submit.disabled = false;
      }
    } catch (err) {                          // قطع اتصال: کلید idempotency همان می‌ماند، تلاش دوباره لید تکراری نمی‌سازد
      out.className = 'bad'; out.textContent = 'اتصال برقرار نشد. دوباره «ثبت درخواست» را بزنید؛ درخواست تکراری ثبت نمی‌شود.';
      submit.disabled = false;
    } finally { busy = false; }
  });
})();
