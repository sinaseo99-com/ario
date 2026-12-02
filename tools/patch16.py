p = '/home/user/ario-cms/tests/e2e-landings.js'
s = open(p, encoding='utf-8').read()
old = "log(before.includes('پرسش تازه دسته از پنل؟') && !after.includes('پرسش تازه دسته از پنل؟') && after.indexOf('راهنمای انتخاب دورکن') < after.indexOf('سؤالات متداول'),"
new = "await page.goto(BASE + DORKAN); const guideFirst = await page.evaluate(() => !!(document.querySelector('.guide-reader').compareDocumentPosition(document.querySelector('.industry-faq')) & Node.DOCUMENT_POSITION_FOLLOWING)); log(before.includes('پرسش تازه دسته از پنل؟') && !after.includes('پرسش تازه دسته از پنل؟') && guideFirst,"
assert old in s
s = s.replace(old, new)
open(p, 'w', encoding='utf-8').write(s)
print('ok')
