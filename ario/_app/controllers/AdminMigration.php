<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{Auth, Cache, Config, DB, Http, Migration, Settings, Text};

/** پنل ← مهاجرت داده: بارگذاری بسته خصوصی، اجرای مرحله‌ای/ادامه‌پذیر، گزارش تطبیق. */
final class AdminMigration extends AdminController
{
    public function route(array $seg): void
    {
        $this->need('settings');
        $a = $seg[1] ?? '';
        match ($a) {
            'upload' => $this->upload(),
            'run' => $this->run(),
            'reset' => $this->reset(),
            'settings' => $this->settings(),
            'remote' => $this->remote(),
            'items' => $this->items(),
            'report' => $this->report(),
            'legacy' => $this->legacy((int)($seg[2] ?? 0)),
            default => $this->dash(),
        };
    }

    private function dash(): void
    {
        $steps = Migration::steps(); $m = Migration::manifest();
        $pd = Migration::dir(); $web = Migration::insideWebRoot();
        $zip = Migration::latestZip();
        $h = '';
        if ($web) $h .= '<p class="msg bad">پوشهٔ خصوصی داخل ریشهٔ وب است (' . e($pd) . '). فقط با محافظت .htaccess امن است؛ بهتر است پوشه‌ای بیرون از public_html بسازید و مسیرش را در _storage/config.php با کلید private_dir بگذارید.</p>';
        $h .= '<div class="box"><h2>۱. بسته مهاجرت</h2><p>پوشهٔ خصوصی (بیرون از وب): <bdi dir="ltr">' . e($pd) . '</bdi></p>';
        $h .= '<p>بستهٔ فعلی: ' . ($zip ? '<bdi dir="ltr">' . e(basename($zip)) . '</bdi> (' . e(number_format((int)filesize($zip) / 1048576, 1)) . ' مگابایت)' : '<b>هنوز آپلود نشده</b>') . '</p>';
        $h .= '<p>یا فایل ZIP را مستقیم از File Manager در همین پوشه، زیرپوشهٔ <bdi dir="ltr">incoming/</bdi> بگذارید؛ یا اینجا انتخاب کنید (قطعه‌قطعه و ادامه‌پذیر آپلود می‌شود):</p>';
        $h .= '<p><input type="file" id="mg-file" accept=".zip"> <button type="button" class="btn" id="mg-up">آپلود</button> <progress id="mg-upbar" max="100" value="0" hidden></progress> <span id="mg-uptext" role="status"></span></p></div>';
        $h .= '<div class="box"><h2>۲. منبع رسانه (wp-content/uploads)</h2><form method="post" action="/admin/migration/settings">' . $this->tok() . '<label>مسیر کامل پوشهٔ uploads وردپرس روی همین هاست<input name="media_source" dir="ltr" value="' . e(Migration::mediaSource()) . '" placeholder="/home/USER/public_html/wp-content/uploads"></label> <button>ذخیره</button></form>';
        $src = Migration::mediaSource();
        $h .= '<p>' . ($src === '' ? '<span class="bad">تنظیم نشده</span>' : (is_dir($src) && is_readable($src) ? '<span class="ok">خواندنی ✓</span>' : '<span class="bad">پیدا نشد یا خوانده نمی‌شود ✗</span>')) . ' · فضای آزاد مقصد: ' . e(number_format((float)@disk_free_space(ARIO_ROOT) / 1073741824, 2)) . ' گیگابایت</p></div>';
        $h .= '<div class="box"><h2>۳. مراحل</h2><p>هر مرحله پس از ثبت موفق هر قطعه ذخیره می‌شود؛ اگر صفحه بسته شد یا قطع شد، «ادامه» از همان‌جا می‌رود. اجرای دوباره رکورد تکراری نمی‌سازد.</p>';
        $h .= '<div class="tablewrap"><table class="inventory" id="mg-steps"><thead><tr><th>مرحله</th><th>وضعیت</th><th>پیشرفت</th><th></th></tr></thead><tbody>';
        foreach ($steps as $k => $s) {
            $h .= '<tr data-step="' . e($k) . '"><td data-label="مرحله">' . e($s['label']) . '</td><td class="st" data-label="وضعیت">' . e($this->stateFa($s['state'])) . ($s['message'] ? '<br><small>' . e($s['message']) . '</small>' : '') . '</td><td class="pg" data-label="پیشرفت">' . Text::faDigits((string)$s['done_count']) . ' / ' . Text::faDigits((string)$s['total']) . '</td>'
                . '<td class="rowaction"><button type="button" class="btn primary mg-go">' . ($s['state'] === 'pending' ? 'شروع' : ($s['state'] === 'done' ? 'اجرای دوباره' : 'ادامه')) . '</button> <button type="button" class="btn ghost mg-reset">از صفر</button></td></tr>';
        }
        $h .= '</tbody></table></div><p><button type="button" class="btn primary" id="mg-all">اجرای همهٔ مرحله‌ها پشت‌سرهم</button> <button type="button" class="btn ghost" id="mg-stop">توقف</button> <span id="mg-msg" role="status"></span></p></div>';
        $h .= '<div class="box"><h2>۴. فایل‌های ناموجود در منبع</h2><p>فقط پس از کپی محلی: فایل‌های «پیدا نشد» از آدرس اصلی سایت قدیم دریافت می‌شوند (فقط تصویر و PDF، میزبان مجاز).</p><form method="post" action="/admin/migration/remote" id="mg-remote">' . $this->tok() . '<button>دریافت ناموفق‌ها از آدرس اصلی</button></form></div>';
        $h .= '<div class="box"><h2>۵. گزارش تطبیق</h2>' . $this->reportTable() . '<p><a href="/admin/migration/report">دریافت گزارش JSON</a> · <a href="/admin/migration/items?action=failed">ناموفق‌ها</a> · <a href="/admin/migration/items?action=review">نیازمند بازبینی</a> · <a href="/admin/migration/items?step=links">پیوندهای داخلی نامعتبر</a> · <a href="/admin/migration/items?step=files&amp;action=failed">فایل‌های ناموجود</a> · <a href="/admin/migration/legacy">محتوای قدیمی صفحه‌ها</a></p></div>';
        $h .= '<script>window.MG={csrf:' . json_encode(\Ario\Csrf::session()) . ',steps:' . json_encode(array_keys($steps)) . '}</script>' . $this->js();
        $this->page('مهاجرت داده از وردپرس', $h);
    }
    private function stateFa(string $s): string { return ['pending' => 'در انتظار', 'running' => 'در حال اجرا/نیمه‌کاره', 'done' => 'انجام شد', 'failed' => 'خطا'][$s] ?? $s; }

