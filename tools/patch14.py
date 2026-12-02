root = '/home/user/ario-cms/ario/_app/controllers/'
p = root + 'AdminController.php'
s = open(p, encoding='utf-8').read()
s = s.replace("case 'landings': case 'media': case 'redirects': case 'backups': case 'menus':", "case 'landings': case 'media': case 'redirects': case 'backups': case 'media-import': case 'enrichment':")
s = s.replace("'backups' => ['بکاپ و به‌روزرسانی', 'settings'],", "'backups' => ['بکاپ و به‌روزرسانی', 'settings'], 'media-import' => ['انتقال رسانه', 'settings'], 'enrichment' => ['غنی‌سازی از سازنده', 'products'],")
open(p, 'w', encoding='utf-8').write(s)

p = root + 'AdminExtra.php'
s = open(p, encoding='utf-8').read()
s = s.replace("            'backups' => $this->backups($seg),", "            'backups' => $this->backups($seg),\n            'media-import' => $this->mediaImport(),\n            'enrichment' => $this->enrichment($seg),")
add = r'''
    // ───────── انتقال مرحله‌ای رسانه ─────────
    private function mediaImport(): void
    {
        $this->need('settings');
        if (Http::method() === 'POST') {
            $this->csrf(); $act = Http::post('act');
            if ($act === 'chunk') {                                    // یک قطعه؛ مرورگر تا پایان تکرار می‌کند (قابل توقف/ادامه)
                $run = (int)Http::post('run'); $fp = fopen(ARIO_STORAGE . '/imports/media-' . $run . '.lock', 'c');
                if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) Http::json(['ok' => false, 'message' => 'این انتقال در حال اجراست'], 409);
                try { $r = \Ario\MediaImporter::runChunk($run, 6); Http::json(['ok' => true] + $r); } catch (\Throwable $e) { Http::json(['ok' => false, 'message' => $e->getMessage()], 500); } finally { flock($fp, LOCK_UN); fclose($fp); }
            }
            if ($act === 'start') { $id = \Ario\MediaImporter::start(Auth::user()['id']); Auth::audit('media.import.start', 'import', (string)$id); Http::redirect('/admin/media-import?run=' . $id); }
            if ($act === 'retry') { \Ario\MediaImporter::retry((int)Http::post('run')); Http::redirect('/admin/media-import?run=' . (int)Http::post('run')); }
            if ($act === 'hosts') { Settings::set('media_hosts', preg_replace('/[^a-z0-9.,\-]/', '', strtolower(Http::post('hosts')))); $this->flash('میزبان‌های مجاز ذخیره شد.'); Http::redirect('/admin/media-import'); }
        }
        if (Http::get('export') === '1') {                              // فهرست فایل‌های باقی‌مانده
            header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="media-remaining.csv"'); echo "\xEF\xBB\xBFmedia_id,source_url\n";
            foreach (DB::all('SELECT id, source_url FROM {p}media WHERE path IS NULL AND source_url IS NOT NULL ORDER BY id') as $r) echo $r['id'] . ',"' . str_replace('"', '""', $r['source_url']) . "\"\n";
            exit;
        }
        $pending = \Ario\MediaImporter::pending(); $total = (int)DB::val('SELECT COUNT(*) FROM {p}media WHERE source_url IS NOT NULL');
        $runId = (int)Http::get('run'); $run = $runId ? DB::one('SELECT * FROM {p}import_runs WHERE id = ? AND source = \'media\'', [$runId]) : null;
        $h = '<div class="cards"><div class="stat"><b>' . Text::faDigits((string)$total) . '</b><span>رسانه با آدرس سایت قدیم</span></div><div class="stat"><b>' . Text::faDigits((string)($total - $pending)) . '</b><span>منتقل‌شده به فضای محلی</span></div><div class="stat"><b>' . Text::faDigits((string)$pending) . '</b><span>باقی‌مانده</span></div></div>';
        $h .= '<form method="post" class="box">' . $this->tok() . '<p>فایل‌ها در <bdi dir="ltr">wp-content/uploads/…</bdi> با همان مسیر سایت قدیم ذخیره می‌شوند تا URL تصویرها پس از انتقال دامنه معتبر بماند. فقط تصویر، فقط میزبان مجاز، تکراری‌ها (sha256) دوباره نوشته نمی‌شوند.</p><label>میزبان‌های مجاز (با کاما)<input dir="ltr" name="hosts" value="' . e((string)Settings::get('media_hosts', 'ario.co')) . '"></label><button class="ghost" name="act" value="hosts">ذخیره میزبان‌ها</button> <button class="primary" name="act" value="start"' . ($pending ? '' : ' disabled') . '>شروع انتقال</button> <a href="/admin/media-import?export=1">فهرست باقی‌مانده (CSV)</a></form>';
        if ($run) {
            $h .= '<div class="box"><p>اجرا #' . (int)$run['id'] . ' · وضعیت: <b id="m-state">' . e($run['state']) . '</b></p><progress id="m-bar" max="' . max(1, (int)$run['total_rows']) . '" value="0"></progress> <span id="m-text"></span><p><button class="primary" id="m-go" data-run="' . (int)$run['id'] . '" data-csrf="' . e(\Ario\Csrf::session()) . '">' . ($run['cursor_pos'] > 0 ? 'ادامه' : 'اجرا') . '</button> <button class="ghost" id="m-stop">توقف</button></p>';
            $cnt = DB::all('SELECT action, COUNT(*) c FROM {p}import_rows WHERE run_id = ? GROUP BY action', [$run['id']]);
            $h .= '<table><thead><tr><th>نتیجه</th><th>تعداد</th></tr></thead><tbody>'; foreach ($cnt as $c) $h .= '<tr><td>' . e($c['action']) . '</td><td>' . (int)$c['c'] . '</td></tr>'; $h .= '</tbody></table>';
            $errs = DB::all("SELECT * FROM {p}import_rows WHERE run_id = ? AND action = 'error' ORDER BY id DESC LIMIT 30", [$run['id']]);
            if ($errs) { $h .= '<h2>خطاها</h2><table><tbody>'; foreach ($errs as $x) $h .= '<tr><td dir="ltr">' . e($x['legacy_id']) . '</td><td>' . e($x['message']) . '</td></tr>'; $h .= '</tbody></table><form method="post">' . $this->tok() . '<input type="hidden" name="run" value="' . (int)$run['id'] . '"><button class="ghost" name="act" value="retry">تلاش مجدد خطاها (و ادامه)</button></form>'; }
            $h .= '</div><script>(()=>{const g=document.getElementById("m-go"),bar=document.getElementById("m-bar"),t=document.getElementById("m-text");let stop=false;document.getElementById("m-stop").onclick=()=>stop=true;g.onclick=async()=>{stop=false;g.disabled=true;let n=0;for(;;){const fd=new FormData();fd.append("act","chunk");fd.append("run",g.dataset.run);fd.append("_csrf",g.dataset.csrf);let d;try{d=await(await fetch("/admin/media-import",{method:"POST",body:fd,credentials:"same-origin"})).json()}catch(e){t.textContent="اتصال قطع شد؛ «ادامه» بزنید.";g.disabled=false;return}if(!d.ok){t.textContent=d.message;g.disabled=false;return}n+=d.processed;bar.max=Math.max(bar.max,n+d.remaining);bar.value=n;t.textContent=n+" پردازش شد، "+d.remaining+" باقی‌مانده";if(d.done||stop){g.disabled=false;if(d.done)location.reload();return}}}})();</script>';
        }
        $this->page('انتقال رسانه از سایت قدیم', $h);
    }

    // ───────── صف غنی‌سازی از سازنده (دریافت و ترجمه مرحله بعد؛ اینجا مدیریت منبع، متن اصلی/فارسی و تأیید) ─────────
    private function enrichment(array $seg): void
    {
        $this->need('products');
        if (Http::method() === 'POST') {
            $this->csrf(); $act = Http::post('act');
            if ($act === 'import') {
                $f = $_FILES['csv'] ?? null; if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) { $this->flash('فایل انتخاب نشد.'); Http::redirect('/admin/enrichment'); }
                $n = 0; $skip = 0;
                foreach (\Ario\Importer::readCsv($f['tmp_name']) as $r) {
                    $pid = (int)DB::val('SELECT id FROM {p}products WHERE legacy_id = ?', [(int)($r['ario_id'] ?? 0)]); if (!$pid) { $skip++; continue; }
                    $ex = DB::one('SELECT id, review_status, hand_edited FROM {p}enrichment_items WHERE product_id = ?', [$pid]);
                    $urls = trim((string)($r['manufacturer_url_or_candidates'] ?? ''));
                    if ($ex) { if ($ex['review_status'] === 'approved' || (int)$ex['hand_edited'] === 1) { $skip++; continue; } DB::update('enrichment_items', ['source_status' => (string)($r['status'] ?? 'find_source'), 'source_url' => $urls ?: null, 'updated_at' => DB::now()], 'id = ?', [$ex['id']]); }
                    else DB::insert('enrichment_items', ['product_id' => $pid, 'source_status' => (string)($r['status'] ?? 'find_source'), 'source_url' => $urls ?: null, 'updated_at' => DB::now()]);
                    $n++;
                }
                Auth::audit('enrichment.import', 'enrichment', '', $n . ' ردیف'); $this->flash($n . ' ردیف وارد شد؛ ' . $skip . ' ردیف (تأییدشده/ویرایش‌دستی/بدون محصول) دست‌نخورده ماند.'); Http::redirect('/admin/enrichment');
            }
            if ($act === 'save') {
                $id = (int)Http::post('id'); $rev = in_array(Http::post('review_status'), ['queue', 'in_review', 'approved', 'rejected'], true) ? Http::post('review_status') : 'queue'; $u = trim(Http::post('source_url'));
                if ($u !== '' && !preg_match('#^https?://[^\s"<>]+$#', $u)) { $this->flash('آدرس منبع نامعتبر است.'); Http::redirect('/admin/enrichment/' . $id); }
                DB::update('enrichment_items', ['source_url' => $u ?: null, 'source_brand' => trim(Http::post('source_brand')) ?: null, 'source_model' => trim(Http::post('source_model')) ?: null, 'original_text' => Http::post('original_text') ?: null, 'fa_text' => Http::post('fa_text') ?: null,
                    'source_status' => in_array(Http::post('source_status'), ['find_source', 'verify_candidate', 'matched_partial', 'matched', 'rejected'], true) ? Http::post('source_status') : 'find_source', 'review_status' => $rev, 'approved_at' => $rev === 'approved' ? DB::now() : null, 'fetched_at' => Http::post('original_text') ? DB::now() : null,
                    'notes' => mb_substr(trim(Http::post('notes')), 0, 500), 'hand_edited' => 1, 'updated_at' => DB::now()], 'id = ?', [$id]);
                Auth::audit('enrichment.update', 'enrichment', (string)$id, $rev); $this->flash('ذخیره شد. تا تأیید مدیر هیچ متن سازنده‌ای منتشر نمی‌شود.'); Http::redirect('/admin/enrichment/' . $id);
            }
        }
        if (isset($seg[1]) && ctype_digit($seg[1])) {
            $it = DB::one('SELECT e.*, p.title FROM {p}enrichment_items e JOIN {p}products p ON p.id = e.product_id WHERE e.id = ?', [(int)$seg[1]]);
            if (!$it) $this->page('پیدا نشد', '<p>مورد وجود ندارد.</p>', 404);
            $opt = fn(array $o, string $c) => implode('', array_map(fn($v) => '<option value="' . $v . '"' . ($c === $v ? ' selected' : '') . '>' . $v . '</option>', $o));
            $h = '<form method="post" class="box">' . $this->tok() . '<input type="hidden" name="act" value="save"><input type="hidden" name="id" value="' . $it['id'] . '"><p>محصول: <a href="/admin/products/' . $it['product_id'] . '">' . e($it['title']) . '</a></p><div class="grid2"><label>آدرس صفحه رسمی همین مدل<input dir="ltr" name="source_url" value="' . e((string)$it['source_url']) . '"></label><label>وضعیت منبع<select name="source_status">' . $opt(['find_source', 'verify_candidate', 'matched_partial', 'matched', 'rejected'], $it['source_status']) . '</select></label><label>برند منبع<input name="source_brand" value="' . e((string)$it['source_brand']) . '"></label><label>مدل/نسخه منبع<input dir="ltr" name="source_model" value="' . e((string)$it['source_model']) . '"></label><label>وضعیت بازبینی<select name="review_status">' . $opt(['queue', 'in_review', 'approved', 'rejected'], $it['review_status']) . '</select></label></div>'
                . '<label>متن اصلی (با تاریخ دریافت: ' . e((string)($it['fetched_at'] ?: '—')) . ')<textarea dir="ltr" name="original_text" rows="6">' . e((string)$it['original_text']) . '</textarea></label><label>ترجمه فارسی (پیش‌نمایش؛ تا «تأییدشده» منتشر نمی‌شود)<textarea name="fa_text" rows="6">' . e((string)$it['fa_text']) . '</textarea></label><label>یادداشت (مثلاً تفاوت ولتاژ/بازار/نسخه)<input name="notes" value="' . e($it['notes']) . '"></label><button class="primary">ذخیره</button> <a href="/admin/enrichment">بازگشت</a></form>';
            $this->page('غنی‌سازی: ' . $it['title'], $h); return;
        }
        $st = Http::get('s'); $w = ''; $par = []; if (in_array($st, ['find_source', 'verify_candidate', 'matched_partial', 'matched', 'rejected'], true)) { $w = ' WHERE e.source_status = ?'; $par = [$st]; }
        $rows = DB::all('SELECT e.*, p.title, p.legacy_id FROM {p}enrichment_items e JOIN {p}products p ON p.id = e.product_id' . $w . ' ORDER BY e.id LIMIT 100', $par);
        $sum = DB::all('SELECT source_status, COUNT(*) c FROM {p}enrichment_items GROUP BY source_status');
        $h = '<p>' . implode(' · ', array_map(fn($r) => '<a href="/admin/enrichment?s=' . e($r['source_status']) . '">' . e($r['source_status']) . ' ' . (int)$r['c'] . '</a>', $sum)) . '</p>';
        $h .= '<form method="post" enctype="multipart/form-data" class="box narrow">' . $this->tok() . '<label>CSV صف بازبینی سازنده‌ها (ستون‌ها: ario_id، status، manufacturer_url_or_candidates)<input type="file" name="csv" accept=".csv" required></label><button class="ghost" name="act" value="import">ورود به صف</button><p class="meta">ردیف تأییدشده یا دستی‌ویرایش‌شده با ورود مجدد بازنویسی نمی‌شود. تطبیق مبهم در صف می‌ماند. محصول پیش‌نویس بعد از غنی‌سازی پیش‌نویس می‌ماند.</p></form>';
        $h .= '<table><thead><tr><th>محصول</th><th>وضعیت منبع</th><th>منبع/نامزد</th><th>بازبینی</th></tr></thead><tbody>';
        foreach ($rows as $r) $h .= '<tr><td><a href="/admin/enrichment/' . $r['id'] . '">' . e($r['title']) . '</a> <small dir="ltr">#' . (int)$r['legacy_id'] . '</small></td><td>' . e($r['source_status']) . '</td><td dir="ltr">' . e((string)$r['source_url']) . '</td><td>' . e($r['review_status']) . '</td></tr>';
        $this->page('صف غنی‌سازی از سازنده', $h . '</tbody></table>' . ($rows ? '' : '<p>صف خالی است.</p>'));
    }
'''
i = s.rindex('}')
s = s[:i] + add + '}\n'
open(p, 'w', encoding='utf-8').write(s)
print('ok')
