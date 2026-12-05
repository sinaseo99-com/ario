<?php
declare(strict_types=1);
/** نصب‌کننده گرافیکی آریو: پیش‌نیازها ← اتصال دیتابیس ← جدول‌ها و مدیر ← قفل نصب. */
define('ARIO_ROOT', dirname(__DIR__));
require ARIO_ROOT . '/_app/bootstrap.php';
use Ario\{Base, Config, Installer, Http};
$B = Base::detect();                      // مثلاً /sina؛ در ریشهٔ دامنه خالی
Installer::ensureHtaccess();             // قوانین rewrite در بلوک مدیریت‌شده (بخش‌های دیگر .htaccess حفظ می‌شود)

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
if (is_file(ARIO_STORAGE . '/install.lock')) {
    http_response_code(403);
    exit('<!doctype html><meta charset="utf-8"><body style="font-family:sans-serif;direction:rtl;padding:3rem"><h1>نصب قبلاً انجام شده است</h1><p>برای امنیت، پوشه <code dir="ltr">install/</code> را از هاست حذف کنید. ورود به پنل: <a href="' . $B . '/admin/">' . $B . '/admin/</a></p>');
}
// cookie دوتایی برای CSRF (پیش از نصب نشست/کلید برنامه وجود ندارد)
$tok = $_COOKIE['ario_inst'] ?? '';
if (!preg_match('/^[a-f0-9]{32}$/', $tok)) { $tok = bin2hex(random_bytes(16)); setcookie('ario_inst', $tok, ['path' => $B . '/install/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => Http::isHttps()]); }
$good = fn() => hash_equals($tok, (string)($_POST['t'] ?? ''));

if (Http::method() === 'POST' && ($_POST['action'] ?? '') === 'test') {
    if (!$good()) Http::json(['ok' => false, 'message' => 'نشست نصب منقضی شد؛ صفحه را تازه کنید.'], 400);
    Http::json(Installer::testDb(trim((string)$_POST['db_host']), trim((string)$_POST['db_name']), trim((string)$_POST['db_user']), (string)$_POST['db_pass'], trim((string)$_POST['db_prefix'])));
}

$checks = Installer::preflight();
$mediaGuess = preg_match('#^(/home\d*/[^/]+/(?:public_html|www|htdocs))(?:/|$)#', str_replace('\\', '/', (string)realpath(ARIO_ROOT)), $mm) && is_dir($mm[1] . '/wp-content/uploads') ? $mm[1] . '/wp-content/uploads' : '';
$resumable = false;
$okAll = Installer::preflightOk($checks);
$result = null; $error = '';
if (Http::method() === 'POST' && ($_POST['action'] ?? '') === 'install') {
    if (!$good()) $error = 'نشست نصب منقضی شد؛ صفحه را تازه کنید.';
    elseif (!$okAll) $error = 'پیش‌نیازهای اجباری برآورده نیست.';
    elseif (($_POST['admin_pass'] ?? '') !== ($_POST['admin_pass2'] ?? '')) $error = 'گذرواژه و تکرار آن یکی نیست.';
    else {
        try {
            $result = Installer::install([
                'db_host' => trim((string)$_POST['db_host']), 'db_name' => trim((string)$_POST['db_name']), 'db_user' => trim((string)$_POST['db_user']),
                'db_pass' => (string)$_POST['db_pass'], 'db_prefix' => trim((string)$_POST['db_prefix']) ?: 'ario_',
                'admin_user' => trim((string)$_POST['admin_user']), 'admin_pass' => (string)$_POST['admin_pass'], 'admin_name' => trim((string)($_POST['admin_name'] ?? '')),
                'site_name' => trim((string)($_POST['site_name'] ?? '')), 'demo' => ($_POST['demo'] ?? '') === '1',
                'resume' => ($_POST['resume'] ?? '') === '1', 'base_path' => $B, 'test_mode' => ($_POST['test_mode'] ?? '') === '1',
                'localize_hosts' => trim((string)($_POST['localize_hosts'] ?? '')), 'media_source' => trim((string)($_POST['media_source'] ?? '')),
            ]);
        } catch (Throwable $e) { $error = $e->getMessage(); }
    }
}
$v = fn(string $k, string $d = '') => htmlspecialchars((string)($_POST[$k] ?? $d), ENT_QUOTES, 'UTF-8');
?><!doctype html><html dir="rtl" lang="fa"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>نصب آریو</title>
<style>
@font-face{font-family:Vazir;src:url(../assets/media/fa.woff2) format("woff2");font-weight:100 900;font-display:swap}
body{font-family:Vazir,Tahoma,sans-serif;background:#f6f5f1;color:#1c2733;margin:0;line-height:1.8}main{max-width:820px;margin:0 auto;padding:24px 16px 60px}
h1{color:#192e4b}.box{background:#fff;border:1px solid #d6dbdc;border-radius:14px;padding:18px;margin-bottom:18px}
table{width:100%;border-collapse:collapse}td,th{padding:6px 8px;border-bottom:1px solid #e8ecee;text-align:start;font-size:14px}
.ok{color:#14532d}.bad{color:#8a1c1c;font-weight:700}.warn{color:#8a5a00}label{display:block;margin:0 0 12px;font-weight:600}
input:not([type=checkbox]){display:block;width:100%;padding:9px 11px;border:1px solid #b9c2c6;border-radius:9px;font:inherit;margin-top:4px}
button{background:#192e4b;color:#fff;border:0;border-radius:10px;padding:10px 22px;font:inherit;font-weight:700;cursor:pointer}button.ghost{background:#fff;color:#192e4b;border:1px solid #192e4b}
.msg{padding:10px 14px;border-radius:10px;margin:10px 0}.msg.ok{background:#ecfdf3;border:1px solid #86d9a5}.msg.bad{background:#fff0ee;border:1px solid #e8a29a}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:0 16px}
</style></head><body><main>
<h1>نصب آریو <small style="font-size:14px;color:#566574" dir="ltr"><?= ARIO_VERSION ?></small></h1>
<?php if ($result): ?>
<div class="box"><h2>نصب انجام شد ✓</h2><ul><?php foreach ($result as $l) echo '<li>' . htmlspecialchars($l) . '</li>'; ?></ul>
<p class="msg ok">برای امنیت، پوشه <code dir="ltr">install/</code> را از هاست حذف کنید (نصب‌کننده با قفل <code dir="ltr">_storage/install.lock</code> هم دوباره اجرا نمی‌شود).</p>
<p><a href="<?= $B ?>/admin/"><button>ورود به پنل</button></a> <a href="<?= $B ?>/">مشاهده سایت</a></p></div>
<?php else: ?>
<div class="box"><h2>۱. بررسی پیش‌نیازها</h2><table><thead><tr><th>مورد</th><th>وضعیت</th><th>نوع</th></tr></thead><tbody>
<?php foreach ($checks as $c): ?><tr><td><?= htmlspecialchars($c['label']) ?><?php if (!$c['ok'] && $c['hint']) echo '<br><small>' . htmlspecialchars($c['hint']) . '</small>'; ?></td>
<td class="<?= $c['ok'] ? 'ok' : ($c['level'] === 'required' ? 'bad' : 'warn') ?>"><?= $c['ok'] ? '✓ ' : ($c['level'] === 'required' ? '✗ ' : '! ') ?><?= htmlspecialchars($c['detail']) ?></td><td><?= $c['level'] === 'required' ? 'اجباری' : 'توصیه‌شده' ?></td></tr><?php endforeach; ?>
<tr><td>بازنویسی URL (rewrite) و مسیر فارسی</td><td id="rw">در حال آزمون…</td><td>اجباری</td></tr></tbody></table>
<?php if (!$okAll): ?><p class="msg bad">پیش‌نیازهای اجباری برآورده نیست؛ پس از رفع، صفحه را تازه کنید.</p><?php endif; ?></div>
<?php if ($error): ?><p class="msg bad" role="alert"><?= htmlspecialchars($error) ?></p><?php endif; ?>
<form method="post" class="box" id="f" <?= $okAll ? '' : 'inert style="opacity:.5"' ?>><input type="hidden" name="t" value="<?= $tok ?>"><input type="hidden" name="action" value="install">
<h2>۲. دیتابیس</h2><p>از پنل هاست (MySQL Databases) یک دیتابیس و کاربر بسازید.</p><div class="grid">
<label>میزبان<input name="db_host" dir="ltr" value="<?= $v('db_host', 'localhost') ?>" required></label><label>نام دیتابیس<input name="db_name" dir="ltr" value="<?= $v('db_name') ?>" required></label>
<label>کاربر دیتابیس<input name="db_user" dir="ltr" value="<?= $v('db_user') ?>" required></label><label>گذرواژه دیتابیس<input name="db_pass" type="password" dir="ltr" autocomplete="off"></label>
<label>پیشوند جدول‌ها<input name="db_prefix" dir="ltr" value="<?= $v('db_prefix', 'ario_') ?>"></label></div>
<p><button type="button" class="ghost" id="t">آزمون اتصال و ساخت جدول</button> <span id="tr" role="status"></span></p>
<h2>۳. مدیر و سایت</h2><div class="grid"><label>نام سایت<input name="site_name" value="<?= $v('site_name', 'گروه صنعتی آریو') ?>"></label><label>نام نمایشی مدیر<input name="admin_name" value="<?= $v('admin_name') ?>"></label>
<label>نام کاربری مدیر<input name="admin_user" dir="ltr" value="<?= $v('admin_user', 'admin') ?>" required></label><span></span>
<label>گذرواژه (حداقل ۱۰ نویسه)<input name="admin_pass" type="password" dir="ltr" minlength="10" required autocomplete="new-password"></label><label>تکرار گذرواژه<input name="admin_pass2" type="password" dir="ltr" minlength="10" required autocomplete="new-password"></label></div>
<label><input type="checkbox" name="demo" value="1"> بارگذاری محصول نمونه (دورکن Felder K945S، داده عمومی) — برای مهاجرت داده واقعی لازم نیست</label>
<h2>۴. نسخه آزمایشی در مسیر فرعی</h2>
<p>مسیر نصب: <b dir="ltr"><?= htmlspecialchars($B !== '' ? $B . '/' : '/ (ریشهٔ دامنه)') ?></b> — به‌طور خودکار از آدرس همین صفحه تشخیص داده شد.</p>
<div class="grid"><label>پیوندهای مطلق این دامنه‌ها به همین نصب هدایت شوند (با ویرگول؛ خالی = غیرفعال)<input name="localize_hosts" dir="ltr" value="<?= $v('localize_hosts', $B !== '' ? 'ario.co,www.ario.co' : '') ?>"></label>
<label>پوشهٔ فایل‌های وردپرس (wp-content/uploads) برای کپی رسانه — اختیاری<input name="media_source" dir="ltr" value="<?= $v('media_source', $mediaGuess) ?>" placeholder="/home/USER/public_html/wp-content/uploads"></label></div>
<label><input type="checkbox" name="test_mode" value="1" <?= $B !== '' ? 'checked' : '' ?>> حالت آزمایشی: noindex در همهٔ پاسخ‌ها و robots.txt</label>
<?php if ($resumable): ?><label class="msg warn"><input type="checkbox" name="resume" value="1"> ادامهٔ نصب قبلی: به جدول‌ها و داده‌های موجود وصل شود (چیزی پاک یا بازنویسی نمی‌شود)</label><?php endif; ?>
<p><button type="submit">نصب</button></p></form>
<script>
const tk=document.querySelector('[name=t]').value;
fetch('<?= $B ?>/_ario/ping/%D8%B3%D9%84%D8%A7%D9%85',{cache:'no-store'}).then(r=>r.text()).then(t=>{const el=document.getElementById('rw');const ok=t==='ario-ok|/سلام';el.className=ok?'ok':'bad';el.textContent=ok?'✓ کار می‌کند':'✗ rewrite فعال نیست (mod_rewrite/.htaccess)';}).catch(()=>{const el=document.getElementById('rw');el.className='bad';el.textContent='✗ آزمون ناموفق'});
document.getElementById('t').onclick=async()=>{const fd=new FormData(document.getElementById('f'));fd.set('action','test');const o=document.getElementById('tr');o.textContent='…';try{const r=await fetch('',{method:'POST',body:fd});const d=await r.json();o.className=d.ok?'ok':'bad';o.textContent=d.message+(d.version?' ('+d.version+')':'');if(d.resumable){let l=document.querySelector('[name=resume]');if(!l){const w=document.createElement('label');w.className='msg warn';w.innerHTML='<input type="checkbox" name="resume" value="1"> ادامهٔ نصب قبلی: به جدول‌ها و داده‌های موجود وصل شود (چیزی پاک یا بازنویسی نمی‌شود)';document.getElementById('t').parentNode.after(w);}}}catch(e){o.className='bad';o.textContent='آزمون ناموفق'}};
</script>
<?php endif; ?></main></body></html>