    private function reportTable(): string
    {
        $r = Migration::report();
        $t = '<div class="tablewrap"><table class="inventory"><thead><tr><th>نوع داده</th><th>در منبع</th><th>منتقل‌شده</th><th>یکی‌شده با موجود</th><th>نیازمند بازبینی</th><th>ردشده</th><th>ناموفق</th><th>اختلاف</th></tr></thead><tbody>';
        $lab = ['source' => 'در منبع', 'migrated' => 'منتقل‌شده', 'matched' => 'یکی‌شده با موجود', 'review' => 'نیازمند بازبینی', 'skipped' => 'ردشده', 'failed' => 'ناموفق', 'gap' => 'اختلاف'];
        foreach ($r['entities'] as $e) $t .= '<tr><td data-label="نوع داده">' . e($e['label']) . '</td>' . implode('', array_map(fn($k) => '<td data-label="' . $lab[$k] . '">' . Text::faDigits((string)$e[$k]) . '</td>', array_keys($lab))) . '</tr>';
        return $t . '</tbody></table></div>';
    }

    private function js(): string
    {
        return <<<'JS'
<script>(()=>{
const $=s=>document.querySelector(s);let stop=false;
const post=async(u,fd)=>{const r=await fetch(u,{method:'POST',body:fd,credentials:'same-origin'});return r.json()};
const fdo=o=>{const f=new FormData();f.set('_csrf',MG.csrf);for(const k in o)f.set(k,o[k]);return f};
const upd=(s,d)=>{const tr=document.querySelector('tr[data-step="'+s+'"]');if(!tr)return;tr.querySelector('.st').innerHTML=({pending:'در انتظار',running:'در حال اجرا/نیمه‌کاره',done:'انجام شد',failed:'خطا'})[d.state]+(d.message?'<br><small></small>':'');if(d.message)tr.querySelector('.st small').textContent=d.message;tr.querySelector('.pg').textContent=d.done_count+' / '+d.total};
async function runStep(s){let d;do{d=await post('/admin/migration/run',fdo({step:s}));upd(s,d);if(stop)return d}while(d.state==='running');return d}
document.querySelectorAll('.mg-go').forEach(b=>b.onclick=async()=>{stop=false;b.disabled=true;const s=b.closest('tr').dataset.step;try{await runStep(s)}finally{b.disabled=false}});
document.querySelectorAll('.mg-reset').forEach(b=>b.onclick=async()=>{if(!confirm('مکان این مرحله به ابتدا برگردد؟ (داده‌های واردشده پاک نمی‌شود)'))return;const s=b.closest('tr').dataset.step;await post('/admin/migration/reset',fdo({step:s}));location.reload()});
$('#mg-all').onclick=async()=>{stop=false;for(const s of MG.steps){const d=await runStep(s);if(stop||d.state==='failed'){$('#mg-msg').textContent='متوقف شد: '+s;return}}$('#mg-msg').textContent='همهٔ مرحله‌ها انجام شد';location.reload()};
$('#mg-stop').onclick=()=>{stop=true};
$('#mg-up').onclick=async()=>{const f=$('#mg-file').files[0];if(!f)return;const bar=$('#mg-upbar'),t=$('#mg-uptext');bar.hidden=false;const CH=2*1024*1024;
 let off=0;try{const st=await (await fetch('/admin/migration/upload?name='+encodeURIComponent(f.name),{credentials:'same-origin'})).json();if(st.size&&st.size<f.size)off=st.size;}catch(e){}
 while(off<f.size){const part=f.slice(off,off+CH);const fd=fdo({name:f.name,offset:off,total:f.size});fd.set('chunk',part,'chunk');let d;try{d=await post('/admin/migration/upload',fd)}catch(e){t.textContent='قطع شد؛ دوباره «آپلود» بزنید تا ادامه یابد.';return}
  if(!d.ok){t.textContent=d.message||'خطا';return}off=d.size;bar.value=Math.round(off/f.size*100);t.textContent=Math.round(off/1048576)+' / '+Math.round(f.size/1048576)+' مگابایت'}
 t.textContent='آپلود کامل شد ✓';setTimeout(()=>location.reload(),600)};
})()</script>
JS;
    }

