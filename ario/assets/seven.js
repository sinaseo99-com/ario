/* رفتار صفحه‌های طرح تازه (کتابخانه کاتالوگ، افکت ورود). فرم‌ها در inquiry.js واقعی ثبت می‌شوند؛ نسخه نمایشی طرح حذف شد. */
(() => {
 const main=document.querySelector('main.seven');
 if(!main)return;
 const query=main.querySelector('#doc-query');
 if(query){
  const brand=main.querySelector('#doc-brand'),family=main.querySelector('#doc-family'),clear=main.querySelector('#clear-doc'),dialog=main.querySelector('#doc-view');
  const norm=t=>t.trim().replace(/ك/g,'ک').replace(/ي/g,'ی').replace(/[\s‌]/g,'');
  function filter(){
   let n=0;
   for(const doc of main.querySelectorAll('.seven-doc')){
    doc.hidden=!(norm(doc.textContent).includes(norm(query.value))&&(!brand.value||brand.value===doc.dataset.brand)&&(!family.value||family.value===doc.dataset.family));
    if(!doc.hidden)n++;
   }
   main.querySelector('#doc-count').textContent=n?n.toLocaleString('fa')+' کاتالوگ':'کاتالوگی با این انتخاب پیدا نشد.';const em=main.querySelector('#doc-empty');if(em)em.hidden=n>0;
   clear.hidden=!(query.value||brand.value||family.value);
  }
  query.oninput=brand.onchange=family.onchange=filter;clear.onclick=()=>{query.value=brand.value=family.value='';filter();query.focus();};filter();
  for(const button of main.querySelectorAll('[data-pdf]'))button.onclick=()=>{
   dialog.querySelector('h2').textContent=button.closest('article').querySelector('h2').textContent;
   dialog.querySelector('a').href=dialog.querySelector('iframe').src=button.dataset.pdf;dialog.showModal();
  };
  dialog.querySelector('button').onclick=()=>dialog.close();dialog.onclose=()=>dialog.querySelector('iframe').removeAttribute('src');
 }
 if('IntersectionObserver' in window){
  const observer=new IntersectionObserver(entries=>entries.forEach(entry=>{if(entry.isIntersecting){entry.target.classList.add('seven-ready');observer.unobserve(entry.target);}}));
  main.querySelectorAll('.seven-form,.seven-doc,.seven-era,.seven-note,.seven-cards>a').forEach(el=>observer.observe(el));
 }
})();
(() => {
 const main=document.querySelector('main.seven');
 if(!main||!('IntersectionObserver' in window))return;
 const blocks=main.querySelectorAll('.atlas-strip,.atlas-guide,.atlas-chapter,.atlas-index,.seven-hero>div');
 const reveal=new IntersectionObserver(entries=>{
   for(const entry of entries)if(entry.isIntersecting){
     entry.target.classList.add('atlas-in');
     reveal.unobserve(entry.target);
   }
 });
 blocks.forEach(block=>reveal.observe(block));
 const links=main.querySelectorAll('.atlas-law nav a');
 if(!links.length)return;
 const sections=main.querySelectorAll('.atlas-chapter');
 let pending=false;
 function update(){
   let current=sections[0];
   for(const part of sections)if(part.getBoundingClientRect().top<=145)current=part;
   for(const a of links)if(a.hash==='#'+current.id)a.setAttribute('aria-current','location');else a.removeAttribute('aria-current');
   pending=false;
 }
 window.addEventListener('scroll',()=>{if(!pending){pending=true;requestAnimationFrame(update);}},{passive:true});
 update();
})();
