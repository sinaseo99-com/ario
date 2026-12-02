p = '/home/user/ario-cms/ario/_app/controllers/AdminController.php'
s = open(p, encoding='utf-8').read()

# ── dispatcher
s = s.replace("""            case 'review': $this->need('products'); $this->review(); return;""", """            case 'review': $this->need('products'); $this->review(); return;
            case 'feedback': $this->need('products'); $this->feedback(); return;
            case 'pages': $this->need('settings'); isset($seg[1]) ? $this->pageEdit((int)$seg[1]) : $this->pages(); return;""")
s = s.replace("""'review' => ['موارد برای بازبینی', 'products'], 'settings'""", """'review' => ['موارد برای بازبینی', 'products'], 'feedback' => ['دیدگاه و پرسش‌ها', 'products'], 'pages' => ['صفحه‌ها', 'settings'], 'settings'""")

# ── ذخیره بخش‌های غنی محصول در همان POST
s = s.replace("""                foreach ((array)($_POST['remove_media'] ?? []) as $mid)""", """                $this->saveRich($id, $errors);
                foreach ((array)($_POST['remove_media'] ?? []) as $mid)""")

# ── فرم: بخش‌های اسناد/پرسش‌ها/روابط/بلوک‌ها
s = s.replace("""        $h .= '</select></label></div></fieldset><button class="primary">ذخیره</button> <a href="/admin/products">انصراف</a></form>';
        return $h;""", """        $h .= '</select></label></div></fieldset>';
        $h .= $this->richFields($id);
        $h .= '<button class="primary">ذخیره</button> <a href="/admin/products">انصراف</a></form>';
        return $h;""")

