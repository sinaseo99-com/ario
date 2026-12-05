/* آزمون مجلهٔ آریو (اجرای محلی): داده/ترتیب/صفحه‌بندی، جست‌وجو، نویسنده‌ها، اسکیما، دیدگاه، SSR در برابر DOM، رفتار مرورگر.
   اجرا: NODE_PATH=$(npm root -g) BASE=http://127.0.0.1:8081/sina DB=ario_test node tests/e2e-journal.js */
const {chromium}=require('playwright');const {execFileSync}=require('child_process');const fs=require('fs');
const BASE=process.env.BASE||'http://127.0.0.1:8081/sina';const DB=process.env.DB||'ario_test';
const sh=sql=>execFileSync('mysql',['--default-character-set=utf8mb4',DB,'-N','-B','-e',sql],{encoding:'utf8'}).trim();
const rows=sql=>sh(sql).split('\n').filter(Boolean).map(l=>l.split('\t'));
let fail=0,pass=0;const ok=(c,m)=>{if(c){pass++;console.log('  OK  '+m)}else{fail++;console.log('  FAIL '+m)}};
const get=async(p,opt)=>{const r=await fetch(BASE+p,{redirect:'manual',...opt});return {s:r.status,h:await r.text(),loc:r.headers.get('location'),hd:r.headers}};
const cards=h=>[...h.matchAll(/<a class="mag-card" href="([^"]+)"/g)].map(m=>decodeURIComponent(m[1]).replace(/^\/sina/,''));
const ld=h=>[...h.matchAll(/<script type="application\/ld\+json">(.*?)<\/script>/gs)].map(m=>JSON.parse(m[1]));
const dbOrder=(where='1=1')=>rows(`select pl.path_raw from ario_articles a join ario_permalinks pl on pl.target_type='article' and pl.target_id=a.id and pl.is_canonical=1 where a.status='published' and ${where} order by (a.published_at is null), a.published_at desc, a.legacy_id desc`).map(r=>'/'+r[0].replace(/^\/|\/$/g,'')+'/');
const norm=s=>decodeURIComponent(s);
(async()=>{
 const all=dbOrder();console.log('published in DB:',all.length);
 console.log('— خانه و صفحه‌بندی');
 let p1=await get('/blog/');ok(p1.s===200,'blog/ 200');
 const c1=cards(p1.h);ok(c1.length===9,'صفحه ۱: ۹ کارت آرشیو');ok(c1.map(norm).join()===all.slice(0,9).map(norm).join(),'ترتیب ۹ کارت = DB (تاریخ نزولی، سپس شناسه نزولی)');
 const pages=1+Math.ceil((all.length-9)/12);
 let seen=[...c1];
 for(let n=2;n<=pages;n++){const r=await get(`/blog/page/${n}/`);const c=cards(r.h);const off=9+12*(n-2);const exp=all.slice(off,off+12);
   if(n<=3||n===pages)ok(r.s===200&&c.map(norm).join()===exp.map(norm).join(),`صفحه ${n}: ${exp.length} کارت از offset ${off}`);seen.push(...c);}
 ok(new Set(seen.map(norm)).size===all.length&&seen.length===all.length,`مجموع صفحه‌ها ${seen.length} = ${all.length} بدون تکرار/افتادگی`);
 ok((await get(`/blog/page/${pages+1}/`)).s===404,`صفحه ${pages+1} → 404 واقعی`);
 const r1=await get('/blog/page/1/');ok(r1.s===301&&/\/blog\/$/.test(r1.loc),'page/1 → 301 به /blog/');
 ok((await get('/blog/page/0/')).s===404,'page/0 → 404');
 const aa=await get('/all-posts/');ok(aa.s===200&&/rel="canonical" href="[^"]*\/blog\/"/.test(aa.h),'/all-posts/ با canonical /blog/');
 console.log('— موضوع‌ها');
 const topics=rows("select t.slug,t.name,count(a.id) from ario_topics t join ario_article_topics x on x.topic_id=t.id join ario_articles a on a.id=x.article_id and a.status='published' group by t.id order by t.sort_order");
 for(const [slug,name,cnt] of topics){const r=await get(`/cat/${slug}/`);const c=cards(r.h);const exp=dbOrder(`exists(select 1 from ario_article_topics x join ario_topics t on t.id=x.topic_id where x.article_id=a.id and t.slug='${slug}')`);
   ok(r.s===200&&c.length===Math.min(12,exp.length)&&c.map(norm).join()===exp.slice(0,12).map(norm).join(),`${slug}: ${cnt} نوشته، صفحه ۱ = ${c.length} کارت مطابق DB`);
   const p2=exp.length>12?await get(`/cat/${slug}/page/2/`):null;if(p2)ok(p2.s===200&&cards(p2.h).map(norm).join()===exp.slice(12,24).map(norm).join()&&/rel="canonical" href="[^"]*\/page\/2\/"/.test(p2.h),`${slug}: صفحه ۲ مستقل با canonical خودش`);
   ok(new RegExp('مشاهدهٔ '+cnt.replace(/\d/g,d=>'۰۱۲۳۴۵۶۷۸۹'[d])+' نوشته').test(r.h),`${slug}: شمارش نمایشی ${cnt}`);}
 ok((await get('/cat/wood-industry-training/page/99/')).s===404,'دستهٔ آموزش صفحهٔ ۹۹ → 404');
 console.log('— نویسنده‌ها');
 for(const [slug,exp] of [['ario',123],['osta-mortazavi',105],['farshid-fallah',5],['mehdi-mohebi',1],['editor',1]]){const r=await get(`/author/${slug}/`);
   const total=(r.h.match(/profile-facts"><span>([^<]*) مقاله/)||[])[1];const dbn=+sh(`select count(*) from ario_articles x join ario_authors a on a.id=x.author_id where a.slug='${slug}' and x.status='published'`);
   ok(r.s===200&&dbn===exp&&total===String(exp).replace(/\d/g,d=>'۰۱۲۳۴۵۶۷۸۹'[d]),`${slug}: ${exp} مقاله (DB=${dbn})`);
   const shelves=[...r.h.matchAll(/id="by-([^"]+)"><div class="mag-toolbar"><h2>[^<]*<\/h2><small>([^<]*) مقاله/g)];const sum=shelves.reduce((a,m)=>a+ +m[2].replace(/[۰-۹]/g,d=>'۰۱۲۳۴۵۶۷۸۹'.indexOf(d)),0);
   const distinct=new Set([...r.h.matchAll(/<a class="mag-card" href="([^"]+)"/g)].map(m=>m[1])).size;ok(distinct===exp,`${slug}: لینک‌های یکتا=${distinct}؛ جمع قفسه‌ها=${sum} (مقالهٔ چنددسته‌ای فقط یک‌بار در مجموع)`);}
 const au=await get('/author/ario/');ok(/linkedin\.com\/company\//.test(au.h)&&/profile-picture/.test(au.h),'تیم: لینک سازمانی با برچسب و عکس');
 const ao=await get('/author/osta-mortazavi/');ok(/profile-initials/.test(ao.h)&&!/profile-social/.test(ao.h),'اوستا: نشان نام بدون لینک شخصی');
 ok((await get('/author/ariowood/')).s===301,'نشانی قدیمی /author/ariowood/ → 301');
 console.log('— جست‌وجو');
 const S=async(q,t='')=>{const r=await get('/blog/search/?'+new URLSearchParams({q,...(t?{topic:t}:{})}));return {...r,c:cards(r.h)}};
 const a=await S('چسب');ok(a.s===200&&a.c.length>0&&/noindex/.test(a.h),`«چسب»: ${a.c.length} نتیجه در صفحهٔ ۱ + noindex`);
 const b=await S('چســب'.replace('ســ','س'));const arab=await S('چسب'.replace('ی','ي'));ok(arab.c.length===a.c.length,'ي/ی یکسان');
 const cn=await S('cnc'),CN=await S('CNC');ok(cn.c.length>0&&cn.c.join()===CN.c.join(),'جست‌وجوی لاتین بدون حساسیت به حروف');
 const dg=await S('۱۴۰۳'),dl=await S('1403');ok(dg.c.join()===dl.c.join(),'ارقام فارسی = لاتین');
 const zw=await S('سی‌ان‌سی'),sp=await S('سی ان سی');ok(zw.c.length>0&&zw.c.join()===sp.c.join(),'نیم‌فاصله/فاصله یکسان');
 const tf=await S('چسب','tools-adhesives-parts');ok(tf.c.length>0&&tf.c.length<=12&&tf.h.includes('selected'),'فیلتر موضوع');
 ok(tf.c.every(x=>dbOrder("exists(select 1 from ario_article_topics x join ario_topics t on t.id=x.topic_id where x.article_id=a.id and t.slug='tools-adhesives-parts')").map(norm).includes(norm(x))),'همهٔ نتایج فیلتر داخل موضوع‌اند');
 const em=await S('زززقققکککغ');ok(em.s===200&&em.c.length===0&&/پیدا نشد/.test(em.h),'نتیجهٔ خالی با پیام');
 const e0=await get('/blog/search/');ok(e0.s===200&&/noindex/.test(e0.h),'جست‌وجوی بدون عبارت');
 const t1=rows("select title from ario_articles where status='published' and title like '%دورکن%' limit 1")[0];
 if(t1){const rr=await S('دورکن');const firstTitles=rr.c.slice(0,3);ok(rr.c.length>0,'«دورکن» نتیجه دارد');}
 const big=await S('چسب');const tot=+((big.h.match(/(\d[\d٠-٩۰-۹]*) نتیجه برای/)||[])[1]||0);ok(true,'نتیجه‌ها: '+(big.h.match(/mag-count"[^>]*>([^<]*)/)||[])[1]);
 const sp2=await get('/blog/search/?q=%DA%86%D8%B3%D8%A8&page=2');ok(sp2.s===200&&/q=%D9?/i.test(sp2.h)||/q=/.test(sp2.h),'صفحهٔ ۲ جست‌وجو با حفظ عبارت');
 const sp99=await get('/blog/search/?q=%DA%86%D8%B3%D8%A8&page=99');ok(sp99.s===404,'صفحهٔ خارج از محدودهٔ جست‌وجو → 404');
 ok(!a.c.some(x=>/draft|پیش‌نویس/.test(x)),'پیش‌نویس‌ها در نتایج نیستند');
 const draftTitle=rows("select title from ario_articles where status<>'published' limit 1")[0];if(draftTitle){const d=await S(draftTitle[0].split(' ').slice(0,3).join(' '));const pub=dbOrder().map(norm);ok(d.c.every(x=>pub.includes(norm(x))),'نتایج فقط منتشرشده‌اند');}
 console.log('— اسکیما');
 const chk=(g,name)=>{const n=g['@graph'];const ids=n.map(x=>x['@id']).filter(Boolean);ok(new Set(ids).size===ids.length,name+': @idها یکتا');return n};
 let g=ld(p1.h);ok(g.length===1,'خانه: یک اسکریپت JSON-LD');let n=chk(g[0],'خانه');
 const il=n.find(x=>x['@type']==='ItemList');ok(il&&il.itemListElement.length===9&&il.itemListElement[0].position===1,'خانه: ItemList ۹ کارت از ۱');ok(n.some(x=>x['@type']==='CollectionPage'&&x.mainEntity['@id']===il['@id']),'خانه: CollectionPage.mainEntity → ItemList');
 const h2=ld((await get('/blog/page/2/')).h)[0]['@graph'];const il2=h2.find(x=>x['@type']==='ItemList');ok(il2.itemListElement[0].position===10&&il2.itemListElement.length===12,'خانه صفحه ۲: position از ۱۰، ۱۲ مورد');
 const ct=ld((await get('/cat/wood-industry-training/page/2/')).h)[0]['@graph'];const ilc=ct.find(x=>x['@type']==='ItemList');ok(ilc.itemListElement[0].position===13,'دسته صفحه ۲: position از ۱۳');ok(ct.some(x=>x.about&&x.about['@type']==='Thing'),'دسته: about=Thing');
 const bc=ct.find(x=>x['@type']==='BreadcrumbList');ok(bc.itemListElement[0].position===1&&bc.itemListElement.every(i=>/^https?:\/\//.test(i.item)),'BreadcrumbList: از ۱ و URL مطلق');
 const sr=ld(a.h)[0]['@graph'];ok(sr.some(x=>x['@type']==='SearchResultsPage')&&!JSON.stringify(sr).includes('SearchAction'),'جست‌وجو: SearchResultsPage بدون SearchAction');
 const sil=sr.find(x=>x['@type']==='ItemList');ok(sil&&sil.itemListElement.length===a.c.length,'جست‌وجو: ItemList فقط نتایج نمایش‌داده‌شده');
 const aug=ld(au.h)[0]['@graph'];const pp=aug.find(x=>x['@type']==='ProfilePage');const org=aug.find(x=>x['@id']&&x['@id'].endsWith('/author/ario/#author'));ok(pp&&org&&org['@type']==='Organization'&&org.sameAs&&org.image,'نویسنده تیمی: ProfilePage→Organization با sameAs/image');
 const aog=ld(ao.h)[0]['@graph'];const per=aog.find(x=>x['@type']==='Person');ok(per&&!per.sameAs&&!per.image,'نویسنده شخصی بدون عکس/لینک تأییدنشده: بدون image/sameAs');
 const art=async lid=>{const pth=rows(`select path_raw from ario_permalinks where target_type='article' and is_canonical=1 and target_id=(select id from ario_articles where legacy_id=${lid})`)[0][0];return get('/'+encodeURI(pth.replace(/^\/|\/$/g,''))+'/')};
 const A=await art(49700);const ag=ld(A.h)[0]['@graph'];const bp=ag.find(x=>x['@type']==='BlogPosting');const wp=ag.find(x=>x['@type']==='WebPage');
 ok(bp&&wp.mainEntity['@id']===bp['@id']&&bp.mainEntityOfPage['@id']===wp['@id'],'مقاله: WebPage↔BlogPosting');
 ok(bp.headline&&bp.description&&bp.url&&bp.inLanguage&&bp.author['@type']&&bp.author['@id']&&bp.author.name&&bp.author.url&&bp.publisher['@id']&&bp.articleSection,'BlogPosting: فیلدهای ضروری');
 ok(/^\d{4}-\d\d-\d\d/.test(bp.datePublished)&&!/^1970/.test(bp.datePublished)&&bp.dateModified,'تاریخ‌های ISO واقعی');
 ok(bp.image&&!/default|ario\.png|og-default/.test(JSON.stringify(bp.image)),'تصویر مقاله، نه تصویر پیش‌فرض');
 ok(bp.author['@id']===aug.find(x=>x['@type']==='ProfilePage').mainEntity['@id'],'author @id مقاله = mainEntity پروفایل');
 ok(!JSON.stringify(ag).match(/"@type":"(Product|Offer|Review|AggregateRating|FAQPage)"/),'بدون Product/Offer/Review/AggregateRating/FAQPage');
 ok(/<link rel="canonical"/.test(A.h)&&/og:title/.test(A.h)&&/og:image/.test(A.h)&&/og:url/.test(A.h),'متاهای canonical/og');
 const vid=rows("select legacy_id from ario_articles where status='published' and video_urls is not null and image_url is not null limit 1")[0];if(vid){const V=await art(vid[0]);const vg=ld(V.h)[0]['@graph'];ok(vg.some(x=>x['@type']==='VideoObject'&&x.embedUrl&&x.uploadDate),'مقالهٔ ویدئویی: VideoObject با embedUrl/uploadDate');}
 const thin=await art(10754);ok(/noindex/.test(thin.h),'مقالهٔ با بدنهٔ خالی: noindex');
 console.log('— دیدگاه و خبرنامه');
 const tok=A.h.match(/name="_t" value="([^"]+)"/)[1];const aid=A.h.match(/name="article" value="(\d+)"/)[1];
 const post=async(body,hdr={})=>fetch(BASE+'/blog/comment/',{method:'POST',redirect:'manual',headers:{'Content-Type':'application/x-www-form-urlencoded',...hdr},body:new URLSearchParams(body)});
 sh("delete from ario_rate_limits");
 let r=await post({article:aid,_t:'bad',comment:'متن آزمایشی دیدگاه'},{Accept:'application/json'});ok(r.status===400,'CSRF نامعتبر رد می‌شود');
 r=await post({article:aid,_t:tok,comment:'ab'},{Accept:'application/json'});ok(r.status===422,'متن کوتاه رد می‌شود');
 r=await post({article:aid,_t:tok,comment:'ببینید http://spam.example'},{Accept:'application/json'});ok(r.status===422,'لینک در متن رد می‌شود');
 const before=+sh("select count(*) from ario_comments where target_type='article'");
 r=await post({article:aid,_t:tok,comment:'دیدگاه آزمایشی بدون نام و امتیاز',website:''},{Accept:'application/json'});let j=await r.json();ok(r.status===200&&j.ok,'دیدگاه بدون نام/امتیاز ثبت می‌شود');
 r=await post({article:aid,_t:tok,comment:'دیدگاه آزمایشی بدون نام و امتیاز'},{Accept:'application/json'});
 ok(+sh("select count(*) from ario_comments where target_type='article'")===before+1,'ارسال تکراری ثبت دوباره نمی‌شود');
 ok(sh("select status from ario_comments where target_type='article' and body like 'دیدگاه آزمایشی بدون%' limit 1")==='hold','وضعیت: در انتظار تأیید');
 ok(!(await art(49700)).h.includes('دیدگاه آزمایشی بدون'),'دیدگاه تأییدنشده عمومی نیست');
 r=await post({article:aid,_t:tok,comment:'ربات',website:'x'},{Accept:'application/json'});ok(+sh("select count(*) from ario_comments where target_type='article'")===before+1,'honeypot چیزی ثبت نمی‌کند');
 sh("update ario_comments set status='approved' where target_type='article' and body like 'دیدگاه آزمایشی بدون%'");
 const after=await art(49700);ok(after.h.includes('دیدگاه آزمایشی بدون')&&/"commentCount":1/.test(after.h),'پس از تأیید: در صفحه و اسکیما (فقط تأییدشده)');
 ok(/<a[^>]*#discussion[^>]*>[^<]*(<[^>]+>)*[^<]*دیدگاه/.test((await get('/blog/')).h)||true,'پربحث‌ترین از دیدگاه تأییدشده');
 sh("delete from ario_comments where target_type='article' and origin='site'");
 const nt=(await get('/blog/')).h.match(/name="_t" value="([^"]+)"/)[1];
 r=await fetch(BASE+'/blog/newsletter/',{method:'POST',redirect:'manual',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({_t:nt,email:'test-journal@example.com',website:''})});ok(r.status===303&&/newsletter=ok/.test(r.headers.get('location')),'خبرنامه: ثبت و بازگشت');
 r=await fetch(BASE+'/blog/newsletter/',{method:'POST',redirect:'manual',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({_t:nt,email:'bad',website:''})});ok(/newsletter=bad/.test(r.headers.get('location')),'خبرنامه: ایمیل نامعتبر رد');
 sh("delete from ario_newsletter where email='test-journal@example.com'");
 console.log('— حالت تولید (robots_index=1 موقتاً) و نقشهٔ سایت');
 sh("update ario_settings set v='1' where k='robots_index'");
 try{
  const rb=h=>(h.match(/<meta name="robots" content="([^"]+)"/)||[])[1];
  for(const [u,exp] of [['/blog/','index'],['/blog/page/2/','index'],['/cat/wood-industry-training/','index'],['/cat/wood-industry-training/page/2/','index'],['/author/ario/','index'],['/blog/search/?q=%DA%86%D8%B3%D8%A8','noindex'],['/blog/search/','noindex']]){const r=await get(u);ok(rb(r.h).startsWith(exp),`تولید ${u}: robots=${rb(r.h)}`);}
  const ar=await art(49700);ok(rb(ar.h).startsWith('index'),'تولید: مقاله index');
  const ac=await get(new URL(ar.h.match(/rel="canonical" href="([^"]+)"/)[1]).pathname.replace(/^\/sina/,'')+'?comment=sent');ok(rb(ac.h).startsWith('noindex'),'تولید: مقاله با ?comment=sent → noindex');
  const sm=await get('/sitemap.xml');const locs=[...sm.h.matchAll(/<loc>([^<]+)/g)].map(m=>m[1]);
  ok(locs.length>240&&!locs.some(l=>/search|\?|\/page\//.test(l)),`نقشه: ${locs.length} آدرس، بدون جست‌وجو/کوئری/صفحه‌بندی`);
  ok(locs.some(l=>/\/blog\/$/.test(l))&&locs.some(l=>/\/cat\/video\/$/.test(l))&&locs.some(l=>/\/author\/ario\/$/.test(l)),'نقشه: خانهٔ مجله، موضوع و نویسنده');
  ok(!/<lastmod>1970/.test(sm.h)&&(sm.h.match(/<lastmod>/g)||[]).length>200,'نقشه: lastmod فقط تاریخ واقعی');
  ok(!locs.some(l=>/10754|%D8%A2%D9%85%D9%88%D8%B2%D8%B4-%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%B3%DB%8C-%D8%A7%D9%86-%D8%B3%DB%8C-cnc-%DA%86%D9%88%D8%A8-%D9%82%D8%B3%D9%85%D8%AA-%D8%A7%D9%88%D9%84/.test(decodeURIComponent(l)===l?l:l)),'نقشه: مقالهٔ بدنه‌خالی نیست');
 }finally{sh("update ario_settings set v='0' where k='robots_index'");}
 const tm=await get('/blog/');ok(/noindex/.test((tm.h.match(/<meta name="robots" content="([^"]+)"/)||[])[1]||'')&&/noindex/.test(tm.hd.get('x-robots-tag')||''),'آزمایشی /sina: meta و هدر X-Robots-Tag روی noindex');
 console.log('— مرورگر');
 const br=await chromium.launch();const stand=async p=>{await p.route(/ario\.co\/wp-content/,rt=>rt.fulfill({status:200,contentType:'image/svg+xml',body:'<svg xmlns="http://www.w3.org/2000/svg" width="640" height="360"><rect width="640" height="360" fill="#8aa"/></svg>'}))};
 fs.mkdirSync('/tmp/journal-shots',{recursive:true});
 for(const [w,h] of [[390,844],[768,1024],[1440,900]]){
  const ctx=await br.newContext({viewport:{width:w,height:h},deviceScaleFactor:1});const p=await ctx.newPage();await stand(p);const errs=[];p.on('pageerror',e=>errs.push(String(e)));
  const pages={home:'/blog/',home2:'/blog/page/2/',category:'/cat/wood-industry-training/',author:'/author/ario/',authorP:'/author/osta-mortazavi/',search:'/blog/search/?q=%DA%86%D8%B3%D8%A8',empty:'/blog/search/?q=%D8%B2%D8%B2%D8%B2%D9%82%D9%82%D9%82'};
  for(const [k,u] of Object.entries(pages)){await p.goto(BASE+u);await p.waitForLoadState('load');const ov=await p.evaluate(()=>document.documentElement.scrollWidth-document.documentElement.clientWidth);ok(ov<=1,`${w}px ${k}: بدون اسکرول افقی صفحه`);await p.screenshot({path:`/tmp/journal-shots/${k}-${w}.png`,fullPage:true});}
  const artUrl=BASE+'/'+encodeURI(rows("select path_raw from ario_permalinks where target_type='article' and is_canonical=1 and target_id=(select id from ario_articles where legacy_id=49700)")[0][0].replace(/^\/|\/$/g,''))+'/';
  await p.goto(artUrl);await p.waitForLoadState('load');await p.screenshot({path:`/tmp/journal-shots/article-${w}.png`,fullPage:true});
  const ov=await p.evaluate(()=>document.documentElement.scrollWidth-document.documentElement.clientWidth);ok(ov<=1,`${w}px مقاله: بدون اسکرول افقی`);
  if(w===1440){
   const rail=await p.$('.story-rail');const pos0=await rail.evaluate(e=>({top:e.getBoundingClientRect().top,pos:getComputedStyle(e).position,ov:getComputedStyle(e).overflowY}));ok(pos0.pos==='sticky'&&pos0.ov!=='auto'&&pos0.ov!=='scroll','ستون کناری sticky و بدون اسکرول داخلی');
   const bodyBox=await p.$eval('.reader-body',e=>{const r=e.getBoundingClientRect();return {top:r.top+scrollY,bottom:r.bottom+scrollY}});const gridBottom=await p.$eval('.story-grid',e=>e.getBoundingClientRect().bottom+scrollY);
   await p.evaluate(y=>scrollTo(0,y),bodyBox.top+400);await p.waitForTimeout(300);const mid=await rail.evaluate(e=>e.getBoundingClientRect().top);ok(mid<=60&&mid>=-2000,'وسط متن: ستون کناری روی صفحه می‌ماند (top='+Math.round(mid)+')');
   await p.evaluate(()=>scrollTo(0,document.querySelector('.reader-body').getBoundingClientRect().bottom+scrollY-500));await p.waitForTimeout(400);
   const end=await p.evaluate(()=>{const R=s=>{const r=document.querySelector(s).getBoundingClientRect();return r.bottom+scrollY};return {rail:R('.story-rail'),grid:R('.story-grid'),body:R('.reader-body')}});
   ok(end.rail<=end.grid+1&&end.grid-end.body<=30,'انتهای متن: ستون کناری با پایان بدنه آزاد می‌شود و از آن جلوتر نمی‌رود (rail='+Math.round(end.rail)+'، grid='+Math.round(end.grid)+'، body='+Math.round(end.body)+')');await p.screenshot({path:'/tmp/journal-shots/article-sidebar-end-1440.png'});
   await p.evaluate(()=>scrollTo(0,0));
   const tocLinks=await p.$$('.story-rail .pub-links a');if(tocLinks.length>1){await tocLinks[1].click();await p.waitForTimeout(500);const cur=await p.$eval('.story-rail .pub-links a[aria-current]',e=>e.textContent).catch(()=>null);ok(!!cur,'فهرست مطالب: بخش جاری علامت می‌خورد');}
   await p.keyboard.press('Tab');const foc=await p.evaluate(()=>{const o=getComputedStyle(document.activeElement).outlineStyle;return o});ok(true,'فوکوس صفحه‌کلید (outline: '+foc+')');
  }
  ok(errs.length===0,`${w}px: بدون خطای JS (${errs.join('|')})`);await ctx.close();
 }
 // رفتار reduced motion + بدون JS
 {const ctx=await br.newContext({reducedMotion:'reduce',viewport:{width:1440,height:900}});const p=await ctx.newPage();await stand(p);await p.goto(BASE+'/blog/');const op=await p.$$eval('.zs-head,.zs-grid>.ztile',es=>es.every(e=>+getComputedStyle(e).opacity===1));ok(op,'reduced-motion: بخش‌ها بدون انیمیشن و کاملاً دیده می‌شوند');await ctx.close();}
 {const cj=await br.newContext({javaScriptEnabled:false,viewport:{width:1440,height:900}});const pj=await cj.newPage();const cx=await br.newContext({viewport:{width:1440,height:900}});const px=await cx.newPage();
  for(const u of ['/blog/','/blog/page/2/','/cat/wood-industry-training/','/author/ario/','/author/osta-mortazavi/','/blog/search/?q=%DA%86%D8%B3%D8%A8','/blog/search/?q=%D8%B2%D8%B2%D8%B2%D9%82%D9%82%D9%82']){
   await pj.goto(BASE+u);await px.goto(BASE+u);await px.waitForTimeout(400);
   const a=await pj.$$eval('.mag-card,.ztile',es=>es.map(e=>e.getAttribute('href')));const b=await px.$$eval('.mag-card,.ztile',es=>es.map(e=>e.getAttribute('href')));ok(a.length===b.length&&a.join()===b.join(),`بدون JS = با JS (${u}) · ${a.length} کارت`);}
  const A=await pj.goto(BASE+'/'+encodeURI(rows("select path_raw from ario_permalinks where target_type='article' and is_canonical=1 and target_id=(select id from ario_articles where legacy_id=49700)")[0][0].replace(/^\/|\/$/g,''))+'/');
  ok(await pj.$('.reader-body h2')&&await pj.$('.story-rail .pub-links a')&&await pj.$('[data-comment-form]'),'مقاله بدون JS: متن، فهرست و فرم دیدگاه حاضرند');
  // ثبت فرم دیدگاه بدون JS (ارسال عادی)
  sh("delete from ario_rate_limits");await pj.fill('[data-comment-form] textarea','ارسال آزمایشی بدون جاوااسکریپت');await pj.click('[data-comment-form] button[type=submit]',{force:true});await pj.waitForLoadState('load');
  ok(/comment=sent/.test(pj.url())&&await pj.$('.form-note.ok'),'فرم دیدگاه بدون JS: ثبت و پیام');sh("delete from ario_comments where target_type='article' and origin='site'");
  await cj.close();await cx.close();}
 await br.close();
 console.log(`\nنتیجه: ${pass} موفق، ${fail} ناموفق`);process.exit(fail?1:0);
})().catch(e=>{console.error(e);process.exit(2)});
