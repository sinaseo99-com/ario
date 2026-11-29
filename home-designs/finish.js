(() => {
  const gallery = document.querySelector('.medallions');
  const dialog = document.querySelector('#credential');
  const picture = dialog.querySelector('img');
  const official = dialog.querySelector('.cred-link');
  gallery.addEventListener('click', event => {
    const medal = event.target.closest('.medal');
    if (!medal || event.ctrlKey || event.metaKey || event.shiftKey || typeof dialog.showModal !== 'function') return;
    event.preventDefault();
    picture.src = medal.href;
    picture.alt = medal.dataset.label;
    dialog.querySelector('h2').textContent = medal.dataset.label;
    official.hidden = !medal.dataset.verify;
    if (medal.dataset.verify) official.href = medal.dataset.verify;
    else official.removeAttribute('href');
    dialog.showModal();
  });
  dialog.addEventListener('click', event => {
    const box = dialog.getBoundingClientRect();
    if (event.target === dialog && (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom)) dialog.close();
  });

  const rail = document.querySelector('#showcase');
  const stage = rail.closest('section');
  const toggle = document.querySelector('#rotation');
  const motion = matchMedia('(prefers-reduced-motion: reduce)');
  let enabled = !motion.matches;
  let visible = true;
  let timer;
  function schedule() {
    clearTimeout(timer);
    if (!enabled || !visible || document.hidden || (matchMedia('(hover: hover)').matches && stage.matches(':hover')) || stage.contains(document.activeElement)) return;
    timer = setTimeout(() => {
      const position = rail.getBoundingClientRect().right;
      const slides = [...rail.children];
      const distances = slides.map(el => Math.abs(el.getBoundingClientRect().right - position));
      const next = slides[(distances.indexOf(Math.min(...distances)) + 1) % slides.length];
      rail.scrollBy({left:next.getBoundingClientRect().right-position,behavior:motion.matches?'instant':'smooth'});
      schedule();
    }, 6500);
  }
  function update() {
    toggle.textContent = enabled ? 'توقف پخش خودکار' : 'شروع پخش خودکار';
    schedule();
  }
  toggle.onclick = () => { enabled = !enabled; update(); };
  motion.addEventListener('change', () => {enabled = !motion.matches;update();});
  ['pointerenter','pointerleave','focusin','touchend'].forEach(name => stage.addEventListener(name,schedule));
  stage.addEventListener('focusout',() => requestAnimationFrame(schedule));
  stage.addEventListener('touchstart',() => clearTimeout(timer),{passive:true});
  document.addEventListener('visibilitychange',schedule);
  if ('IntersectionObserver' in window) new IntersectionObserver(([entry]) => {visible=entry.isIntersecting;schedule();},{threshold:.15}).observe(rail);
  update();
})();
