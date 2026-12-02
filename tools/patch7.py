p = '/home/user/ario-cms/tests/e2e-admin2.js'
s = open(p, encoding='utf-8').read()
s = s.replace("await anon.get(BASE + '/product/'); await page.goto(BASE + '/admin/products/' + p31);", "await anon.get(BASE + '/product/?q=Kama'); await page.goto(BASE + '/admin/products/' + p31);")
s = s.replace("const lst = await (await anon.get(BASE + '/product/')).text();", "const lst = await (await anon.get(BASE + '/product/?q=Kama')).text();")
s = s.replace("!h3.includes(dtitle.slice(0, 25))", "!h3.includes(dtitle)")
open(p, 'w', encoding='utf-8').write(s)
print('ok')
