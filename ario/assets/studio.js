(() => {
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const buttons = Array.from(document.querySelectorAll('[data-pick]'));
  const figures = Array.from(document.querySelectorAll('.film'));
  buttons.forEach((button, i) => button.addEventListener('click', () => {
    buttons.forEach((item, j) => item.setAttribute('aria-pressed', String(i === j)));
    figures.forEach((item, j) => { item.hidden = j !== i; });
    if (!reduced.matches) figures[i].animate([{opacity:.4,transform:'translateY(5px)'},{opacity:1,transform:'none'}],{duration:280});
  }));
  const rail = document.querySelector('.rail');
  const slides = Array.from(rail.children);
  const controls = document.querySelector('.slidecontrols');
  const topics = Array.from(document.querySelectorAll('.index-strip button[aria-pressed]'));
  const digits = new Intl.NumberFormat('fa');
  let current = 0, pending = false;
  function sync() {
    pending = false;
    const edge = rail.getBoundingClientRect().right;
    const distances = slides.map(slide => Math.abs(slide.getBoundingClientRect().right - edge));
    current = distances.indexOf(Math.min(...distances));
    topics.forEach((button, i) => button.setAttribute('aria-pressed', String(i === current)));
    if (controls) controls.querySelector('output').value = digits.format(current+1)+' / '+digits.format(slides.length);
  }
  function move(delta) {
    const target = slides[(current+delta+slides.length)%slides.length];
    rail.scrollBy({left:target.getBoundingClientRect().right-rail.getBoundingClientRect().right,behavior:reduced.matches?'instant':'smooth'});
  }
  controls?.querySelectorAll('button').forEach(b => b.onclick = () => move(Number(b.dataset.step)));
  topics.forEach((button, i) => button.addEventListener('click', () => move(i - current)));
  rail.addEventListener('scroll',() => { if (!pending) {pending=true;requestAnimationFrame(sync);} },{passive:true});
  rail.addEventListener('keydown',e=>{if(e.key==='ArrowLeft'||e.key==='ArrowRight'){e.preventDefault();move(e.key==='ArrowLeft'?1:-1);}});
  sync();
  if ('IntersectionObserver' in window && !reduced.matches) {
    const observer = new IntersectionObserver(entries => entries.forEach(({isIntersecting,target})=>{
      if(isIntersecting){target.animate([{opacity:.65,transform:'translateY(10px)'},{opacity:1,transform:'none'}],{duration:380});observer.unobserve(target);}
    }));
    document.querySelectorAll('.sectionhead').forEach(el=>observer.observe(el));
  }
})();
