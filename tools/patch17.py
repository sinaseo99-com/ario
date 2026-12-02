p = '/home/user/ario-cms/tools/build-update.php'
s = open(p, encoding='utf-8').read()
s = s.replace("$z->addFromString('manifest.json', $manifest); $z->addFromString('manifest.sig', base64_encode($sig));\nforeach ($files as $p => $_h) $z->addFile(rtrim($dir, '/') . '/' . $p, 'files/' . $p);",
"$z->addFromString('manifest.json', $manifest); if (!getenv('ARIO_NOSIG')) $z->addFromString('manifest.sig', base64_encode($sig));\nforeach ($files as $p => $_h) { if (getenv('ARIO_TAMPER')) $z->addFromString('files/' . $p, file_get_contents(rtrim($dir, '/') . '/' . $p) . ' '); else $z->addFile(rtrim($dir, '/') . '/' . $p, 'files/' . $p); }")
open(p, 'w', encoding='utf-8').write(s)

p = '/home/user/ario-cms/tests/e2e-ops.js'
s = open(p, encoding='utf-8').read()
import re
i = s.index("  sh('php /home/user/ario-cms/tools/build-update.php /tmp/upd1 0.1.5-test /tmp/update-t.zip');")
j = s.index("  msg = await upd('/tmp/update-ok.zip'); log(msg.includes('جدیدتر')")
new = """  sh('ARIO_TAMPER=1 php /home/user/ario-cms/tools/build-update.php /tmp/upd1 0.1.5-test /tmp/update-tamper.zip'); msg = await upd('/tmp/update-tamper.zip'); log(msg.includes('خلاصه فایل'), 'بسته دست‌کاری‌شده (امضا معتبر، فایل تغییرکرده) رد شد: ' + msg.slice(0, 90));
  sh('ARIO_NOSIG=1 php /home/user/ario-cms/tools/build-update.php /tmp/upd1 0.1.6-test /tmp/update-nosig.zip'); msg = await upd('/tmp/update-nosig.zip'); log(msg.includes('امضا'), 'بسته بدون امضا رد شد');
"""
s = s[:i] + new + s[j:]
old = s[s.index("  const okBefore ="):s.index("  sql('ario_test', \"update ario_settings set v='0' where k='test_fail_backup'\");")]
new2 = """  const okBefore = sql('ario_test', "select group_concat(id order by id) from ario_backups where state='ok'"); await bk();
  const failedN = sql('ario_test', "select count(*) from ario_backups where state='failed'"), okAfter = sql('ario_test', "select group_concat(id order by id) from ario_backups where state='ok'"), zipN = sh(`ls ${W1}/_storage/backups/*.zip | wc -l`);
  log(failedN === '1' && okAfter === okBefore && zipN === '4', `بکاپ ناموفق: ${failedN} ردیف failed؛ بکاپ‌های سالم ${okBefore} → ${okAfter}؛ فایل‌ها ${zipN} (دست‌نخورده)`);
"""
s = s.replace(old, new2)
open(p, 'w', encoding='utf-8').write(s)
print('ok')
