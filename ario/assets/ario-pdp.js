/* PDP: گالری و بزرگ‌نمایی، پخش ویدئو در همان قاب، «مشاهده بیشتر»، نوار بخش‌های چسبنده با نشانگر بخش فعال، فرم نظر/پرسش */
(() => {
  const root = document.querySelector('.pdp'); if (!root) return;
  const stage = root.querySelector('[data-stage]'), img = root.querySelector('[data-stage-img]'), hero = root.querySelector('[data-stage-video]');
  const zoom = document.getElementById('pdp-zoom');
  const views = root.querySelector('.pdp-views');
  const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;

  // ── ویدئو
  function stopAll() { root.querySelectorAll('.player iframe').forEach(f => { const host = f.parentElement; f.remove(); host.querySelector('.watch')?.removeAttribute('hidden'); }); }
  function play(host) {
    stopAll();
    const src = host.dataset.embed; if (!src) return;
    const f = document.createElement('iframe'); f.title = host.dataset.title || 'ویدئو';
    f.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen'; f.allowFullscreen = true; f.referrerPolicy = 'strict-origin-when-cross-origin'; f.src = src;
    host.querySelector('.watch')?.setAttribute('hidden', ''); host.prepend(f);
  }
  root.querySelectorAll('.watch').forEach(b => b.addEventListener('click', () => play(b.closest('.player'))));

  // ── گالری: کلیک روی تصویر کوچک عکس را عوض می‌کند؛ کلیک روی «ویدئو» همان‌جا جای عکس پخش می‌شود
  function setPressed(btn) { views?.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', String(b === btn))); }
  views?.addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    setPressed(b);
    if (b.hasAttribute('data-video')) { stage.hidden = true; hero.hidden = false; play(hero.querySelector('.player')); return; }
    stopAll(); if (hero) hero.hidden = true; stage.hidden = false;
    if (b.dataset.viewSrc && img) { img.src = b.dataset.viewSrc; if (b.dataset.viewAlt) img.alt = b.dataset.viewAlt; }
    const w = img?.parentElement;
    if (w) { w.style.setProperty('--origin', b.dataset.viewOrigin || '50% 50%'); w.style.setProperty('--zoom', b.dataset.viewZoom || '1'); }
  });
  stage?.addEventListener('click', () => { if (zoom) { const z = zoom.querySelector('[data-zoom-img]'); if (z && img) z.src = img.src; zoom.showModal(); } });
  zoom?.addEventListener('click', e => { if (e.target === zoom) zoom.close(); });

  // ── مشاهده بیشتر: متن تمام‌عرض، محوشدگی ملایم؛ دکمه زیر متن می‌ماند و پس از باز شدن زیر انتهای متن کامل است
  root.querySelectorAll('[data-readmore]').forEach(box => {
    const win = box.querySelector('.readmore-window'), rule = box.querySelector('.readmore-rule'), btn = rule.querySelector('button'), label = btn.querySelector('span');
    function measure() {
      const collapsed = box.dataset.expanded === 'false';
      if (collapsed) { const full = win.firstElementChild.scrollHeight; rule.hidden = full <= win.clientHeight + 6; if (rule.hidden) box.dataset.expanded = 'true'; }
    }
    btn.addEventListener('click', () => {
      const open = box.dataset.expanded === 'false'; box.dataset.expanded = open ? 'true' : 'false';
      btn.setAttribute('aria-expanded', String(open)); label.textContent = open ? 'مشاهده کمتر' : 'مشاهده بیشتر';
      if (open) win.style.height = 'auto'; else { win.style.height = ''; box.scrollIntoView({ block: 'nearest' }); }
    });
    measure(); window.addEventListener('resize', measure);
    document.fonts?.ready.then(measure);
  });

  // ── نوار بخش‌ها: چسبنده (CSS)، بخش فعال با اسکرول مشخص می‌شود و لینک‌ها با افست نوار اسکرول می‌کنند
  const nav = root.querySelector('[data-pdp-nav]');
  if (nav && !nav.closest('[data-pdp-tabs]')) {
    const links = [...nav.querySelectorAll('a')], secs = links.map(a => document.querySelector(a.hash));
    const offset = () => nav.getBoundingClientRect().height + 6;
    links.forEach((a, i) => a.addEventListener('click', e => { e.preventDefault(); const y = secs[i].getBoundingClientRect().top + scrollY - offset(); scrollTo({ top: y, behavior: reduced ? 'auto' : 'smooth' }); history.replaceState(null, '', a.hash); secs[i].setAttribute('tabindex', '-1'); secs[i].focus({ preventScroll: true }); }));
    function spy() {
      let cur = 0; secs.forEach((s, i) => { if (s.getBoundingClientRect().top - offset() - 8 <= 0) cur = i; });
      links.forEach((a, i) => { a.toggleAttribute('aria-current', i === cur); if (i === cur) a.setAttribute('aria-current', 'location'); });
    }
    let tick = false; addEventListener('scroll', () => { if (!tick) { tick = true; requestAnimationFrame(() => { spy(); tick = false; }); } }, { passive: true }); spy();
    nav.style.scrollMarginTop = '0';
  }

  // ── دکمه استعلام شناور موبایل: وقتی دکمه اصلی دیده می‌شود پنهان است
  const main = root.querySelector('#inquire'), mob = root.querySelector('.quote-mobile');
  if (main && mob && 'IntersectionObserver' in window) {
    const io = new IntersectionObserver(([en]) => { mob.hidden = en.isIntersecting; }); io.observe(main);
    // هنگام رسیدن به محصولات مشابه/فوتر هم نباید روی محتوا بیفتد
    const tail = root.querySelector('.pdp-related'); if (tail) new IntersectionObserver(([en]) => { if (en.isIntersecting) mob.hidden = true; }).observe(tail);
  }

  // ── نظر/پرسش
  root.querySelectorAll('[data-feedback]').forEach(f => f.addEventListener('submit', async e => {
    e.preventDefault(); const out = f.querySelector('output'), b = f.querySelector('button[type=submit]'); b.disabled = true; out.textContent = 'در حال ارسال…';
    try { const r = await fetch(f.action, { method: 'POST', body: new FormData(f), headers: { Accept: 'application/json' } }); const d = await r.json(); out.textContent = d.message; if (d.ok) f.querySelector('textarea').value = ''; }
    catch { out.textContent = 'ارسال انجام نشد؛ دوباره تلاش کنید.'; } finally { b.disabled = false; }
  }));
})();
