(function(){'use strict';
var t=document.querySelector('[data-menu-toggle]');if(t)t.addEventListener('click',function(){document.body.classList.toggle('menu-open')});
document.addEventListener('keydown',function(e){if(e.key==='Escape')document.body.classList.remove('menu-open')});
// هشدار خروج با تغییر ذخیره‌نشده
var dirty=false,forms=document.querySelectorAll('form[data-guard]');
forms.forEach(function(f){f.addEventListener('input',function(){dirty=true});f.addEventListener('submit',function(){dirty=false})});
window.addEventListener('beforeunload',function(e){if(dirty){e.preventDefault();e.returnValue=''}});window.__arioDirty=function(){return dirty};
// انتخابگر رسانه
var dlg;function ensure(){if(dlg)return dlg;dlg=document.createElement('dialog');dlg.className='pop';dlg.setAttribute('aria-label','انتخاب رسانه');
dlg.innerHTML='<header><b>انتخاب از کتابخانه رسانه</b><button type="button" class="btn ghost" data-close>بستن</button></header><div class="body"><form data-mq class="tbar"><input name="q" type="search" placeholder="جست‌وجوی نام یا متن جایگزین" aria-label="جست‌وجوی رسانه"><button class="btn ghost">جست‌وجو</button></form><div class="mgrid" data-mg></div></div>';
document.body.appendChild(dlg);dlg.addEventListener('click',function(e){if(e.target.hasAttribute('data-close')||e.target===dlg)dlg.close()});return dlg}
var BASE=(function(){var s=document.querySelector('script[src*="admin-shell.js"]');return s?s.getAttribute('src').split('?')[0].replace(/\/assets\/admin-shell\.js$/,''):''})();
function load(q,cb){fetch(BASE+'/admin/media-pick?q='+encodeURIComponent(q||''),{credentials:'same-origin'}).then(function(r){return r.json()}).then(cb)}
document.addEventListener('click',function(e){var b=e.target.closest('[data-pick-media]');if(!b)return;e.preventDefault();var wrap=b.closest('[data-media-field]'),d=ensure(),g=d.querySelector('[data-mg]');
function render(rows){g.innerHTML='';rows.forEach(function(m){var x=document.createElement('button');x.type='button';x.innerHTML='<img alt="" loading="lazy"><small></small>';x.querySelector('img').src=m.url;x.querySelector('small').textContent=m.alt||('#'+m.id);x.addEventListener('click',function(){wrap.querySelector('input[type=hidden]').value=m.id;var im=wrap.querySelector('img');if(!im){im=document.createElement('img');im.alt='';wrap.querySelector('.pick').prepend(im)}im.src=m.url;dirty=true;d.close()});g.appendChild(x)})}
d.querySelector('[data-mq]').onsubmit=function(ev){ev.preventDefault();load(this.q.value,render)};load('',render);d.showModal()});
document.addEventListener('click',function(e){var b=e.target.closest('[data-clear-media]');if(!b)return;var w=b.closest('[data-media-field]');w.querySelector('input[type=hidden]').value='';var im=w.querySelector('img');if(im)im.remove()});
})();
(function(){document.addEventListener('click',function(e){var b=e.target.closest('[data-device]');if(!b)return;var f=document.querySelector('[data-preview]');if(f){var w=b.getAttribute('data-device');f.style.width=w==='100%'?'100%':w+'px';f.style.maxWidth='100%'}})})();
/* انتخاب با کلیک در پیش‌نمایش ویرایشگر سایت */
(function(){
var ed=document.querySelector('.design-ed');if(!ed)return;
var base=ed.getAttribute('data-base'),tab=ed.getAttribute('data-tab'),can={global:ed.getAttribute('data-can-global')==='1',template:ed.getAttribute('data-can-template')==='1',record:true};
var SB=(function(){var s=document.querySelector('script[src*="admin-shell.js"]');return s?s.getAttribute('src').split('?')[0].replace(/\/assets\/admin-shell\.js$/,''):''})();
var note=document.getElementById('pick-notice'),frame=document.querySelector('[data-preview]');
var LAB={global:'سراسری — روی همهٔ صفحه‌های سایت اثر می‌گذارد',template:'قالب — روی همهٔ صفحه‌های همین نوع اثر می‌گذارد',record:'همین مورد — فقط روی همین صفحه اثر می‌گذارد'};
function say(sc,txt,link){if(!note)return;note.className='scope-note scope-'+sc;note.textContent='';var b=document.createElement('b');b.textContent='دامنهٔ اثر: '+(LAB[sc]||'');note.appendChild(b);note.appendChild(document.createElement('br'));note.appendChild(document.createTextNode(txt+' '));if(link){var a=document.createElement('a');a.href=SB+link.href;a.textContent=link.text;note.appendChild(a)}}
function mark(btn){document.querySelectorAll('.outline button[aria-current]').forEach(function(x){x.removeAttribute('aria-current')});if(btn)btn.setAttribute('aria-current','true')}
function focusIn(kind,id){var el=null;
 if(kind==='section'){var inp=document.querySelector('input[name$="[id]"][value="'+(window.CSS&&CSS.escape?CSS.escape(id):id)+'"]');el=inp&&inp.closest('.sec,fieldset');var dt=el&&el.querySelector('details.mi');if(dt)dt.open=true}
 else if(kind==='banner'||kind==='header'){el=document.querySelector('.design-ed form fieldset, .design-ed form .box, .design-ed form')}
 if(!el)return false;document.querySelectorAll('.picked').forEach(function(x){x.classList.remove('picked')});el.classList.add('picked');el.scrollIntoView({block:'center',behavior:'smooth'});
 var f=el.querySelector('input:not([type=hidden]),textarea,select');if(f)f.focus({preventScroll:true});return true}
function plan(info){var sc=info.kind==='header'||info.kind==='footer'?'global':(info.scope||'record');var t=info.kind==='section'?'sections':info.kind==='banner'?'banner':'site';
 var dest=sc==='global'?'/admin/design/global':sc==='template'?'/admin/design/tpl/'+(info.tpl||''):'/admin/design/rec/'+(info.rec||'');return{sc:sc,tab:t,dest:dest}}
function select(info,btn){mark(btn);
 if(info.kind==='footer'){say('global','فوتر از «تنظیمات سایت» (تلفن، نشانی، شبکه‌ها) و قالب مشترک ساخته می‌شود.',{href:'/admin/settings',text:'باز کردن تنظیمات'});post(info);return}
 if(info.kind==='card'){fetch(SB+'/admin/design/resolve?u='+encodeURIComponent(info.href||''),{credentials:'same-origin'}).then(function(r){return r.json()}).then(function(r){if(r.ok)say('record',r.label+' — محتوای کارت از خود رکورد می‌آید.',{href:r.edit,text:'ویرایش رکورد'});else say('template','این کارت از دادهٔ فهرست ساخته می‌شود و کنترل جداگانه ندارد.')});return}
 var p=plan(info);
 if(p.sc==='template'&&!info.tpl&&!/\/tpl\//.test(base)){say('template','قالب این صفحه مشخص نیست.');return}
 if(!can[p.sc]){say(p.sc,'این بخش را فقط مدیر می‌تواند ویرایش کند.');post(info);return}
 var same=(p.dest===base||(p.sc==='template'&&/\/tpl\//.test(base)&&p.dest.indexOf(base)===0))&&p.tab===tab;
 if(same&&focusIn(info.kind,info.id)){say(p.sc,'کنترل‌های مربوط در سمت راست باز شد؛ تغییر را ذخیره و منتشر کنید.');post(info);return}
 if(document.querySelector('form[data-guard]')&&window.__arioDirty&&window.__arioDirty()&&!confirm('تغییر ذخیره‌نشده دارید. بدون ذخیره به بخش دیگر بروید؟'))return;
 location.href=SB+p.dest+'?tab='+p.tab+(info.id?'&focus='+encodeURIComponent(info.id):'')+'&k='+info.kind}
function post(info){if(frame&&frame.contentWindow)frame.contentWindow.postMessage({ario:'select',kind:info.kind,id:info.id||'',scope:info.scope||''},location.origin)}
window.addEventListener('message',function(e){if(e.origin!==location.origin||!e.data||e.data.ario!=='pick')return;var d=e.data,btn=null;
 document.querySelectorAll('.outline button[data-pick]').forEach(function(b){var o=JSON.parse(b.getAttribute('data-pick'));if(o.kind===d.kind&&(d.kind!=='section'||o.id===d.id)&&(d.kind!=='banner'||o.scope===d.scope))btn=b});select(d,btn)});
document.addEventListener('click',function(e){var b=e.target.closest('.outline button[data-pick]');if(!b)return;var o=JSON.parse(b.getAttribute('data-pick'));var m=/\?|$/;o.tpl=o.tpl||(/\/tpl\/([^/?]+)/.exec(base)||[])[1]||'';o.rec=o.rec||(/\/rec\/([^/?]+)/.exec(base)||[])[1]||'';select(o,b)});
var q=new URLSearchParams(location.search);if(q.get('focus')||q.get('k')){var id=q.get('focus')||'',k=q.get('k')||'section';setTimeout(function(){if(focusIn(k,id)){var sc=/\/global/.test(base)?'global':/\/tpl\//.test(base)?'template':'record';say(sc,'انتخاب شد؛ کنترل‌های مربوط را ویرایش کنید.')}},300)}
})();
