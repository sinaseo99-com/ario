root = '/home/user/ario-cms/ario/_app/controllers/'
p = root + 'AdminController.php'
s = open(p, encoding='utf-8').read()
s = s.replace("case 'media-import': case 'enrichment': case 'showcase':", "case 'media-import': case 'enrichment': case 'showcase': case 'catalog-docs':")
s = s.replace("'showcase' => ['ترتیب ویترین خانه', 'blocks'],", "'showcase' => ['ترتیب ویترین خانه', 'blocks'], 'catalog-docs' => ['کتابخانه کاتالوگ', 'blocks'],")
# تنظیمات تماس (منبع واحد)
old = "'inquiry_button' => 'متن دکمه استعلام', 'inquiry_ok_message' => 'پیام تأیید ثبت استعلام',"
new = ("'phone2_tel' => 'تلفن دفتر (برای لینک tel، لاتین)', 'phone2_display' => 'تلفن دفتر (نمایشی)', 'email' => 'ایمیل تماس', 'whatsapp_url' => 'پیوند واتساپ پشتیبانی', 'tour_url' => 'پیوند بازدید مجازی از شوروم', "
       "'hours_1_label' => 'ساعات بازدید ۱: روزها', 'hours_1' => 'ساعات بازدید ۱: ساعت', 'hours_2_label' => 'ساعات بازدید ۲: روزها', 'hours_2' => 'ساعات بازدید ۲: ساعت', "
       "'social_aparat' => 'پیوند آپارات', 'social_linkedin' => 'پیوند لینکدین', 'social_youtube' => 'پیوند یوتیوب', 'social_telegram' => 'پیوند تلگرام', 'social_instagram' => 'پیوند اینستاگرام', "
       "'inquiry_button' => 'متن دکمه استعلام', 'inquiry_ok_message' => 'پیام تأیید ثبت استعلام',")
assert old in s
s = s.replace(old, new)
s = s.replace("(str_contains($k, 'tel') || $k === 'base_url' ? ' dir=\"ltr\"' : '')", "(str_contains($k, 'tel') || str_contains($k, 'url') || str_contains($k, 'social_') || $k === 'email' ? ' dir=\"ltr\"' : '')")
# فهرست استعلام‌ها: نوع
s = s.replace("['product' => 'استعلام محصول', 'service' => 'خدمات', 'consult' => 'مشاوره'][$r['form_type']] ?? $r['form_type']", "self::TYPE_FA[$r['form_type']] ?? $r['form_type']")
s = s.replace("<td>' . e($r['product_title']) . '</td><td>' . e($r['brand_name'])", "<td>' . e($r['product_title']) . ($r['subtype'] !== '' ? ' <small>(' . e($r['subtype']) . ')</small>' : '') . '</td><td>' . e($r['brand_name'])")
s = s.replace("    private function inquiries(): void\n    {\n", "    public const TYPE_FA = ['product' => 'استعلام محصول', 'service' => 'خدمات', 'consult' => 'مشاوره', 'agency' => 'عاملیت فروش'];\n    private function inquiries(): void\n    {\n        $ft = Http::get('type'); \n", 1)
s = s.replace("        $ind = Http::get('industry'); if (in_array($ind, ['wood', 'metal'], true)) { $w[] = 'industry = ?'; $par[] = $ind; }", "        $ind = Http::get('industry'); if (in_array($ind, ['wood', 'metal'], true)) { $w[] = 'industry = ?'; $par[] = $ind; }\n        if (isset(self::TYPE_FA[$ft])) { $w[] = 'form_type = ?'; $par[] = $ft; }", 1)
s = s.replace("<button>فیلتر</button></form><table><thead><tr><th>زمان</th>", "<select name=\"type\"><option value=\"\">همه نوع‌ها</option>' . implode('', array_map(fn($k, $l) => '<option value=\"' . $k . '\"' . ($ft === $k ? ' selected' : '') . '>' . $l . '</option>', array_keys(self::TYPE_FA), self::TYPE_FA)) . '</select><button>فیلتر</button></form><table><thead><tr><th>زمان</th>", 1)
# جزئیات استعلام
s = s.replace("<dt>نسخه/پیکربندی</dt><dd>' . e((string)($l['config_note'] ?: '—')) . '</dd>'",
              "<dt>نوع فرم</dt><dd>' . e(self::TYPE_FA[$l['form_type']] ?? $l['form_type']) . ($l['subtype'] !== '' ? ' — ' . e($l['subtype']) : '') . '</dd><dt>نسخه/پیکربندی/توضیح</dt><dd>' . e((string)($l['config_note'] ?: '—')) . '</dd>' . self::extraRows((string)$l['extra'])")
