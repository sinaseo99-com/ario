/* انتخاب با کلیک در پیش‌نمایش ویرایشگر؛ فقط با ario_edit=1 و ورود مدیر بارگذاری می‌شود. هیچ ناوبری یا ارسال فرمی در این حالت اجرا نمی‌شود. */
(function(){
var cfg=window.ARIO_PICK||{},cur=null,hov=null;
function classify(t){
 var el;
 if((el=t.closest('[data-design="section"]')))return{el:el,kind:'section',id:(el.id||'').replace(/^dz-/,''),scope:el.getAttribute('data-scope')||'record'};
 if((el=t.closest('aside[data-design]')))return{el:el,kind:'banner',scope:el.getAttribute('data-design')};
 if((el=t.closest('header,.utility')))return{el:el,kind:'header'};
 if((el=t.closest('footer')))return{el:el,kind:'footer'};
 if((el=t.closest('article.unit,article.product,.product-card'))){var a=el.querySelector('a[href]');return{el:el,kind:'card',href:a?a.getAttribute('href'):''}}
 return null}
document.addEventListener('mouseover',function(e){var c=classify(e.target);if(hov&&(!c||c.el!==hov))hov.removeAttribute('data-pick-hover');hov=c?c.el:null;if(hov)hov.setAttribute('data-pick-hover','')});
document.addEventListener('click',function(e){var c=classify(e.target);if(!c)return;e.preventDefault();e.stopPropagation();
 if(cur)cur.removeAttribute('data-pick-sel');cur=c.el;cur.setAttribute('data-pick-sel','');
 var m={ario:'pick',kind:c.kind,id:c.id||'',scope:c.scope||'',href:c.href||'',tpl:cfg.tpl||'',rec:cfg.rec||''};
 parent.postMessage(m,location.origin)},true);
document.addEventListener('submit',function(e){e.preventDefault()},true);
window.addEventListener('message',function(e){if(e.origin!==location.origin)return;var d=e.data||{};if(d.ario!=='select')return;
 if(cur)cur.removeAttribute('data-pick-sel');cur=null;var el=d.kind==='section'?document.getElementById('dz-'+d.id):d.kind==='header'?document.querySelector('header'):d.kind==='footer'?document.querySelector('footer'):d.kind==='banner'?document.querySelector('aside[data-design="'+d.scope+'"]'):null;
 if(el){cur=el;el.setAttribute('data-pick-sel','');el.scrollIntoView({block:'center'})}});
})();
