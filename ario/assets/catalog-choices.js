(() => {
  const page = document.querySelector('.shop-list');
  const get = selector => page.querySelector(selector);
  const el = (tag, text) => Object.assign(document.createElement(tag), {textContent:text});
  const cards = [...page.querySelectorAll('[data-item]')];
  const facts = c => arioFacts[c.dataset.item];
  const fields = c => ({'خانواده محصول':facts(c).family, 'برند':facts(c).brand, ...facts(c).attrs});
  const normalize = s => s.toLowerCase().replace(/ي/g,'ی').replace(/ك/g,'ک').replace(/[۰-۹]/g,c=>String('۰۱۲۳۴۵۶۷۸۹'.indexOf(c))).replace(/[\s\u200c_-]/g,'');
  const name = c => c.querySelector('h3').textContent;
  const fa = n => n.toLocaleString('fa');
  const saved = history.state?.arioList || {};
  const filters = new Map((saved.filters || []).map(([k,v])=>[k,Array.isArray(v)?v:[v]]));
  const ranges = new Map(saved.ranges || []);
  const selected = new Set(saved.selected || []);
  const pageSize=10;
  let pageNumber=Math.max(1,Number(saved.pageNumber)||1);
  get('.search').value = saved.query || '';
  get('.sort').value = saved.sort || '';
  function persist() {
    history.replaceState({...history.state,arioList:{filters:[...filters],ranges:[...ranges],selected:[...selected],pageNumber,query:get('.search').value,sort:get('.sort').value}},'');
  }
  // Only unambiguous single quantities or explicit same-unit intervals participate.
  function quantity(value) {
    const text=normalize(value || '').replace(/٫/g,'.');
    const m=text.match(/^(تا)?(\d+(?:\.\d+)?)(?:تا(\d+(?:\.\d+)?))?(میلیمتر|کیلووات|اسببخار|بار|کیلوگرم)$/);
    if(!m)return null;
    return {max:Number(m[3] || m[2]),unit:m[4]};
  }
  const basics=['خانواده محصول','برند','وضعیت'];
  const searchTerms=new Map(), expanded=new Map(), allValues=new Set();
  let showGroups=false;
  const indexed=new Map(cards.map(c=>[c,fields(c)]));
  const searchable=new Map(cards.map(c=>[c,normalize([name(c),facts(c).brand,facts(c).family].join(' '))]));
  function matches(c, except) {
    const row=indexed.get(c);
    for(const [key,r] of ranges) {
      if(key===except)continue;
      const val=quantity(row[key]);
      if(!val || val.unit!==r.unit || val.max<r.min)return false;
    }
    for(const [key,values] of filters)if(key!==except && !values.includes(row[key]))return false;
    return true;
  }
  function change(key,value) {
    const values=new Set(filters.get(key)||[]);
    if(values.has(value))values.delete(value);else values.add(value);
    if(values.size)filters.set(key,[...values]);else filters.delete(key);
    pageNumber=1;render();
  }
  function renderFacets() {
    const host=get('.facets'), chips=get('.chips');
    const focused=document.activeElement?.dataset.focusKey;
    host.replaceChildren();chips.replaceChildren();
    const counts=new Map();
    const q=normalize(get('.search').value);
    for(const c of cards) {
      if(!searchable.get(c).includes(q))continue;
      for(const [key,value] of Object.entries(indexed.get(c))) {
        if(!value || !matches(c,key))continue;
        if(!counts.has(key))counts.set(key,new Map());
        const group=counts.get(key);group.set(value,(group.get(value)||0)+1);
      }
    }
    for(const [key,values] of filters) {
      if(!counts.has(key))counts.set(key,new Map());
      for(const value of values)if(!counts.get(key).has(value))counts.get(key).set(value,0);
    }
    const keys=[...counts.keys()].filter(k=>!(basics.includes(k)&&cards.every(c=>indexed.get(c)[k]===indexed.get(cards[0])[k])));
    keys.sort((a,b)=>{
      const priority=k=>basics.includes(k)?basics.indexOf(k):-1;
      if(priority(a)>=0 || priority(b)>=0)return (priority(a)<0?3:priority(a))-(priority(b)<0?3:priority(b));
      const total=k=>[...counts.get(k).values()].reduce((sum,n)=>sum+n,0);
      return total(b)-total(a)||a.localeCompare(b,'fa');
    });
    let groupIndex=0;
    for(const key of keys) {
      if(++groupIndex>9 && !showGroups && !filters.has(key) && !ranges.has(key))continue;
      const group=el('details','');group.className='facet-group';group.dataset.key=key;
      group.open=expanded.get(key)??(groupIndex<=2 || filters.has(key));
      group.ontoggle=()=>{if(group.isConnected)expanded.set(key,group.open);};
      const title=el('summary',key);group.append(title);
      const values=[...counts.get(key)].sort((a,b)=>b[1]-a[1]||a[0].localeCompare(b[0],'fa',{numeric:true}));
      const list=el('div','');list.className='facet-options';
      const search=el('input','');search.type='search';search.placeholder='جست‌وجوی '+key;search.setAttribute('aria-label',search.placeholder);
      search.value=searchTerms.get(key)||'';
      if(values.length>5 || key==='برند')group.append(search);
      const more=el('button','');more.type='button';more.className='facet-more';
      function options(){
        list.replaceChildren();
        const subset=values.filter(([v])=>normalize(v).includes(normalize(search.value)));
        const shown=allValues.has(key)||search.value?subset:subset.filter(([v],i)=>i<5 || filters.get(key)?.includes(v));
        for(const [v,n] of shown){
          const label=el('label',''),box=el('input','');box.type='checkbox';box.checked=filters.get(key)?.includes(v)||false;
          box.dataset.focusKey=key+'|'+v;
          box.onchange=()=>{expanded.set(key,true);change(key,v);};
          label.append(box,el('span',v),el('small',fa(n)));list.append(label);
        }
        if(!shown.length)list.append(el('small','گزینه‌ای پیدا نشد'));
        more.hidden=subset.length<=5||Boolean(search.value);
        more.textContent=allValues.has(key)?'نمایش کمتر':'نمایش همه ('+fa(values.length)+')';
      }
      search.oninput=()=>{searchTerms.set(key,search.value);options();};
      more.onclick=()=>{if(allValues.has(key))allValues.delete(key);else allValues.add(key);options();};
      group.append(list,more);options();
      const nums=values.map(([v])=>quantity(v)).filter(Boolean);
      if(nums.length>1 && nums.every(x=>x.unit===nums[0].unit)){
        const control=el('label','حداقل ظرفیت ('+nums[0].unit+')'),input=el('input','');
        input.type='number';input.min='0';input.step='any';input.placeholder='بدون محدودیت';input.value=ranges.get(key)?.min??'';
        input.dataset.focusKey='range|'+key;control.className='facet-range';
        input.onchange=()=>{if(!input.validity.valid)return;if(input.value)ranges.set(key,{unit:nums[0].unit,min:input.valueAsNumber});else ranges.delete(key);pageNumber=1;expanded.set(key,true);render();};
        control.append(input);group.append(control);
      }
      host.append(group);
    }
    if(keys.length>9){const more=el('button',showGroups?'ویژگی‌های کمتر':'همهٔ گروه‌های فیلتر ('+fa(keys.length)+')');more.className='facet-more';more.onclick=()=>{showGroups=!showGroups;renderFacets();};host.append(more);}
    function chip(text,remove){const b=el('button',text+' ×');b.setAttribute('aria-label','حذف '+text);b.onclick=remove;chips.append(b);}
    for(const [k,vs] of filters)for(const v of vs)chip(k+' · '+v,()=>change(k,v));
    for(const [k,r] of ranges)chip(k+' ≥ '+fa(r.min),()=>{ranges.delete(k);pageNumber=1;render();});
    if(focused)[...host.querySelectorAll('[data-focus-key]')].find(x=>x.dataset.focusKey===focused)?.focus({preventScroll:true});
  }
  function renderPages(total) {
    const nav=get('.list-pages');nav.replaceChildren();nav.hidden=total<2;
    if(nav.hidden)return;
    function control(text,target,label,current=false){
      const b=el('button',text);b.type='button';b.setAttribute('aria-label',label);
      if(current)b.setAttribute('aria-current','page');
      b.disabled=target<1||target>total;
      b.onclick=()=>{
        if(target===pageNumber)return;
        pageNumber=target;render();
        const title=get('.line h2');title.tabIndex=-1;title.focus({preventScroll:true});title.scrollIntoView({block:'start'});
      };
      nav.append(b);
    }
    control('قبلی',pageNumber-1,'صفحه قبلی');
    let previous=0;
    for(let n=1;n<=total;n++){
      if(n!==1 && n!==total && Math.abs(n-pageNumber)>1)continue;
      if(previous && n>previous+1)nav.append(el('span','…'));
      control(fa(n),n,'صفحه '+fa(n),n===pageNumber);previous=n;
    }
    control('بعدی',pageNumber+1,'صفحه بعدی');
  }
  function render() {
    const q=normalize(get('.search').value);
    const results=cards.filter(c=>matches(c)&&normalize([name(c),facts(c).brand,facts(c).family].join(' ')).includes(q));
    if(get('.sort').value==='az')results.sort((a,b)=>name(a).localeCompare(name(b),'fa'));
    const totalPages=Math.ceil(results.length/pageSize);
    pageNumber=Math.min(pageNumber,totalPages)||1;
    const start=(pageNumber-1)*pageSize;
    const visible=new Set(results.slice(start,start+pageSize));
    for(const c of cards)c.hidden=!visible.has(c);
    for(const c of visible)get('.units').append(c);
    get('.count').textContent=fa(results.length)+' محصول';
    get('.empty').hidden=results.length!==0;
    renderPages(totalPages);
    renderFacets();updateSelection();persist();
  }
  function updateSelection() {
    for(const c of cards) {
      const pick=c.querySelector('.pick');pick.checked=selected.has(c.dataset.item);
      pick.disabled=!pick.checked && selected.size>=3;
    }
    get('.compare-bar').hidden=selected.size===0;
    get('.compare').disabled=selected.size<2;
    get('.selection').textContent=selected.size ? (selected.size===1?'یک مدل دیگر برای مقایسه انتخاب کنید':fa(selected.size)+' مدل انتخاب شده') : '۲ یا ۳ مدل را انتخاب کنید';
    get('.clear-choices').hidden=!selected.size;
  }
  const clear=el('button','پاک کردن انتخاب‌ها');clear.className='clear-choices';
  clear.onclick=()=>{selected.clear();updateSelection();persist();};get('.compare-bar').append(clear);
  get('.reset').onclick=()=>{filters.clear();ranges.clear();get('.search').value='';pageNumber=1;render();};
  get('.search').oninput=()=>{pageNumber=1;render();};
  get('.sort').onchange=()=>{pageNumber=1;render();};
  const compare=document.querySelector('#comparison'), quote=document.querySelector('#request-model');
  function table() {
    const models=cards.filter(c=>selected.has(c.dataset.item));
    const t=document.createElement('table'),head=t.createTHead().insertRow(),body=t.createTBody();
    for(const title of ['ویژگی',...models.map(name)])head.append(el('th',title));
    for(const k of new Set(models.flatMap(c=>Object.keys(fields(c))))) {
      const values=models.map(c=>fields(c)[k] || 'اعلام نشده');
      if(document.querySelector('#differences').checked && new Set(values).size===1)continue;
      const row=body.insertRow();row.append(el('th',k));for(const v of values)row.append(el('td',v));
    }
    compare.querySelector('.table-wrap').replaceChildren(t);
  }
  get('.compare').onclick=()=>{table();compare.showModal();};
  document.querySelector('#differences').onchange=table;
  page.addEventListener('change',event=>{
    if(!event.target.matches('.pick'))return;
    const id=event.target.closest('.unit').dataset.item;
    if(event.target.checked)selected.add(id);else selected.delete(id);
    updateSelection();persist();
  });
  page.addEventListener('click',event=>{
    if(!event.target.closest('.quote-model'))return;
    const c=event.target.closest('.unit'), f=quote.querySelector('form');f.reset();
    f.elements.product_id.value=c.dataset.item;f.elements.brand.value=facts(c).brand;
    f.querySelector('[data-context]').textContent=[name(c),facts(c).brand].filter(Boolean).join(' · ');
    f.querySelector('output').textContent='';quote.showModal();
  });
  quote.querySelector('form').onsubmit=e=>{e.preventDefault();e.currentTarget.querySelector('output').textContent='اطلاعات برای استعلام این مدل معتبر است.';};
  for(const d of [compare,quote])d.querySelector('[data-close]').onclick=()=>d.close();
  for(const shortcut of document.querySelectorAll('[data-family-filter]')) {
    shortcut.onclick=()=>{filters.clear();ranges.clear();get('.search').value='';change('خانواده محصول',shortcut.dataset.familyFilter);};
  }
  const incoming=new URLSearchParams(location.search);
  if(!saved.filters){
    for(const [param,field] of [['family','خانواده محصول'],['brand','برند']]){
      const value=incoming.get(param);
      if(value && cards.some(c=>indexed.get(c)[field]===value))filters.set(field,[value]);
    }
  }
  const requested=new URLSearchParams(location.search).get('compare');
  const requestedCard=cards.find(c=>c.dataset.item===requested);
  if(requestedCard && !saved.selected){
    selected.add(requested);
    const family=facts(requestedCard).family;
    filters.set('خانواده محصول',[family]);
  }
  render();
})();
for(const picture of document.querySelectorAll('.shop-list .productphoto img')) {
  function showFallback() {
    picture.hidden=true;
    picture.parentElement.querySelector('.photo-fallback').hidden=false;
  }
  picture.addEventListener('error',showFallback,{once:true});
  if(picture.complete && !picture.naturalWidth)showFallback();
}
(() => {
  const sidebar=document.querySelector('.facet-sidebar');
  const drawer=document.querySelector('.filter-drawer');
  const slot=document.querySelector('.sidebar-slot');
  const opener=document.querySelector('.open-filters');
  opener.onclick=()=>{
    drawer.querySelector('.drawer-slot').append(sidebar);
    drawer.showModal();
  };
  for(const button of drawer.querySelectorAll('[data-close-filters]'))button.onclick=()=>drawer.close();
  drawer.addEventListener('close',()=>slot.append(sidebar));
  window.addEventListener('resize',()=>{
    if(drawer.open && window.innerWidth>820)drawer.close();
  });
})();
