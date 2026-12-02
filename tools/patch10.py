p = '/home/user/ario-cms/tests/e2e-admin2.js'
s = open(p, encoding='utf-8').read()
s = s.replace("  const pid = sql('select id from ario_products where legacy_id=41802');", "  sql('delete from ario_rate_limits');   // پنجره محدودیت نرخ مجموعه‌های قبلی آزمون پاک شود\n  const pid = sql('select id from ario_products where legacy_id=41802');", 1)
open(p, 'w', encoding='utf-8').write(s)

p = '/home/user/ario-cms/ario/_app/controllers/ProductController.php'
s = open(p, encoding='utf-8').read()
old = """<span class="thumbview"><img alt="" loading="lazy" src="' . e($u) . '"></span>' . ($i === 0 ? 'نمای کامل'"""
new = """<span class="thumbview"><img alt="" loading="lazy" src="' . e($u) . '" onerror="this.remove()"></span>' . ($i === 0 ? 'نمای کامل'"""
assert old in s
s = s.replace(old, new)
open(p, 'w', encoding='utf-8').write(s)

p = '/home/user/ario-cms/tools/run-all-tests.sh'
s = open(p, encoding='utf-8').read()
s = s.replace("node tests/e2e-admin2.js  > /tmp/t5.txt 2>&1\nnode tests/e2e-plp.js     > /tmp/t4.txt 2>&1", "node tests/e2e-plp.js     > /tmp/t4.txt 2>&1\nnode tests/e2e-admin2.js  > /tmp/t5.txt 2>&1")
open(p, 'w', encoding='utf-8').write(s)
print('ok')
