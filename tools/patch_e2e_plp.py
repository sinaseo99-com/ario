import re
p = '/home/user/ario-cms/tests/e2e-plp.js'
s = open(p, encoding='utf-8').read()
s = s.replace("""  const first = await page.$('.facet-group[data-key="برند"] input[type=checkbox]'); const firstLabel = await first.evaluate(e => e.nextElementSibling.textContent);
  await Promise.all([page.waitForNavigation(), first.check()]);""", """  const brandBoxes = page.locator('.facet-group[data-key="برند"] input[type=checkbox]'); const firstLabel = await brandBoxes.first().evaluate(e => e.nextElementSibling.textContent);
  await Promise.all([page.waitForNavigation(), brandBoxes.first().check()]);""")
s = s.replace("""  const second = (await page.$$('.facet-group[data-key="برند"] input[type=checkbox]'))[1];
  if (second) { await Promise.all([page.waitForNavigation(), second.check()]);""", """  const second = brandBoxes.nth(1);
  if (await second.count()) { await Promise.all([page.waitForNavigation(), second.check()]);""")
s = s.replace("""  const picks = await page.$$('.pick'); await picks[0].check();""", """  const picks = page.locator('.pick'); await picks.nth(0).check();""")
s = s.replace("""await picks[1].check(); await picks[2].check();""", """await picks.nth(1).check(); await picks.nth(2).check();""")
s = s.replace("""await picks[3].isDisabled()""", """await picks.nth(3).isDisabled()""")
s = s.replace("""await (await page.$$('.pick'))[i].uncheck();""", """await page.locator('.pick').nth(i).uncheck();""")
s = s.replace("""const mp_picks = await mp.$$('.pick'); await mp_picks[0].check(); await mp_picks[1].check();""", """await mp.locator('.pick').nth(0).check(); await mp.locator('.pick').nth(1).check();""")
open(p, 'w', encoding='utf-8').write(s)
print('patched')
