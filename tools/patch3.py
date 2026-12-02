p = '/home/user/ario-cms/tests/e2e-flow.js'
s = open(p, encoding='utf-8').read()
marker = "  // ── دفتر URL"
add = """  // ── نوشته‌ها با محتوا (ورود مرحله‌ای از پنل)
  await upload('wp_post_content', POSTS, 'real'); await runAll();
  log(sql('SELECT COUNT(*) FROM ario_articles') === '286' && sql("SELECT COUNT(*) FROM ario_articles WHERE status='published'") === '235', 'مقاله‌ها: ۲۸۶ رکورد (۲۳۵ منتشرشده، ۵۱ پیش‌نویس) · خطا: ' + sql("SELECT COUNT(*) FROM ario_import_rows WHERE action='error'"));
  log(sql("SELECT COUNT(*) FROM ario_articles WHERE source_date LIKE '1970%' AND date_flag='date_1970'") === '28', 'تاریخ‌های ۱۹۷۰ مقاله‌ها حفظ و علامت‌گذاری شد (۲۸)');
  log(sql("SELECT COUNT(*) FROM ario_permalinks WHERE target_type='article' AND is_canonical=0") >= '1', 'Permalink متفاوت به‌عنوان نام دیگر ثبت شد (بدون ریدایرکت): ' + sql("SELECT COUNT(*) FROM ario_permalinks WHERE target_type='article' AND is_canonical=0"));
"""
assert marker in s
s = s.replace(marker, add + marker, 1)
open(p, 'w', encoding='utf-8').write(s)
print('ok')
