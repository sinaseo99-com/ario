(() => {
  const filters = document.querySelector('.catalog-filter');
  const cards = [...document.querySelectorAll('.product')];
  const motion = matchMedia('(prefers-reduced-motion: no-preference)');
  filters.addEventListener('click', event => {
    const choice = event.target.closest('[data-family-filter]');
    if (!choice) return;
    filters.querySelectorAll('button').forEach(button => button.setAttribute('aria-pressed', String(button === choice)));
    const family = choice.dataset.familyFilter;
    const shown = cards.filter(card => {
      card.hidden = family !== 'all' && family !== card.dataset.family;
      return !card.hidden;
    });
    filters.querySelector('output').textContent = new Intl.NumberFormat('fa').format(shown.length) + ' دستگاه';
    if (motion.matches) shown.forEach((card, index) => card.animate([{opacity:.4,transform:'translateY(9px)'},{opacity:1,transform:'none'}],{duration:300,delay:Math.min(index,4)*35}));
  });
  if ('IntersectionObserver' in window && motion.matches) {
    const observer = new IntersectionObserver(entries => entries.forEach(entry => {
      if (!entry.isIntersecting) return;
      entry.target.animate([{opacity:.55,transform:'translateY(14px)'},{opacity:1,transform:'none'}],{duration:480,easing:'ease-out'});
      observer.unobserve(entry.target);
    }),{threshold:.12});
    document.querySelectorAll('.videos article,.news article,.categories a').forEach(el => observer.observe(el));
  }
})();