new_methods = r'''
    // ───────── محتوای غنی محصول: اسناد، پرسش‌ها، روابط، بلوک‌ها ─────────
    private function richFields(int $id): string
    {
        $docs = DB::all('SELECT * FROM {p}product_documents WHERE product_id = ? ORDER BY position, id', [$id]);
        $docs[] = ['kind' => 'video', 'title' => '', 'url' => '', 'thumb_url' => '', 'source_name' => '', 'lang' => 'fa', 'status' => 'published'];
        $faqs = DB::all('SELECT * FROM {p}product_faqs WHERE product_id = ? ORDER BY position, id', [$id]);
        $faqs[] = ['question' => '', 'answer' => '', 'status' => 'published'];
        $blocks = DB::all('SELECT type, enabled, data FROM {p}product_blocks WHERE product_id = ? ORDER BY position, id', [$id]);
        $rel = ['related' => [], 'accessory' => []];
        foreach (DB::all('SELECT related_id, type FROM {p}product_relations WHERE product_id = ? ORDER BY position', [$id]) as $r) $rel[$r['type']][] = (int)$r['related_id'];
        $h = '<fieldset><legend>اسناد: ویدئو، کاتالوگ PDF، لینک منبع (فقط https؛ ویدئو فقط یوتیوب/آپارات)</legend><table class="attrs"><thead><tr><th>نوع</th><th>عنوان</th><th>آدرس</th><th>تصویر بندانگشتی</th><th>منبع</th><th>زبان</th><th>وضعیت</th></tr></thead><tbody>';
        foreach ($docs as $i => $d) {
            $h .= '<tr><td><select name="doc_kind[' . $i . ']">';
            foreach (['video' => 'ویدئو', 'pdf' => 'PDF', 'link' => 'پیوند', 'image' => 'تصویر منبع'] as $k => $l) $h .= '<option value="' . $k . '"' . ($d['kind'] === $k ? ' selected' : '') . '>' . $l . '</option>';
            $h .= '</select></td><td><input name="doc_title[' . $i . ']" value="' . e($d['title']) . '"></td><td><input dir="ltr" name="doc_url[' . $i . ']" value="' . e($d['url']) . '"></td><td><input dir="ltr" name="doc_thumb[' . $i . ']" value="' . e((string)$d['thumb_url']) . '"></td><td><input name="doc_source[' . $i . ']" value="' . e($d['source_name']) . '"></td><td><input name="doc_lang[' . $i . ']" value="' . e($d['lang']) . '" size="3"></td><td><select name="doc_status[' . $i . ']"><option value="published"' . ($d['status'] === 'published' ? ' selected' : '') . '>منتشر</option><option value="draft"' . ($d['status'] !== 'published' ? ' selected' : '') . '>پیش‌نویس</option></select></td></tr>';
        }
        $h .= '</tbody></table><small>برای حذف یک ردیف، آدرسش را خالی کنید.</small></fieldset>';
        $h .= '<fieldset><legend>پرسش‌های راهنمای آریو برای همین محصول (جدا از پرسش‌های ارسالی مشتری)</legend><table class="attrs"><thead><tr><th>پرسش</th><th>پاسخ</th></tr></thead><tbody>';
        foreach ($faqs as $i => $f) $h .= '<tr><td><input name="faq_q[' . $i . ']" value="' . e($f['question']) . '"></td><td><input name="faq_a[' . $i . ']" value="' . e($f['answer']) . '"></td></tr>';
        $h .= '</tbody></table><small>برای حذف، پرسش را خالی کنید. پرسش‌های عمومی همه محصولات از تنظیمات/دیتابیس می‌آیند.</small></fieldset>';
        $h .= '<fieldset><legend>روابط (شناسه داخلی محصول‌ها با کاما؛ مشابه‌ها خودکار و از همان خانواده‌اند)</legend><div class="grid2"><label>محصولات مرتبط (کاربری/رابطه مستند)<input dir="ltr" name="rel_related" value="' . e(implode(',', $rel['related'])) . '"></label><label>لوازم سازگار (فقط با تطبیق فنی تأییدشده)<input dir="ltr" name="rel_accessory" value="' . e(implode(',', $rel['accessory'])) . '"></label></div></fieldset>';
        if ($blocks) {
            $h .= '<fieldset><legend>بلوک‌های محتوای غنی (JSON معتبر؛ هر بلوک یک بخش صفحه محصول)</legend>';
            foreach ($blocks as $b) $h .= '<label>' . e($b['type']) . ' <small><input type="checkbox" name="block_on[' . e($b['type']) . ']" value="1"' . ($b['enabled'] ? ' checked' : '') . '> فعال</small><textarea dir="ltr" name="block_data[' . e($b['type']) . ']" rows="5">' . e($b['data']) . '</textarea></label>';
            $h .= '</fieldset>';
        }
        return $h;
    }

    private function saveRich(int $id, array &$errors): void
    {
        DB::exec('DELETE FROM {p}product_documents WHERE product_id = ?', [$id]);
        $pos = 0;
        foreach ((array)($_POST['doc_url'] ?? []) as $i => $url) {
            $url = trim((string)$url); if ($url === '') continue;
            $kind = in_array($_POST['doc_kind'][$i] ?? '', ['video', 'pdf', 'link', 'image'], true) ? $_POST['doc_kind'][$i] : 'link';
            if (!preg_match('#^https://[^\s"<>]+$#', $url)) { $errors[] = 'آدرس سند ردیف ' . ($i + 1) . ' باید https معتبر باشد.'; continue; }
            if ($kind === 'video' && !\Ario\Controllers\ProductController::embed($url)) { $errors[] = 'ویدئوی ردیف ' . ($i + 1) . ': فقط یوتیوب یا آپارات پذیرفته می‌شود.'; continue; }
            $thumb = trim((string)($_POST['doc_thumb'][$i] ?? '')); if ($thumb !== '' && !preg_match('#^https://[^\s"<>]+$#', $thumb)) $thumb = '';
            DB::insert('product_documents', ['product_id' => $id, 'kind' => $kind, 'title' => mb_substr(trim((string)($_POST['doc_title'][$i] ?? '')), 0, 300), 'url' => $url, 'thumb_url' => $thumb ?: null,
                'source_name' => mb_substr(trim((string)($_POST['doc_source'][$i] ?? '')), 0, 120), 'source_url' => $url, 'lang' => mb_substr(trim((string)($_POST['doc_lang'][$i] ?? 'fa')), 0, 8) ?: 'fa', 'position' => $pos++, 'status' => ($_POST['doc_status'][$i] ?? '') === 'draft' ? 'draft' : 'published', 'created_at' => DB::now()]);
        }
        DB::exec('DELETE FROM {p}product_faqs WHERE product_id = ?', [$id]);
        $pos = 0;
        foreach ((array)($_POST['faq_q'] ?? []) as $i => $q) { $q = trim((string)$q); $a = trim((string)($_POST['faq_a'][$i] ?? '')); if ($q === '' || $a === '') continue; DB::insert('product_faqs', ['product_id' => $id, 'kind' => 'guide', 'question' => mb_substr($q, 0, 500), 'answer' => mb_substr($a, 0, 3000), 'position' => $pos++, 'status' => 'published', 'created_at' => DB::now()]); }
        DB::exec("DELETE FROM {p}product_relations WHERE product_id = ?", [$id]);
        foreach (['related', 'accessory'] as $type) {
            $n = 0;
            foreach (array_unique(array_filter(array_map('intval', explode(',', (string)Http::post('rel_' . $type))))) as $rid) {
                if ($rid === $id || !DB::val('SELECT id FROM {p}products WHERE id = ?', [$rid])) { $errors[] = 'شناسه محصول مرتبط نامعتبر: ' . $rid; continue; }
                DB::insert('product_relations', ['product_id' => $id, 'related_id' => $rid, 'type' => $type, 'position' => $n++, 'source' => $type === 'accessory' ? 'documented' : 'manual']);
            }
        }
        foreach ((array)($_POST['block_data'] ?? []) as $type => $json) {
            $type = (string)$type; $data = json_decode((string)$json, true);
            if (!is_array($data)) { $errors[] = 'JSON بلوک «' . $type . '» معتبر نیست؛ تغییر آن ذخیره نشد.'; continue; }
            DB::update('product_blocks', ['data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'enabled' => isset($_POST['block_on'][$type]) ? 1 : 0], 'product_id = ? AND type = ?', [$id, $type]);
        }
    }

    // ───────── دیدگاه و پرسش‌ها (بازبینی پیش از انتشار) ─────────
    private function feedback(): void
    {
        if (Http::method() === 'POST') {
            $this->csrf(); $fid = (int)Http::post('id'); $act = Http::post('act');
            if (in_array($act, ['published', 'rejected', 'pending'], true)) DB::update('feedback', ['status' => $act, 'answer' => trim(Http::post('answer')) ?: null, 'answered_at' => trim(Http::post('answer')) !== '' ? DB::now() : null], 'id = ?', [$fid]);
            Auth::audit('feedback.' . $act, 'feedback', (string)$fid); \Ario\Cache::bump();
            $this->flash('ذخیره شد.'); Http::redirect('/admin/feedback');
        }
        $rows = DB::all('SELECT f.*, p.title FROM {p}feedback f JOIN {p}products p ON p.id = f.product_id ORDER BY (f.status = \'pending\') DESC, f.id DESC LIMIT 100');
        $t = '<table><thead><tr><th>محصول</th><th>نوع</th><th>متن</th><th>وضعیت و اقدام</th></tr></thead><tbody>';
        foreach ($rows as $r) $t .= '<tr><td>' . e($r['title']) . '</td><td>' . ($r['kind'] === 'review' ? 'دیدگاه' : 'پرسش') . ($r['rating'] ? ' · امتیاز ' . (int)$r['rating'] : '') . '</td><td>' . e($r['name'] ? $r['name'] . ': ' : '') . e($r['body']) . '</td><td><form method="post">' . $this->tok() . '<input type="hidden" name="id" value="' . $r['id'] . '"><textarea name="answer" rows="2" placeholder="پاسخ (برای پرسش)">' . e((string)$r['answer']) . '</textarea><select name="act"><option value="pending"' . ($r['status'] === 'pending' ? ' selected' : '') . '>در انتظار بازبینی</option><option value="published"' . ($r['status'] === 'published' ? ' selected' : '') . '>منتشر</option><option value="rejected"' . ($r['status'] === 'rejected' ? ' selected' : '') . '>رد</option></select> <button class="ghost">ثبت</button></form></td></tr>';
        $this->page('دیدگاه و پرسش‌ها', $t . '</tbody></table>' . ($rows ? '' : '<p>دیدگاه یا پرسشی ثبت نشده است. فقط موارد «منتشر» در صفحه محصول و در شمارش/امتیاز می‌آیند.</p>'));
    }

    // ───────── صفحه‌های CMS (درباره، تماس، خدمات …) ─────────
    private function pages(): void
    {
        $rows = DB::all("SELECT pg.*, (SELECT path_raw FROM {p}permalinks WHERE target_type = 'page' AND target_id = pg.id AND is_canonical = 1 LIMIT 1) path FROM {p}pages pg WHERE pg.template = 'page' ORDER BY pg.id");
        $t = '<table><thead><tr><th>عنوان</th><th>مسیر ثابت</th><th>وضعیت</th></tr></thead><tbody>';
        foreach ($rows as $r) $t .= '<tr><td><a href="/admin/pages/' . $r['id'] . '">' . e($r['title']) . '</a></td><td dir="ltr">' . e((string)$r['path']) . '</td><td>' . ($r['status'] === 'published' ? 'منتشر' : 'پیش‌نویس') . '</td></tr>';
        $this->page('صفحه‌ها', $t . '</tbody></table><p>مسیر هر صفحه همان مقدار خام وردپرس است و از این‌جا تغییر نمی‌کند.</p>');
    }
    private function pageEdit(int $id): void
    {
        $pg = DB::one("SELECT * FROM {p}pages WHERE id = ? AND template = 'page'", [$id]);
        if (!$pg) $this->page('پیدا نشد', '<p>صفحه وجود ندارد.</p>', 404);
        $bid = (int)DB::val("SELECT id FROM {p}page_blocks WHERE page_id = ? AND type = 'html_static' ORDER BY position LIMIT 1", [$id]);
        $blk = $bid ? json_decode((string)DB::val('SELECT data FROM {p}page_blocks WHERE id = ?', [$bid]), true) : ['html' => ''];
        if (Http::method() === 'POST') {
            $this->csrf();
            DB::update('pages', ['title' => trim(Http::post('title')) ?: $pg['title'], 'seo_title' => trim(Http::post('seo_title')) ?: null, 'seo_description' => trim(Http::post('seo_description')) ?: null, 'status' => Http::post('status') === 'draft' ? 'draft' : 'published', 'updated_at' => DB::now()], 'id = ?', [$id]);
            $html = (string)($_POST['html'] ?? '');
            $html = preg_replace('#<(script|iframe|object|embed|form)\b.*?</\1>#is', '', $html) ?? $html;     // اسکریپت/iframe/فرم در متن صفحه مجاز نیست
            $html = preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\')/i', '', $html) ?? $html;
            if ($bid) DB::update('page_blocks', ['data' => json_encode(['html' => $html], JSON_UNESCAPED_UNICODE)], 'id = ?', [$bid]);
            Auth::audit('page.update', 'page', (string)$id); \Ario\Cache::bump(); \Ario\Search::reindex();
            $this->flash('ذخیره شد.'); Http::redirect('/admin/pages/' . $id);
        }
        $h = '<form method="post" class="box">' . $this->tok() . '<div class="grid2"><label>عنوان<input name="title" value="' . e($pg['title']) . '"></label><label>وضعیت<select name="status"><option value="published"' . ($pg['status'] === 'published' ? ' selected' : '') . '>منتشر</option><option value="draft"' . ($pg['status'] !== 'published' ? ' selected' : '') . '>پیش‌نویس</option></select></label><label>عنوان سئو<input name="seo_title" value="' . e((string)$pg['seo_title']) . '"></label><label>توضیح متا<input name="seo_description" value="' . e((string)$pg['seo_description']) . '"></label></div>'
            . '<label>محتوای صفحه (HTML؛ توکن‌ها: {{phone_tel}}، {{phone_display}}، {{address}}؛ script/iframe/form هنگام ذخیره حذف می‌شود)<textarea dir="ltr" name="html" rows="18">' . e((string)($blk['html'] ?? '')) . '</textarea></label><button class="primary">ذخیره</button> <a href="/admin/pages">بازگشت</a></form>';
        $this->page('ویرایش صفحه: ' . $pg['title'], $h);
    }
'''
idx = s.rindex('}')
s = s[:idx] + new_methods + '}\n'

# ── جزئیات استعلام: پیکربندی انتخاب‌شده
s = s.replace("""<dt>برند</dt><dd>' . e($l['brand_name'] ?: '—') . '</dd>'""", """<dt>برند</dt><dd>' . e($l['brand_name'] ?: '—') . '</dd><dt>نسخه/پیکربندی</dt><dd>' . e((string)($l['config_note'] ?: '—')) . '</dd>'""")
open(p, 'w', encoding='utf-8').write(s)
print('ok')
