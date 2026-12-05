/* ممیزی پیوندها: هر href داخلی در صفحه‌های مجله باید زیر مسیر پایه بماند و پاسخ ۲۰۰ یا ۳۰۱ بدهد. */
const BASE=process.env.BASE||'http://127.0.0.1:8081/sina';const {execFileSync}=require('child_process');
const origin=new URL(BASE).origin,prefix=new URL(BASE).pathname.replace(/\/$/,'');
const arts=execFileSync('mysql',['--default-character-set=utf8mb4',process.env.DB||'ario_test','-N','-B','-e',"select pl.path_raw from ario_permalinks pl join ario_articles a on a.id=pl.target_id where pl.target_type='article' and pl.is_canonical=1 and a.status='published' order by rand() limit 25"],{encoding:'utf8'}).trim().split('\n').map(p=>'/'+(p.includes('%')?p.replace(/^\/|\/$/g,''):encodeURI(p.replace(/^\/|\/$/g,'')))+'/');
const pages=['/blog/','/blog/page/2/','/blog/page/20/','/blog/search/?q=cnc','/author/ario/','/author/osta-mortazavi/','/author/farshid-fallah/','/author/mehdi-mohebi/','/author/editor/',...['wood-industry-training','woodworking-machinery','wood-industry-news','buying-guide','review-wood-industry','tools-adhesives-parts','wood-industry-brands','video'].map(s=>'/cat/'+s+'/'),...arts].map(p=>prefix+p);
(async()=>{const seen=new Map();let bad=0;
 for(const p of pages){const r=await fetch(origin+p);const h=await r.text();if(r.status!==200){console.log('FAIL page',p,r.status);bad++;continue}
  for(const m of h.matchAll(/(?:href|src)="([^"#]+)/g)){let u=m[1].replace(/&amp;/g,'&');if(u.startsWith(origin))u=u.slice(origin.length);if(!/^(\/|https?:|tel:|mailto:|javascript:|data:)/.test(u)){console.log('FAIL href نسبی نامعتبر:',u,'در',p);bad++;continue}if(/^(mailto:|tel:|javascript:|https?:\/\/(?!ario\.co|127))/.test(u)||u.startsWith('data:'))continue;
   if(/^https?:\/\/(www\.)?ario\.co/.test(u)){continue}   // تصویرهای هات‌لینک‌شدهٔ دامنهٔ اصلی (روی هاست واقعی همان دامنه است)
   if(u.startsWith('/')&&!u.startsWith(prefix+'/')&&u!==prefix){console.log('FAIL بدون پیشوند:',u,'در',p);bad++;continue}
   if(!seen.has(u))seen.set(u,null)}}
 const list=[...seen.keys()];let n=0;
 for(const u of list){const r=await fetch(origin+u,{redirect:'manual'});if(![200,301,302].includes(r.status)){console.log('FAIL',r.status,u);bad++}n++}
 console.log(`صفحه‌ها: ${pages.length} · پیوند/دارایی یکتا: ${list.length} · ناموفق: ${bad}`);process.exit(bad?1:0)})()
