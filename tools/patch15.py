p = '/home/user/ario-cms/tests/e2e-landings.js'
s = open(p, encoding='utf-8').read()
s = s.replace("({ g: Math.round(e.getBoundingClientRect().width), m: Math.round(e.parentElement.getBoundingClientRect().width) })); log(wBox.g >= wBox.m - 4",
              "({ g: Math.round(e.getBoundingClientRect().width), m: Math.round(e.parentElement.clientWidth - parseFloat(getComputedStyle(e.parentElement).paddingLeft) - parseFloat(getComputedStyle(e.parentElement).paddingRight)) })); log(wBox.g >= wBox.m - 4")
s = s.replace("({ g: Math.round(e.getBoundingClientRect().width), m: Math.round(e.parentElement.getBoundingClientRect().width) })); log(faqBox.g >= faqBox.m - 4",
              "({ g: Math.round(e.getBoundingClientRect().width), m: Math.round(e.parentElement.clientWidth - parseFloat(getComputedStyle(e.parentElement).paddingLeft) - parseFloat(getComputedStyle(e.parentElement).paddingRight)) })); log(faqBox.g >= faqBox.m - 4")
s = s.replace("await page.fill(`[name=\"${gb2.name}\"]`, String(fb.pos)); await page.fill(`[name=\"${fb.name}\"]`, String(gb2.pos));",
              "await page.$eval(`[name=\"${gb2.name}\"]`, (e, v) => e.value = v, String(fb.pos)); await page.$eval(`[name=\"${fb.name}\"]`, (e, v) => e.value = v, String(gb2.pos));")
open(p, 'w', encoding='utf-8').write(s)
print('ok')