    private function upload(): void
    {
        if (Http::method() === 'GET') {
            $n = basename(Http::get('name')); $f = Migration::incoming() . '/' . $n . '.part';
            Http::json(['size' => is_file($f) ? (int)filesize($f) : 0]);
        }
        $this->csrf();
        $name = basename(Http::post('name')); $off = (int)Http::post('offset'); $total = (int)Http::post('total');
        if (!preg_match('/^[A-Za-z0-9._\-]{1,120}\.zip$/', $name)) Http::json(['ok' => false, 'message' => 'نام فایل مجاز نیست (فقط ZIP با نام لاتین).'], 400);
        if ($total <= 0 || $total > 4 * 1073741824) Http::json(['ok' => false, 'message' => 'حجم نامعتبر'], 400);
        if (empty($_FILES['chunk']) || $_FILES['chunk']['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($_FILES['chunk']['tmp_name'])) Http::json(['ok' => false, 'message' => 'قطعه دریافت نشد (کد ' . ($_FILES['chunk']['error'] ?? '?') . ')'], 400);
        $part = Migration::incoming() . '/' . $name . '.part';
        clearstatcache(true, $part);
        $have = is_file($part) ? (int)filesize($part) : 0;
        if ($off === 0) { $have = 0; @unlink($part); }
        if ($off !== $have) Http::json(['ok' => false, 'message' => 'ناهماهنگی موقعیت؛ دوباره «آپلود» بزنید.', 'size' => $have], 409);
        $free = (int)@disk_free_space(dirname($part));
        if ($free > 0 && $_FILES['chunk']['size'] > $free - 50 * 1048576) Http::json(['ok' => false, 'message' => 'فضای آزاد هاست کافی نیست.'], 507);
        $in = fopen($_FILES['chunk']['tmp_name'], 'rb'); $out = fopen($part, 'ab');
        stream_copy_to_stream($in, $out); fclose($in); fclose($out);
        clearstatcache(true, $part);
        $size = (int)filesize($part);
        if ($size >= $total) {
            if ($size !== $total) { @unlink($part); Http::json(['ok' => false, 'message' => 'حجم نهایی با انتظار نمی‌خواند؛ دوباره آپلود کنید.'], 400); }
            $za = new \ZipArchive();
            if ($za->open($part) !== true) { @unlink($part); Http::json(['ok' => false, 'message' => 'فایل ZIP معتبر نیست.'], 400); }
            $za->close();
            $final = Migration::incoming() . '/' . $name; @unlink($final); rename($part, $final);
            Auth::audit('migration.upload', 'migration', $name, (string)$size);
        }
        Http::json(['ok' => true, 'size' => $size, 'done' => $size >= $total]);
    }

    private function run(): void
    {
        $this->csrf();
        $step = Http::post('step');
        if (!isset(Migration::STEPS[$step])) Http::json(['ok' => false, 'message' => 'مرحلهٔ نامعتبر'], 400);
        Http::json(Migration::run($step, 4000));
    }
    private function reset(): void
    {
        $this->csrf(); Migration::reset(Http::post('step')); Http::json(['ok' => true]);
    }
    private function settings(): void
    {
        $this->csrf();
        $p = rtrim(trim(Http::post('media_source')), '/');
        if ($p !== '' && (str_contains($p, '..') || $p[0] !== '/')) { $this->flash('مسیر باید مطلق باشد و ".." نداشته باشد.'); Http::redirect('/admin/migration'); }
        Settings::set('media_source', $p); $this->flash('ذخیره شد.'); Http::redirect('/admin/migration');
    }
    private function remote(): void
    {
        $this->csrf();
        $r = Migration::remoteChunk(40);
        $this->flash('دریافت از آدرس اصلی: ' . json_encode($r['counts'], JSON_UNESCAPED_UNICODE) . ' · باقی‌مانده: ' . $r['remaining']);
        Http::redirect('/admin/migration');
    }
    private function report(): void
    {
        header('Content-Disposition: attachment; filename="migration-report.json"');
        Http::json(Migration::report());
    }
    private function items(): void
    {
        $step = Http::get('step'); $act = Http::get('action');
        $w = []; $p = [];
        if ($step !== '') { $w[] = 'step = ?'; $p[] = $step; }
        if ($act !== '') { $w[] = 'action = ?'; $p[] = $act; }
        $rows = DB::all('SELECT * FROM {p}migration_items' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY step, id LIMIT 1000', $p);
        if (Http::get('csv') === '1') {
            header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="migration-items.csv"');
            echo "\xEF\xBB\xBFstep,legacy_id,action,entity,entity_id,message\n";
            foreach ($rows as $r) echo implode(',', array_map(fn($x) => '"' . str_replace('"', '""', (string)$x) . '"', [$r['step'], $r['legacy_id'], $r['action'], $r['entity_type'], $r['entity_id'], $r['message']])) . "\n";
            exit;
        }
        $t = '<p><a href="/admin/migration">← بازگشت</a> · <a href="?' . e(http_build_query(['step' => $step, 'action' => $act, 'csv' => 1])) . '">دریافت CSV</a> · نمایش حداکثر ۱۰۰۰ مورد</p><table><thead><tr><th>مرحله</th><th>شناسه منبع</th><th>نتیجه</th><th>پیام</th></tr></thead><tbody>';
        foreach ($rows as $r) $t .= '<tr><td>' . e($r['step']) . '</td><td dir="ltr">' . e($r['legacy_id']) . '</td><td>' . e($r['action']) . '</td><td>' . e($r['message']) . '</td></tr>';
        $this->page('موارد مهاجرت', $t . '</tbody></table>');
    }
    private function legacy(int $id): void
    {
        if ($id) {
            $r = DB::one('SELECT * FROM {p}legacy_content WHERE id = ?', [$id]);
            if (!$r) $this->page('پیدا نشد', '<p>یافت نشد.</p>', 404);
            $this->page('محتوای قدیمی: ' . $r['title'], '<p><a href="/admin/migration/legacy">← فهرست</a> · دلیل: ' . e($r['reason']) . ' · مسیر: <bdi dir="ltr">' . e((string)$r['path_raw']) . '</bdi></p><div class="box" style="direction:rtl">' . (string)$r['html'] . '</div>');
        }
        $t = '<p><a href="/admin/migration">← بازگشت</a></p><table><thead><tr><th>عنوان</th><th>وضعیت منبع</th><th>مسیر</th><th>دلیل نگهداری</th></tr></thead><tbody>';
        foreach (DB::all('SELECT id, title, status, path_raw, reason FROM {p}legacy_content ORDER BY id') as $r) $t .= '<tr><td><a href="/admin/migration/legacy/' . $r['id'] . '">' . e($r['title']) . '</a></td><td>' . e($r['status']) . '</td><td dir="ltr">' . e((string)$r['path_raw']) . '</td><td>' . e($r['reason'] === 'design_page_kept' ? 'صفحهٔ طرح حفظ شد؛ متن قدیمی برای بازبینی' : 'برگهٔ بدون معادل در طرح؛ منتقل شد') . '</td></tr>';
        $this->page('محتوای قدیمی صفحه‌ها', $t . '</tbody></table>');
    }
}
