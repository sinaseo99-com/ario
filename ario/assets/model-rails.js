(() => {
  const motion=window.matchMedia('(prefers-reduced-motion: reduce)');
  const roots=document.querySelectorAll('main .units, main .products, .machine-sheet #related .pub-grid');
  roots.forEach((rail,i)=>{
    if(rail.closest('.shop-list'))return;
    const section=rail.closest('section') || rail.parentElement;
    const title=section.querySelector('h2')?.textContent.trim() || 'مدل‌های محصول';
    rail.classList.add('model-rail');
    rail.id ||= 'model-rail-'+i;
    rail.setAttribute('role','region');rail.setAttribute('aria-label',title);
    rail.tabIndex=0;
    const tools=document.createElement('div');tools.className='rail-tools';tools.hidden=true;
    function control(label,svgPath,delta){
      const b=document.createElement('button');b.type='button';b.title=label;b.setAttribute('aria-label',label+' در '+title);b.setAttribute('aria-controls',rail.id);
      b.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'+svgPath+'"/></svg>';
      b.onclick=()=>move(delta);return b;
    }
    const before=control('مدل قبلی','m10 5 7 7-7 7',-1),after=control('مدل بعدی','m14 5-7 7 7 7',1);
    tools.append(before,after);rail.after(tools);
    let frame=0;
    function visible(){return [...rail.children].filter(c=>!c.hidden && c.getClientRects().length);}
    function position(cards){const edge=rail.getBoundingClientRect().right;
      let nearest=0;
      cards.forEach((c,j)=>{if(Math.abs(c.getBoundingClientRect().right-edge)<Math.abs(cards[nearest].getBoundingClientRect().right-edge))nearest=j;});return nearest;
    }
    function scrollCard(c){
      if(!c)return;
      rail.scrollBy({left:c.getBoundingClientRect().right-rail.getBoundingClientRect().right,behavior:motion.matches?'instant':'smooth'});
    }
    function move(delta){const c=visible();if(c.length)scrollCard(c[Math.min(c.length-1,Math.max(0,position(c)+delta))]);}
    function update(){
      frame=0;const c=visible();tools.hidden=c.length<2||rail.scrollWidth<=rail.clientWidth+2;
      if(tools.hidden)return;
      const rect=rail.getBoundingClientRect();
      before.disabled=c[0].getBoundingClientRect().right<=rect.right+2;
      after.disabled=c[c.length-1].getBoundingClientRect().left>=rect.left-2;
    }
    function schedule(){if(!frame)frame=requestAnimationFrame(update);}
    rail.addEventListener('keydown',e=>{if(e.target!==rail)return;
      if(e.key==='ArrowLeft'||e.key==='ArrowRight'){e.preventDefault();move(e.key==='ArrowLeft'?1:-1);}
    });
    rail.addEventListener('scroll',schedule,{passive:true});window.addEventListener('resize',schedule);
    if(window.ResizeObserver)new ResizeObserver(schedule).observe(rail);
    new MutationObserver(schedule).observe(rail,{childList:true,attributes:true,attributeFilter:['hidden'],subtree:true});
    schedule();
  });
})();
