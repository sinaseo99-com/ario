document.querySelectorAll('.listing').forEach(section => {
  const grid=section.querySelector('.units'), cards=[...grid.children];
  section.addEventListener('change', () => {
    const value=section.querySelector('.facet').value;
    const items=[...cards];
    if(section.querySelector('.order').value==='az') items.sort((a,b)=>a.dataset.name.localeCompare(b.dataset.name,'fa'));
    let count=0;
    for(const card of items){card.hidden=Boolean(value && card.dataset[section.dataset.key]!==value);grid.append(card);if(!card.hidden) count++;}
    section.querySelector('output').textContent=count.toLocaleString('fa')+' دستگاه';
  });
});
const lead=document.querySelector('#lead');
if(lead){
  document.querySelector('#inquire').onclick=()=>{lead.querySelector('output').textContent='';lead.showModal();};
  lead.querySelector('.dismiss').onclick=()=>lead.close();
  lead.querySelector('form').onsubmit=event=>{event.preventDefault();lead.querySelector('output').textContent='اطلاعات فرم معتبر است. این پیش‌نمایش، درخواست فروش ثبت نمی‌کند.';};
}
