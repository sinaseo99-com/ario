(() => {
  const stage = document.querySelector('.stage-machine');
  const dialog = document.querySelector('#pdp-zoom');
  for (const button of document.querySelectorAll('.pdp-views button')) {
    button.addEventListener('click', () => {
      document.querySelectorAll('.pdp-views button').forEach(item => item.setAttribute('aria-pressed',String(item === button)));
      stage.style.setProperty('--origin',button.style.getPropertyValue('--origin'));
      stage.style.setProperty('--zoom',button.style.getPropertyValue('--zoom'));
    });
  }
  stage.addEventListener('click', () => dialog.showModal());
})();

(() => {
  const bar=document.querySelector('.pdp-nav'), tabs=[...bar.querySelectorAll('a')];
  bar.setAttribute('role','tablist');
  function select(index){
    tabs.forEach((tab,i)=>{
      const panel=document.querySelector(tab.hash), on=index===i;
      tab.setAttribute('role','tab');tab.id='tab-'+panel.id;tab.setAttribute('aria-controls',panel.id);
      tab.setAttribute('aria-selected',String(on));tab.tabIndex=on?0:-1;
      panel.setAttribute('role','tabpanel');panel.setAttribute('aria-labelledby',tab.id);panel.hidden=!on;
    });
  }
  function fromHash(){select(Math.max(0,tabs.findIndex(a=>a.hash===location.hash)));}
  tabs.forEach((tab,i)=>tab.addEventListener('keydown',e=>{
    const jump={ArrowLeft:(i+1)%tabs.length,ArrowRight:(i+tabs.length-1)%tabs.length,Home:0,End:tabs.length-1}[e.key];
    if(jump===undefined)return;e.preventDefault();select(jump);tabs[jump].focus();history.replaceState(null,'',tabs[jump].hash);
  }));
  document.addEventListener('click',e=>{const a=e.target.closest('a[href^="#"]');if(!a)return;const i=tabs.findIndex(t=>t.hash===a.hash);if(i>=0)select(i);});
  window.addEventListener('hashchange',fromHash);fromHash();
  document.querySelectorAll('[data-feedback]').forEach(form=>form.onsubmit=e=>{e.preventDefault();form.querySelector('output').textContent=form.querySelector('textarea').value.trim();});
})();
