p = '/home/user/ario-cms/tests/e2e-plp.js'
s = open(p, encoding='utf-8').read()
s = s.replace("await pg.evaluate(() => document.querySelector('#specs').scrollIntoView()); await pg.waitForTimeout(150);",
              "await pg.evaluate(() => scrollTo({ top: document.querySelector('#specs').getBoundingClientRect().top + scrollY - 10, behavior: 'instant' })); await pg.waitForTimeout(200);")
s = s.replace("await pg.evaluate(() => document.querySelector('.pdp-related')?.scrollIntoView()); await pg.waitForTimeout(150);",
              "await pg.evaluate(() => { const r = document.querySelector('.pdp-related'); if (r) scrollTo({ top: r.getBoundingClientRect().top + scrollY - 20, behavior: 'instant' }); }); await pg.waitForTimeout(200);")
s = s.replace("await pg.evaluate(y => scrollTo(0, y), endY); await pg.waitForTimeout(100);", "await pg.evaluate(y => scrollTo({ top: y, behavior: 'instant' }), endY); await pg.waitForTimeout(200);")
s = s.replace("await pg.evaluate(() => scrollTo(0, document.body.scrollHeight)); await pg.waitForTimeout(100);", "await pg.evaluate(() => scrollTo({ top: document.body.scrollHeight, behavior: 'instant' })); await pg.waitForTimeout(200);")
s = s.replace("await page.click('.pdp-nav a[href=\"#video\"]'); await page.waitForTimeout(400);", "await page.click('.pdp-nav a[href=\"#video\"]'); await page.waitForTimeout(900);")
open(p, 'w', encoding='utf-8').write(s)

p = '/home/user/ario-cms/ario/assets/plp.js'
s = open(p, encoding='utf-8').read()
s = s.replace("""    const params = new URLSearchParams(new FormData(form));""", """    const params = new URLSearchParams(); for (const [k, v] of new FormData(form)) if (String(v).trim() !== '') params.append(k, v);   // مقدار خالی (مثل حداقل ظرفیت) ارسال نمی‌شود""")
open(p, 'w', encoding='utf-8').write(s)

p = '/home/user/ario-cms/ario/assets/ario.css'
s = open(p, encoding='utf-8').read()
s = s.replace(".filter-drawer{margin:0;margin-inline-start:auto;inset-inline-end:0;inset-inline-start:auto;height:100%;max-height:100%;width:min(420px,92vw);border:0;padding:16px;overflow:auto}",
              ".filter-drawer{position:fixed;margin:0;top:0;bottom:0;right:0;left:auto;height:100%;max-height:100%;width:min(420px,92vw);border:0;padding:16px;overflow:auto;border-radius:18px 0 0 18px}")
s += """
.pdp .readmore{max-width:none}
.pdp .readmore-rule svg{width:16px;height:16px}
.state-badge span{display:inline-block;background:#e8eff2;color:#192e4b;border-radius:100px;padding:3px 14px;font-size:13px;font-weight:700}
.pdp .feedback-list{list-style:none;padding:0;display:grid;gap:12px}.pdp .feedback-list li{background:#fff;border:1px solid #e3e8ea;border-radius:14px;padding:12px 16px}
.pdp details.feedback form{display:grid;gap:10px;max-width:560px;margin-top:10px}.pdp details.feedback textarea,.pdp details.feedback input,.pdp details.feedback select{padding:9px 11px;border:1px solid #b9c2c6;border-radius:9px;font:inherit;width:100%}
.pdp .player{position:relative;aspect-ratio:16/9;background:#0e1c2e;border-radius:16px;overflow:hidden;margin-block:10px}.pdp .player iframe{position:absolute;inset:0;width:100%;height:100%;border:0}
.pdp .player .watch{position:absolute;inset:0;width:100%;border:0;background:none;color:#fff;cursor:pointer;display:grid;place-items:center}.pdp .player .watch img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:.8}.pdp .player .watch strong{position:relative;background:#192e4bcc;padding:10px 18px;border-radius:100px}
.pdp .noimage{display:grid;place-items:center;min-height:260px;color:#566574;background:#eef2f4;border-radius:24px}
.pdp .pdp-related{margin-top:48px}
.pdp-nav a[aria-current]{background:#fff;color:#192e4b;box-shadow:0 2px 6px #19344a15;border-radius:9px}
"""
open(p, 'w', encoding='utf-8').write(s)
print('ok')
