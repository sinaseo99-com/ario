/* مجلهٔ آریو: بهبود تدریجی. بدون جاوااسکریپت هم همهٔ محتوا، جست‌وجو، صفحه‌بندی و فرم‌ها کار می‌کنند. */
(() => {
  'use strict';
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  // تصویر خراب → آیکن جایگزین کارت (بدون پنهان‌کردن متن)
  const fallback = img => { if (img.matches('.mag-real')) img.hidden = true; };
  document.addEventListener('error', e => { if (e.target instanceof HTMLImageElement) fallback(e.target); }, true);
  document.querySelectorAll('.mag-real').forEach(img => { if (img.complete && !img.naturalWidth) fallback(img); });

  // کپی پیوند
  document.querySelectorAll('[data-copy]').forEach(btn => btn.addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(btn.dataset.copy); btn.textContent = 'کپی شد'; setTimeout(() => { btn.textContent = 'کپی لینک'; }, 2200); }
    catch { const i = document.createElement('input'); i.value = btn.dataset.copy; i.readOnly = true; i.setAttribute('aria-label', 'لینک مقاله'); btn.after(i); i.select(); btn.hidden = true; }
  }));

  // ستون کناری مقاله: ارتفاع برای چسبندگی تا پایان متن
  const rail = document.querySelector('.story-grid > .story-rail');
  if (rail) {
    const size = () => rail.style.setProperty('--rail-height', rail.offsetHeight + 'px');
    size();
    if ('ResizeObserver' in window) new ResizeObserver(size).observe(rail); else addEventListener('resize', size);
  }
  // نوار پیشرفت و بخش جاری فهرست مطالب
  const reader = document.querySelector('.story-layout .reader-body');
  if (reader) {
    const bar = document.querySelector('.mag-progress');
    const links = [...document.querySelectorAll('.story-rail .pub-links a[href^="#"]')];
    const heads = links.map(a => document.getElementById(decodeURIComponent(a.hash.slice(1))));
    let queued = false;
    const update = () => {
      const box = reader.getBoundingClientRect();
      if (bar) bar.style.transform = 'scaleX(' + Math.max(0, Math.min(1, (110 - box.top) / Math.max(1, box.height - innerHeight + 110))) + ')';
      let active = -1;
      heads.forEach((h, i) => { if (h && h.getBoundingClientRect().top < 145) active = i; });
      links.forEach((a, i) => i === active ? a.setAttribute('aria-current', 'location') : a.removeAttribute('aria-current'));
      queued = false;
    };
    addEventListener('scroll', () => { if (!queued) { queued = true; requestAnimationFrame(update); } }, { passive: true });
    update();
    if (matchMedia('(max-width:800px)').matches) document.querySelector('.story-rail .contents')?.removeAttribute('open');
  }

  // ورود نرم بخش‌ها (فقط وقتی کاهش حرکت روشن نیست؛ محتوا بدون JS دیده می‌شود)
  if ('IntersectionObserver' in window && !reduce) {
    const io = new IntersectionObserver(es => es.forEach(en => { if (en.isIntersecting) { en.target.classList.add('journal-enter'); io.unobserve(en.target); } }), { threshold: 0.04 });
    document.querySelectorAll('.zs-head,.zs-grid>.ztile,.mag-toolbar,.story-summary,.journal-catalog-banner,.mag-notes').forEach(el => io.observe(el));
  }

  // ثبت دیدگاه بدون بارگذاری مجدد (در صورت خطای شبکه، ارسال عادی فرم کار می‌کند)
  const form = document.querySelector('[data-comment-form]');
  if (form) {
    const status = form.querySelector('[data-comment-status]');
    form.addEventListener('submit', async ev => {
      if (!form.reportValidity()) return;
      ev.preventDefault();
      const btn = form.querySelector('button[type=submit]'); btn.disabled = true;
      status.className = 'form-note'; status.textContent = 'در حال ارسال…';
      try {
        const r = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const j = await r.json();
        status.className = 'form-note ' + (j.ok ? 'ok' : 'err'); status.setAttribute('role', j.ok ? 'status' : 'alert'); status.textContent = j.message;
        if (j.ok) form.reset();
      } catch { form.submit(); return; }
      btn.disabled = false;
    });
  }
})();
