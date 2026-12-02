for (const reader of document.querySelectorAll('.guide-reader')) {
  const button = reader.querySelector('button');
  const more = reader.querySelector('.guide-more');
  const body = reader.querySelector('.guide-body');
  const reduce = matchMedia('(prefers-reduced-motion: reduce)');
  let motion;
  reader.dataset.folded = '';
  more.hidden = true;
  button.parentElement.hidden = false;
  button.onclick = () => {
    const expand = more.hidden;
    const start = body.getBoundingClientRect().height;
    motion?.cancel();
    more.hidden = !expand;
    reader.toggleAttribute('data-folded', !expand);
    button.setAttribute('aria-expanded', String(expand));
    button.textContent = expand ? 'مشاهده کمتر' : 'مشاهده بیشتر';
    if (!reduce.matches && body.animate) {
      body.style.overflow = 'clip';
      motion = body.animate([{height:start+'px'},{height:body.offsetHeight+'px'}], {duration:280,easing:'ease-out'});
      motion.onfinish = () => { body.style.overflow = ''; };
    }
  };
}
