for(const button of document.querySelectorAll('[data-inquiry]')){
 const dialog=document.querySelector('#model-inquiry');
 button.onclick=()=>dialog.showModal();
 dialog.querySelector('.icon-dismiss').onclick=()=>dialog.close();
 dialog.querySelector('form').onsubmit=e=>{e.preventDefault();dialog.querySelector('output').textContent='اطلاعات برای استعلام این مدل معتبر است. این پیش‌نمایش، درخواست فروش ثبت نمی‌کند.';};
}
const archiveSearch=document.querySelector('[data-archive-search]');
if(archiveSearch)archiveSearch.oninput=()=>{
 const clean=t=>t.replace(/ي/g,'ی').replace(/ك/g,'ک').replace(/[\s\u200c]/g,'').toLowerCase();
 let count=0;
 for(const link of document.querySelectorAll('.pub-index a')){link.hidden=!clean(link.textContent).includes(clean(archiveSearch.value));if(!link.hidden)count++;}
 document.querySelector('#archive-count').textContent=count.toLocaleString('fa')+' مطلب';
};
const serviceForm=document.querySelector('.service-request');
if(serviceForm)serviceForm.onsubmit=e=>{e.preventDefault();serviceForm.querySelector('output').textContent='اطلاعات فرم معتبر است. در این پیش‌نمایش درخواستی ارسال نمی‌شود.';};
for(const disclosure of document.querySelectorAll('#description details')){
 const text=document.createElement('div'),button=document.createElement('button');
 disclosure.querySelector('summary').remove();text.append(...disclosure.childNodes);
 text.id='model-description';button.className='copy-toggle';button.type='button';
 button.setAttribute('aria-controls',text.id);
 function toggle(open){text.classList.toggle('copy-folded',!open);button.setAttribute('aria-expanded',String(open));button.textContent=open?'مشاهده کمتر ⌃':'مشاهده بیشتر ﹀';}
 disclosure.replaceWith(text,button);toggle(false);
 button.onclick=()=>toggle(button.getAttribute('aria-expanded')!=='true');
}
