(() => {
  const box=document.querySelector('#menu');
  const page=document.querySelector('#search-page');
  const normalize=s=>s.toLowerCase().replace(/ي/g,'ی').replace(/ك/g,'ک').replace(/[۰-۹]/g,c=>String('۰۱۲۳۴۵۶۷۸۹'.indexOf(c))).replace(/[٠-٩]/g,c=>String('٠١٢٣٤٥٦٧٨٩'.indexOf(c))).replace(/[\s\u200c\u064b-\u065f_-]/g,'');
  const fa=n=>n.toLocaleString('fa');
  const dom=(tag,cls,text)=>{const a=document.createElement(tag);a.className=cls||'';if(text)a.textContent=text;return a;};
  let catalog;
  function load(){
    if(!catalog)catalog=new Promise((resolve,reject)=>{
      const script=document.createElement('script');script.src='discover-index.js';
      script.onload=()=>resolve(window.arioIndex.map(x=>({...x,n:normalize(x.title),terms:normalize(x.terms||'')})));
      script.onerror=()=>{catalog=null;script.remove();reject();};
      document.head.append(script);
    });return catalog;
  }
  function mount(host,full){
    host.classList.add('discover');
    const form=dom('form','discover-form'),field=dom('input'),submit=dom('button','search-go','جست‌وجو');
    const mark=dom('span','glass');mark.setAttribute('aria-hidden','true');
    field.type='search';field.name='q';field.autocomplete='off';field.placeholder='نام محصول، کد مدل یا موضوع مقاله';field.setAttribute('aria-label','جست‌وجو در آریو');
    form.append(mark,field,submit);host.append(form);
    const tabs=dom('div','discover-tabs'),status=dom('p','discover-status'),list=dom('div','discover-list'),tail=dom('div','discover-tail');
    status.setAttribute('role','status');host.append(tabs,status,list,tail);
    let all=[],active='همه',limit=24,loaded=false;
    const types=['همه','محصول','دسته و برند','مقاله','صفحه'];
    function paint(){
      const q=normalize(field.value.trim());
      tabs.replaceChildren();list.replaceChildren();tail.replaceChildren();
      if(!loaded)return;
      const rank=x=>x.n===q?4:x.n.startsWith(q)?3:x.n.includes(q)?2:x.terms.includes(q)?1:0;
      const hits=q?all.map(x=>[x,rank(x)]).filter(x=>x[1]).sort((a,b)=>b[1]-a[1]).map(x=>x[0]):all.filter(x=>['products.html','category.html','service.html','catalog-library.html','contact.html'].includes(x.url));
      if(q)for(const t of types){
        const n=t==='همه'?hits.length:hits.filter(x=>x.type===t).length;
        if(!n&&t!==active)continue;
        const b=dom('button','',t+' '+fa(n));b.type='button';b.setAttribute('aria-pressed',String(t===active));
        b.onclick=()=>{active=t;limit=24;paint();tabs.querySelector('[aria-pressed=true]')?.focus();};tabs.append(b);
      }
      const result=hits.filter(x=>!q||active==='همه'||x.type===active);
      status.textContent=q?(result.length?fa(result.length)+' نتیجه':'نتیجه‌ای پیدا نشد. نام کوتاه‌تر یا کد مدل را امتحان کنید.'):'دسترسی سریع';
      const count=full?limit:8;
      for(const x of result.slice(0,count)){
        const row=dom('a','discover-row');row.href=x.url;
        const title=dom('strong','',x.title),type=dom('small','',x.type),arrow=dom('span','','←');
        arrow.setAttribute('aria-hidden','true');row.append(title,type,arrow);list.append(row);
      }
      if(q&&!full && result.length>count){
        const a=dom('a','', 'مشاهدهٔ همهٔ نتایج ←');a.href='search.html?q='+encodeURIComponent(field.value)+'&type='+encodeURIComponent(active);tail.append(a);
      }
      if(full&&q&&!result.length){const reset=dom('button','','پاک کردن جست‌وجو');reset.onclick=()=>{field.value='';active='همه';paint();field.focus();};tail.append(reset);}
      if(full&&result.length>count){const b=dom('button','','نتایج بیشتر');b.onclick=()=>{limit+=24;paint();};tail.append(b);}
    }
    function start(){
      if(loaded){paint();return;}
      status.textContent='در حال آماده‌سازی جست‌وجو…';
      load().then(items=>{all=items;loaded=true;paint();}).catch(()=>{status.textContent='فهرست جست‌وجو بارگذاری نشد.';const b=dom('button','','تلاش دوباره');b.onclick=start;tail.replaceChildren(b);});
    }
    form.onsubmit=e=>{e.preventDefault();if(!full)location.href='search.html?q='+encodeURIComponent(field.value)+'&type='+encodeURIComponent(active);else{paint();list.querySelector('a')?.focus();}};
    field.oninput=()=>{active='همه';limit=24;paint();};
    host.addEventListener('keydown',e=>{if(!['ArrowDown','ArrowUp'].includes(e.key))return;const rows=[...list.querySelectorAll('a')];if(!rows.length)return;e.preventDefault();const i=rows.indexOf(document.activeElement);rows[Math.max(0,Math.min(rows.length-1,i+(e.key==='ArrowDown'?1:-1)))].focus();});
    if(full){const params=new URLSearchParams(location.search);field.value=params.get('q')||'';active=types.includes(params.get('type'))?params.get('type'):'همه';start();}
    return ()=>{start();field.focus();};
  }
  if(page)mount(page,true);
  if(!box)return;
  const h=box.querySelector('h2');h.textContent='جست‌وجو در آریو';
  const directory=box.querySelector('.directory'),legacy=dom('details','directory-fold');legacy.append(dom('summary','','فهرست پیوندهای آریو'));directory.before(legacy);legacy.append(directory);
  box.querySelector('input')?.remove();box.querySelector('#empty')?.remove();
  const host=dom('div');h.after(host);const activate=mount(host,false);
  window.openMenu=()=>{if(!box.open)box.showModal();activate();};
  document.addEventListener('keydown',e=>{if((e.metaKey||e.ctrlKey)&&e.key.toLowerCase()==='k'&&!document.querySelector('dialog[open]:not(#menu)')){e.preventDefault();window.openMenu();}});
})();