s = s.replace("    private static function local(string $utc): string", "    private static function extraRows(string $json): string\n    {\n        $d = json_decode($json, true); if (!is_array($d)) return '';\n        $lbl = ['company' => 'نام مجموعه', 'city' => 'شهر', 'field' => 'حوزه فعالیت', 'website' => 'وب‌سایت'];\n        $o = ''; foreach ($d as $k => $v) if ($v !== '') $o .= '<dt>' . e($lbl[$k] ?? $k) . '</dt><dd>' . e((string)$v) . '</dd>';\n        return $o;\n    }\n    private static function local(string $utc): string", 1)
open(p, 'w', encoding='utf-8').write(s)

p = root + 'AdminExtra.php'
s = open(p, encoding='utf-8').read()
s = s.replace("            'showcase' => $this->showcase(),", "            'showcase' => $this->showcase(),\n            'catalog-docs' => $this->catalogDocs($seg),")
add = r'''
    // ───────── کتابخانه کاتالوگ ─────────
    private function catalogDocs(array $seg): void
    {
        $this->need('blocks');
        $id = isset($seg[1]) && ctype_digit($seg[1]) ? (int)$seg[1] : 0;
        if (($seg[1] ?? '') === 'new' || $id) { $this->catalogDocEdit($id); return; }
        if (Http::method() === 'POST') {
            $this->csrf();
            foreach ((array)($_POST['pos'] ?? []) as $did => $pos) DB::update('catalog_docs', ['position' => (int)$pos, 'status' => isset($_POST['on'][$did]) ? 'published' : 'draft', 'updated_at' => DB::now()], 'id = ?', [(int)$did]);
            Auth::audit('catalog.order', 'catalog_docs'); Cache::bump(); $this->flash('ترتیب و وضعیت ذخیره شد.'); Http::redirect('/admin/catalog-docs');
        }
        $h = '<p><a class="primary" href="/admin/catalog-docs/new">+ کاتالوگ تازه</a></p><form method="post" class="box">' . $this->tok() . '<table><thead><tr><th>عنوان</th><th>برند / خانواده</th><th>فایل</th><th>ترتیب</th><th>منتشر</th><th></th></tr></thead><tbody>';
        foreach (\Ario\Library::docs(false) as $d) $h .= '<tr><td>' . e($d['title']) . '</td><td>' . e($d['brand'] . ' / ' . $d['family']) . '</td><td dir="ltr"><a href="' . e(\Ario\Library::href($d)) . '" target="_blank" rel="noopener">' . ($d['file_kind'] === 'upload' ? 'بارگذاری‌شده' : 'نشانی خارجی') . '</a></td><td><input type="number" name="pos[' . $d['id'] . ']" value="' . (int)$d['position'] . '" style="width:5rem"></td><td><input type="checkbox" name="on[' . $d['id'] . ']" value="1"' . ($d['status'] === 'published' ? ' checked' : '') . '></td><td><a href="/admin/catalog-docs/' . $d['id'] . '">ویرایش</a></td></tr>';
        $this->page('کتابخانه کاتالوگ', $h . '</tbody></table><button class="primary">ذخیره ترتیب</button></form><p>کتابخانه عمومی (صفحه /catalog/) همین فهرست را نشان می‌دهد؛ فیلتر برند و خانواده از مقدارهای ثبت‌شده ساخته می‌شود.</p>');
    }

    private function catalogDocEdit(int $id): void
    {
        $d = $id ? DB::one('SELECT * FROM {p}catalog_docs WHERE id = ?', [$id]) : ['id' => 0, 'title' => '', 'brand' => '', 'family' => '', 'tone' => 'machine', 'cover_label' => '', 'cover_image' => '', 'file_url' => '', 'file_kind' => 'external', 'position' => 99, 'status' => 'published'];
        if (!$d) $this->page('پیدا نشد', '<p>کاتالوگ وجود ندارد.</p>', 404);
        $err = '';
        if (Http::method() === 'POST') {
            $this->csrf();
            if (Http::post('delete') === '1' && $id) {
                DB::exec('DELETE FROM {p}catalog_docs WHERE id = ?', [$id]); Auth::audit('catalog.delete', 'catalog_docs', (string)$id); Cache::bump(); $this->flash('حذف شد.'); Http::redirect('/admin/catalog-docs');
            }
            try {
                $row = ['title' => mb_substr(trim(Http::post('title')), 0, 200), 'brand' => mb_substr(trim(Http::post('brand')), 0, 80), 'family' => mb_substr(trim(Http::post('family')), 0, 80),
                    'tone' => isset(\Ario\Library::TONES[Http::post('tone')]) ? Http::post('tone') : 'machine', 'cover_label' => mb_substr(trim(Http::post('cover_label')), 0, 120), 'position' => (int)Http::post('position'),
                    'status' => Http::post('status') === 'draft' ? 'draft' : 'published', 'updated_at' => DB::now()];
                if ($row['title'] === '') throw new \RuntimeException('عنوان را بنویسید.');
                $cover = trim(Http::post('cover_image'));
                if (!empty($_FILES['cover']['name'])) { $ids = Media::saveUploads('cover'); if ($ids) { $m = DB::one('SELECT path FROM {p}media WHERE id = ?', [$ids[0]]); $cover = '/uploads/' . $m['path']; } }
                if ($cover !== '' && !preg_match('#^(/|https://)#', $cover)) throw new \RuntimeException('مسیر تصویر جلد باید با / یا https:// شروع شود.');
                $row['cover_image'] = $cover;
                $url = trim(Http::post('file_url'));
                if (!empty($_FILES['pdf']['name'])) {
                    $r = \Ario\Library::savePdf($_FILES['pdf']); $row['file_url'] = $r['path']; $row['file_kind'] = 'upload'; $row['size_bytes'] = $r['size'];
                } elseif ($url !== '' && $url !== $d['file_url']) {
                    if (!preg_match('#^https://[^\s]+$#i', $url)) throw new \RuntimeException('نشانی PDF باید با https:// شروع شود، یا فایل را بارگذاری کنید.');
                    $row['file_url'] = $url; $row['file_kind'] = 'external'; $row['size_bytes'] = 0;
                } elseif (!$id) throw new \RuntimeException('فایل PDF را بارگذاری کنید یا نشانی آن را بنویسید.');
                if ($id) DB::update('catalog_docs', $row, 'id = ?', [$id]); else $id = DB::insert('catalog_docs', $row);
                Auth::audit('catalog.save', 'catalog_docs', (string)$id); Cache::bump(); $this->flash('ذخیره شد.'); Http::redirect('/admin/catalog-docs/' . $id);
            } catch (\RuntimeException $e) { $err = $e->getMessage(); $d = array_merge($d, $_POST); }
        }
        $v = fn($k) => e((string)($d[$k] ?? ''));
        $h = ($err ? '<p class="flash err" role="alert">' . e($err) . '</p>' : '') . '<form method="post" enctype="multipart/form-data" class="box narrow">' . $this->tok()
            . '<label>عنوان<input name="title" required value="' . $v('title') . '"></label><label>برند<input name="brand" value="' . $v('brand') . '"></label><label>خانواده محصول<input name="family" value="' . $v('family') . '"></label>'
            . '<label>رنگ جلد<select name="tone">';
        foreach (\Ario\Library::TONES as $k => $l) $h .= '<option value="' . $k . '"' . ($d['tone'] === $k ? ' selected' : '') . '>' . $l . '</option>';
        $h .= '</select></label><label>برچسب روی جلد<input name="cover_label" value="' . $v('cover_label') . '"></label><label>تصویر جلد (مسیر یا بارگذاری)<input dir="ltr" name="cover_image" value="' . $v('cover_image') . '"></label><label>بارگذاری تصویر جلد جدید<input type="file" name="cover" accept="image/jpeg,image/png,image/webp"></label>'
            . '<p>فایل فعلی: ' . ($d['file_url'] !== '' ? '<a dir="ltr" href="' . e(\Ario\Library::href($d)) . '" target="_blank" rel="noopener">' . e($d['file_url']) . '</a>' : '—') . '</p>'
            . '<label>جایگزینی PDF (تا ۴۰ مگابایت)<input type="file" name="pdf" accept="application/pdf"></label><label>یا نشانی خارجی PDF (https)<input dir="ltr" name="file_url" value="' . ($d['file_kind'] === 'external' ? $v('file_url') : '') . '"></label>'
            . '<label>ترتیب<input type="number" name="position" value="' . (int)$d['position'] . '"></label><label>وضعیت<select name="status"><option value="published"' . ($d['status'] === 'published' ? ' selected' : '') . '>منتشرشده</option><option value="draft"' . ($d['status'] === 'draft' ? ' selected' : '') . '>پیش‌نویس</option></select></label>'
            . '<button class="primary">ذخیره</button> <a href="/admin/catalog-docs">بازگشت</a>' . ($id ? ' <button class="danger" name="delete" value="1" onclick="return confirm(\'این کاتالوگ حذف شود؟\')">حذف</button>' : '') . '</form>';
        $this->page($id ? 'ویرایش کاتالوگ' : 'کاتالوگ تازه', $h);
    }
'''
i = s.rindex('}')
s = s[:i] + add + '}\n'
open(p, 'w', encoding='utf-8').write(s)
print('ok')
