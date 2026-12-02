(() => {
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  if (!Element.prototype.animate || !('IntersectionObserver' in window)) return;
  const running = new Set();
  const ease = 'cubic-bezier(.16,.76,.22,1)';
  function enter(element, frames, duration, delay = 0) {
    if (reduced.matches || !element) return;
    const animation = element.animate(frames, {duration, delay, easing:ease, fill:'backwards'});
    running.add(animation);
    animation.finished.then(() => running.delete(animation), () => running.delete(animation));
  }
  reduced.addEventListener('change', () => {
    if (reduced.matches) for (const animation of running) animation.cancel();
  });
  const lift = [
    {opacity:.15, transform:'translateY(25px) scale(.978)'},
    {opacity:1, transform:'translateY(0) scale(1)'}
  ];
  const slide = [{opacity:.2,transform:'translateX(22px)'},{opacity:1,transform:'none'}];
  const photo = [
    {opacity:.5,clipPath:'inset(0 0 0 12% round 18px)',transform:'scale(.975)'},
    {opacity:1,clipPath:'inset(0 0 0 0 round 18px)',transform:'scale(1)'}
  ];
  const cardSelector = '.unit,.product,.routes>a,.brands>a,.categories>a,.news article,.videos article,.factbar>div,.medal,.benefits>div,.pdp-views>button,.reading>div';
  const pictureSelector = '.folio-photo,.pdp-gallery,.metalstory>img,.metalband>img,.team';
  const textSelector = '.folio-copy>*,.pdp-brand,.pdp-buy>h1,.pdp-buy>p,.pdp-buy>.action,.duo-intro>*,.sectionhead,.line>h2,.sheet h2,.metalstory h2';
  const observer = new IntersectionObserver(entries => {
    const groups = new Map();
    for (const entry of entries) {
      if (!entry.isIntersecting) continue;
      const el = entry.target;
      observer.unobserve(el);
      const group = el.parentElement;
      const index = groups.get(group) || 0;
      groups.set(group,index+1);
      const picture = el.matches(pictureSelector);
      enter(el,picture ? photo : el.matches(textSelector) ? slide : lift,picture ? 850 : 590,Math.min(index,4)*75);
    }
  },{threshold:.04});
  document.querySelectorAll([cardSelector,pictureSelector,textSelector].join(',')).forEach(el => observer.observe(el));

  const tabBar = document.querySelector('.pdp-nav');
  if (tabBar) {
    const tabObserver = new MutationObserver(changes => {
      for (const change of changes) {
        const tab=change.target;
        if(tab.getAttribute('aria-selected')==='true' && change.oldValue!=='true') {
          const panel=document.getElementById(tab.getAttribute('aria-controls'));
          enter(panel,[{opacity:.35,transform:'translateY(10px)'},{opacity:1,transform:'none'}],340);
        }
      }
    });
    tabObserver.observe(tabBar,{subtree:true,attributes:true,attributeOldValue:true,attributeFilter:['aria-selected']});
  }
  document.querySelectorAll('main details,.disclosure').forEach(el => {
    el.addEventListener('toggle', () => {
      if(el.open && !el.classList.contains('disclosure'))
        enter(el.querySelector(':scope > :not(summary)'),slide,300);
    });
  });
  document.querySelectorAll('.filters select').forEach(control => {
    control.addEventListener('change', () => requestAnimationFrame(() => {
      const shown=control.closest('.listing')?.querySelectorAll('.unit:not([hidden])') || [];
      shown.forEach((card,i)=>enter(card,lift,410,Math.min(i,4)*55));
    }));
  });
})();
