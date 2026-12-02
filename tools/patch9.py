p = '/home/user/ario-cms/tests/e2e-admin2.js'
s = open(p, encoding='utf-8').read()
marker = "  await b.close(); console.log(fails"
add = """  // ── فرم خدمات (صفحه تعمیر و نگهداری): واقعی، ضد تکرار
  const svcPath = '/' + ['تعمیر-سرویس-نگهداری-ماشین-آلات-چوب'].map(encodeURIComponent).join('/') + '/';
  const sp = await (await anon.get(BASE + svcPath)).text(); log(sp.includes('data-service-form') && !sp.includes('پیش‌نمایش فرم؛ برای پیگیری'), 'صفحه خدمات: فرم نمایشی طرح با فرم واقعی جایگزین شد');
  const sc = sp.match(/name="csrf" value="([^"]+)"/)[1]; const sk = 'svc-' + Date.now();
  const sfm = { csrf: sc, key: sk, name: 'متقاضی خدمات', mobile: '۰۹۱۲۷۷۷۸۸۹۹', model: 'Felder K945S', issue: 'نیاز به سرویس دوره‌ای تسمه', website: '' };
  const s1 = await anon.post(BASE + '/service-request', { form: sfm, headers: { Accept: 'application/json' } }); const s2 = await anon.post(BASE + '/service-request', { form: sfm, headers: { Accept: 'application/json' } });
  log((await s1.json()).ok && (await s2.json()).duplicate === true && sql("select count(*) from ario_leads where form_type='service'") === '1', 'درخواست خدمات ثبت شد و ارسال دوباره فقط یک لید دارد');
  const sbad = await anon.post(BASE + '/service-request', { form: { ...sfm, key: 'x' + sk, mobile: '123' }, headers: { Accept: 'application/json' } }); log(sbad.status() === 422, 'موبایل نامعتبر در فرم خدمات رد شد');
  log(sql("select concat(form_type,'|',product_model,'|',mobile,'|',config_note) from ario_leads where form_type='service'") === 'service|Felder K945S|09127778899|نیاز به سرویس دوره‌ای تسمه', 'مقادیر فرم خدمات و یکسان‌سازی موبایل درست ذخیره شد');
"""
assert marker in s
s = s.replace(marker, add + marker, 1)
open(p, 'w', encoding='utf-8').write(s)
print('ok')
