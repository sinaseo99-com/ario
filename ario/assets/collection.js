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
})();
