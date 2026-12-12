(function(){'use strict';
var t=document.querySelector('[data-menu-toggle]');if(t)t.addEventListener('click',function(){document.body.classList.toggle('menu-open')});
document.addEventListener('keydown',function(e){if(e.key==='Escape')document.body.classList.remove('menu-open')});
// هشدار خروج با تغییر ذخیره‌نشده
var dirty=false,forms=document.querySelectorAll('form[data-guard]');
forms.forEach(function(f){f.addEventListener('input',function(){dirty=true});f.addEventListener('submit',function(){dirty=false})});
window.addEventListener('beforeunload',function(e){if(dirty){e.preventDefault();e.returnValue=''}});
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
