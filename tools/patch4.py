import re
# 1) استخراج: بخشی از مشخصات K945S به مشخصه رکورد متصل می‌شود
p = '/home/user/ario-cms/tools/extract_k945s.py'
s = open(p, encoding='utf-8').read()
old = '''"groups": [{"title": T(g.find("h3")), "items": [{"name": T(r.find("dt")), "value": T(r.find("dd"))} for r in g.select("dl > div")]} for g in sd.select(".spec-data > div") if g.find("dl")]}'''
new = '''"groups": [{"title": T(g.find("h3")), "items": [dict({"name": T(r.find("dt")), "value": T(r.find("dd"))}, **({"attr": SPEC_BIND[T(r.find("dt"))]} if T(r.find("dt")) in SPEC_BIND else {})) for r in g.select("dl > div")]} for g in sd.select(".spec-data > div") if g.find("dl")]}'''
assert old in s
s = s.replace(old, new)
s = s.replace('sd = main.select_one("#specs")', '# فقط مقدارهایی که در طرح همان مقدار خام رکورد هستند (بدون توضیح تکمیلی) به مشخصه متصل می‌شوند\nSPEC_BIND = {"مکانیزم ریل": "مکانیزم ریل", "قدرت موتور پایه": "قدرت موتور", "برند": "برند"}\nsd = main.select_one("#specs")')
open(p, 'w', encoding='utf-8').write(s)

# 2) رندر: مقدار متصل از مشخصه رکورد
p = '/home/user/ario-cms/ario/_app/controllers/ProductController.php'
s = open(p, encoding='utf-8').read()
old = """            foreach ($B['spec_groups']['groups'] as $g) { $h .= '<div><h3>' . e($g['title']) . '</h3><dl>'; foreach ($g['items'] as $it) $h .= '<div><dt>' . e($it['name']) . '</dt><dd>' . e($it['value']) . '</dd></div>'; $h .= '</dl></div>'; }"""
new = """            $byName = []; foreach ($d['attrs'] as $a) $byName[$a['name']] = $a;
            foreach ($B['spec_groups']['groups'] as $g) {
                $h .= '<div><h3>' . e($g['title']) . '</h3><dl>';
                foreach ($g['items'] as $it) {
                    $val = $it['value'];
                    if (isset($it['attr'])) { if (!isset($byName[$it['attr']])) continue; $val = Plp::digits($byName[$it['attr']]['raw_value']); }   // مقدار از مشخصه رکورد
                    $h .= '<div><dt>' . e($it['name']) . '</dt><dd>' . e($val) . '</dd></div>';
                }
                $h .= '</dl></div>';
            }"""
assert old in s
s = s.replace(old, new)
open(p, 'w', encoding='utf-8').write(s)

# 3) آزمون‌ها
p = '/home/user/ario-cms/tests/e2e-flow.js'
s = open(p, encoding='utf-8').read()
s = s.replace("sql('SELECT COUNT(*) FROM ario_permalinks') === '270'", "sql(\"SELECT COUNT(*) FROM ario_permalinks WHERE target_type='product'\") === '270'")
open(p, 'w', encoding='utf-8').write(s)
p = '/home/user/ario-cms/tests/e2e-extra.js'
s = open(p, encoding='utf-8').read()
s = s.replace("""const pid = home.match(/name="product" value="(\\d+)"/)[1];""", """const pid = home.match(/data-product="(\\d+)"/)[1];""")
open(p, 'w', encoding='utf-8').write(s)
print('ok')
