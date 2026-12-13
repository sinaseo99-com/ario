<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{Auth, Backup, Cache, DB, Http, Landing, Media, Plp, Revisions, Search, Settings, Text};

/** پنل: صفحه‌های ورود (صنعت/برند/دسته) با بلوک‌ساز، نسخه‌ها، رسانه، ریدایرکت، بکاپ و به‌روزرسانی. */
final class AdminExtra extends AdminController
{
    public function route(string $first, array $seg): void
    {
        match ($first) {
            'landings' => $this->landings($seg),
            'media' => $this->mediaLibrary(),
            'redirects' => $this->redirects(),
            'backups' => $this->backups($seg),
            'media-import' => $this->mediaImport(),
            'enrichment' => $this->enrichment($seg),
            'showcase' => $this->showcase(),
            'catalog-docs' => $this->catalogDocs($seg),
            'menus' => $this->menus(),
            'migration' => (new AdminMigration())->route($seg),
            default => $this->page('پیدا نشد', '<p>صفحه پنل پیدا نشد.</p>', 404),
        };
    }

    // ───────── صفحه‌های ورود ─────────
    private function landings(array $seg): void
    {
        $this->need('blocks');
        $id = isset($seg[1]) && ctype_digit($seg[1]) ? (int)$seg[1] : 0;
        if (($seg[1] ?? '') === 'new') { $this->createLanding(); return; }
        if ($id) { $this->landingEdit($id); return; }
        $rows = DB::all("SELECT pg.*, (SELECT path_raw FROM {p}permalinks WHERE target_type = 'page' AND target_id = pg.id AND is_canonical = 1 LIMIT 1) path FROM {p}pages pg WHERE pg.template = 'landing' ORDER BY pg.industry, pg.id");
        $t = '<section class="panel"><div class="list-heading"><h2>صفحه‌های ورود ویرایش‌پذیر</h2><span class="count" role="status">' . Text::faDigits((string)count($rows)) . ' صفحه</span></div>';
        if (!$rows) $t .= '<div class="empty"><p><b>هنوز صفحهٔ ورود ویرایش‌پذیری ساخته نشده است.</b></p><p class="meta">از بخش «ساخت صفحهٔ ویرایش‌پذیر» در پایین شروع کنید.</p></div>';
        else {
            $t .= '<div class="tablewrap"><table class="inventory"><thead><tr><th>صفحه</th><th>نوع</th><th>صنعت</th><th>وضعیت</th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $path = (string)($r['path'] ?: ($r['owner_type'] === 'brand' ? self::brandUrl((int)$r['owner_id']) : self::catUrl((int)$r['owner_id'])));
                $t .= '<tr><td class="idcell"><a class="record" href="/admin/landings/' . $r['id'] . '"><span class="record-initial" aria-hidden="true">' . e(mb_substr((string)$r['title'], 0, 1)) . '</span><span><b>' . e($r['title']) . '</b><small><bdi dir="ltr">' . e($path) . '</bdi></small></span></a></td><td data-label="نوع">' . e($r['owner_type'] === 'brand' ? 'برند' : ($r['owner_type'] === 'category' ? 'دسته' : 'صنعت')) . '</td><td data-label="صنعت">' . e($r['industry'] === 'metal' ? 'فلز' : 'چوب') . '</td><td data-label="وضعیت">' . \Ario\AdminUi::badge(self::statusFa($r['status']), $r['status'] === 'published' ? 'ok' : 'mute') . '</td></tr>';
            }
            $t .= '</tbody></table></div>';
        }
        $t .= '</section>';
        // برند/دسته‌هایی که صفحه ویرایش‌پذیر ندارند (قالب پیش‌فرض عمومی دارند)
        $t .= '<h2>ساخت صفحهٔ ویرایش‌پذیر</h2><div class="box"><form method="post" action="/admin/landings/new" class="filters">' . $this->tok() . '<select name="owner"><option value="">— انتخاب برند یا دسته —</option>';
        foreach (DB::all("SELECT b.id, b.name_fa FROM {p}brands b WHERE b.kind = 'brand' AND NOT EXISTS (SELECT 1 FROM {p}pages p WHERE p.owner_type = 'brand' AND p.owner_id = b.id) ORDER BY b.name_fa") as $b) $t .= '<option value="brand:' . $b['id'] . '">برند: ' . e($b['name_fa']) . '</option>';
        foreach (DB::all("SELECT c.* FROM {p}categories c WHERE c.public_path IS NOT NULL AND NOT EXISTS (SELECT 1 FROM {p}pages p WHERE p.owner_type = 'category' AND p.owner_id = c.id) ORDER BY c.id") as $c) $t .= '<option value="category:' . $c['id'] . '">دسته: ' . e(Plp::familyLabel($c)) . '</option>';
        $t .= '</select><button class="primary">ساخت از قالب پیش‌فرض</button></form><p class="meta">دسته‌هایی که مسیر تأییدشده ندارند اینجا نیستند؛ تا تأیید نگاشت، فقط در فیلتر «خانواده محصول» دیده می‌شوند.</p></div>';
        $this->page('صفحه‌های ورود', $t);
    }
    /** واگرد حذف گروهی ریدایرکت: ردیف‌های کامل پیش از حذف نگه داشته و دوباره درج می‌شوند */
    private static function redirectsUndo(): array
    {
        return ['snap' => fn(string $act, array $ids): array => DB::all('SELECT * FROM {p}redirects WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids),
            'restore' => function (array $snap): int { $n = 0; foreach ($snap as $r) { if (!DB::val('SELECT id FROM {p}redirects WHERE from_hash = ?', [$r['from_hash']])) { DB::insert('redirects', $r); $n++; } } Cache::bump(); return $n; }];
    }
    private static function statusFa(string $s): string { return ['published' => 'منتشر', 'draft' => 'پیش‌نویس', 'scheduled' => 'زمان‌بندی‌شده'][$s] ?? $s; }
    private static function brandUrl(int $id): string { $b = DB::one('SELECT slug, filter_value FROM {p}brands WHERE id = ?', [$id]); return $b ? ($b['filter_value'] ? '/product/?filter_brand=' . $b['filter_value'] : '/brand/' . $b['slug'] . '/') : ''; }
    private static function catUrl(int $id): string { $p = DB::val('SELECT public_path FROM {p}categories WHERE id = ?', [$id]); return $p ? '/' . trim((string)$p, '/') . '/' : ''; }

    private function createLanding(): void
    {
        if (Http::method() !== 'POST') Http::redirect('/admin/landings');
        $this->csrf();
        [$kind, $oid] = array_pad(explode(':', Http::post('owner')), 2, '0'); $oid = (int)$oid;
        if ($kind === 'brand' && ($b = DB::one('SELECT * FROM {p}brands WHERE id = ?', [$oid]))) { $blocks = LandingController::defaultBrandBlocks($b); $title = 'محصولات ' . $b['name_fa']; $key = 'brand-' . $b['slug']; }
        elseif ($kind === 'category' && ($c = DB::one('SELECT * FROM {p}categories WHERE id = ? AND public_path IS NOT NULL', [$oid]))) { $label = Plp::familyLabel($c); $blocks = LandingController::defaultCategoryBlocks($label); $title = $label; $key = 'category-' . $oid; }
        else { $this->flash('برند یا دسته نامعتبر است.'); Http::redirect('/admin/landings'); }
        $pid = DB::insert('pages', ['page_key' => $key, 'locale' => 'fa', 'template' => 'landing', 'industry' => 'wood', 'owner_type' => $kind, 'owner_id' => $oid, 'title' => $title, 'status' => 'draft', 'updated_at' => DB::now()]);
        foreach ($blocks as $i => $b) DB::insert('page_blocks', ['page_id' => $pid, 'position' => ($i + 1) * 10, 'block_key' => $b['type'] . '-' . ($i + 1), 'type' => $b['type'], 'label' => Landing::SCHEMA[$b['type']][0], 'enabled' => 1, 'data' => json_encode($b['data'], JSON_UNESCAPED_UNICODE), 'schema_version' => 1]);
        Revisions::snapshot($pid, 'ساخته‌شده از قالب پیش‌فرض'); Auth::audit('landing.create', 'page', (string)$pid);
        $this->flash('صفحه به‌صورت پیش‌نویس ساخته شد؛ پس از ویرایش منتشر کنید.'); Http::redirect('/admin/landings/' . $pid);
    }

    private function landingEdit(int $id): void
    {
        $pg = DB::one("SELECT * FROM {p}pages WHERE id = ? AND template = 'landing'", [$id]);
        if (!$pg) $this->page('پیدا نشد', '<p>صفحه وجود ندارد.</p>', 404);
        $errors = [];
        if (Http::method() === 'POST') {
            $this->csrf(); $act = Http::post('act', 'save');
            if (str_starts_with($act, 'restore:')) {
                if (Revisions::restore($id, (int)substr($act, 8))) { Auth::audit('landing.restore', 'page', (string)$id, 'نسخه ' . substr($act, 8)); $this->flash('نسخه بازیابی شد.'); } else $this->flash('نسخه پیدا نشد.');
                Http::redirect('/admin/landings/' . $id);
            }
            $status = in_array(Http::post('status'), ['draft', 'published', 'scheduled'], true) ? Http::post('status') : $pg['status'];
            $publishAt = null;
            if ($status === 'scheduled') {
                $raw = trim(Http::post('publish_at'));
                try { $publishAt = $raw !== '' ? (new \DateTimeImmutable(Text::latinDigits($raw), new \DateTimeZone('Asia/Tehran')))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s') : null; } catch (\Throwable) { $publishAt = null; }
                if (!$publishAt) { $errors[] = 'برای زمان‌بندی، تاریخ و ساعت معتبر (مثل 2026-12-20 09:30) لازم است.'; $status = $pg['status']; }
            }
            $og = Landing::cleanImage(Http::post('og_image'));
            DB::update('pages', ['title' => trim(Http::post('title')) ?: $pg['title'], 'seo_title' => trim(Http::post('seo_title')) ?: null, 'seo_description' => trim(Http::post('seo_description')) ?: null, 'og_image' => $og ?: null,
                'robots' => in_array(Http::post('robots'), ['index,follow', 'noindex,follow', 'noindex,nofollow'], true) ? Http::post('robots') : null, 'status' => $status, 'publish_at' => $publishAt, 'updated_at' => DB::now()], 'id = ?', [$id]);
            foreach ((array)($_POST['b'] ?? []) as $bid => $in) {
                $bid = (int)$bid; $blk = DB::one('SELECT * FROM {p}page_blocks WHERE id = ? AND page_id = ?', [$bid, $id]); if (!$blk || !is_array($in)) continue;
                if (isset($_POST['del'][$bid])) { DB::exec('DELETE FROM {p}page_blocks WHERE id = ?', [$bid]); continue; }
                [$data, $errs] = Landing::sanitize($blk['type'], $in); foreach ($errs as $er) $errors[] = $blk['label'] . ': ' . $er;
                DB::update('page_blocks', ['data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'enabled' => isset($_POST['on'][$bid]) ? 1 : 0, 'position' => (int)($_POST['pos'][$bid] ?? $blk['position'])], 'id = ?', [$bid]);
            }
            if (str_starts_with($act, 'dup:') && ($src = DB::one('SELECT * FROM {p}page_blocks WHERE id = ? AND page_id = ?', [(int)substr($act, 4), $id]))) DB::insert('page_blocks', ['page_id' => $id, 'position' => (int)$src['position'] + 1, 'block_key' => $src['type'] . '-' . bin2hex(random_bytes(3)), 'type' => $src['type'], 'label' => $src['label'], 'enabled' => $src['enabled'], 'data' => $src['data'], 'schema_version' => 1]);
            if (str_starts_with($act, 'add:') && isset(Landing::SCHEMA[substr($act, 4)])) { $t = substr($act, 4); DB::insert('page_blocks', ['page_id' => $id, 'position' => (int)DB::val('SELECT COALESCE(MAX(position),0)+10 FROM {p}page_blocks WHERE page_id = ?', [$id]), 'block_key' => $t . '-' . bin2hex(random_bytes(3)), 'type' => $t, 'label' => Landing::SCHEMA[$t][0], 'enabled' => 1, 'data' => json_encode(Landing::defaultData($t), JSON_UNESCAPED_UNICODE), 'schema_version' => 1]); }
            // نظم‌دهی مجدد موقعیت‌ها (۱۰، ۲۰، …)
            $n = 10; foreach (DB::all('SELECT id FROM {p}page_blocks WHERE page_id = ? ORDER BY position, id', [$id]) as $r) { DB::update('page_blocks', ['position' => $n], 'id = ?', [$r['id']]); $n += 10; }
            $v = Revisions::snapshot($id, 'ویرایش از پنل'); Auth::audit('landing.update', 'page', (string)$id, 'نسخه ' . $v);
            Cache::bump(); Search::reindex();
            if (!$errors) { $this->flash('ذخیره شد (نسخه ' . Text::faDigits((string)$v) . ').'); Http::redirect('/admin/landings/' . $id . (str_starts_with($act, 'add:') ? '#blocks' : '')); }
            $pg = DB::one('SELECT * FROM {p}pages WHERE id = ?', [$id]);
        }
        $this->page('ویرایش: ' . $pg['title'], $this->landingForm($pg, $errors));
    }

    private function landingForm(array $pg, array $errors): string
    {
        $id = (int)$pg['id'];
        $url = $pg['owner_type'] === 'brand' ? self::brandUrl((int)$pg['owner_id']) : ($pg['owner_type'] === 'category' ? self::catUrl((int)$pg['owner_id']) : '/' . trim((string)DB::val("SELECT path_raw FROM {p}permalinks WHERE target_type = 'page' AND target_id = ? AND is_canonical = 1 LIMIT 1", [$id]), '/') . '/');
        $h = ''; foreach ($errors as $er) $h .= '<p class="flash err" role="alert">' . e($er) . '</p>';
        $h .= '<form method="post" class="box">' . $this->tok() . '<p class="meta">مسیر ثابت: <bdi dir="ltr">' . e($url) . '</bdi> · <a target="_blank" rel="noopener" href="' . e($url . (str_contains($url, '?') ? '&' : '?') . 'preview=1') . '">پیش‌نمایش خصوصی ↗</a>' . ($pg['status'] === 'published' ? ' · <a target="_blank" rel="noopener" href="' . e($url) . '">مشاهده در سایت ↗</a>' : '') . '</p>';
        $sel = fn($v, $c) => $v === $c ? ' selected' : '';
        $h .= '<div class="grid2"><label>عنوان صفحه<input name="title" value="' . e($pg['title']) . '"></label><label>وضعیت<select name="status"><option value="draft"' . $sel('draft', $pg['status']) . '>پیش‌نویس</option><option value="published"' . $sel('published', $pg['status']) . '>منتشر</option><option value="scheduled"' . $sel('scheduled', $pg['status']) . '>زمان‌بندی‌شده</option></select></label>'
            . '<label>زمان انتشار (به وقت تهران، برای «زمان‌بندی‌شده»)<input dir="ltr" name="publish_at" placeholder="2026-12-20 09:30" value="' . e($pg['publish_at'] ? (new \DateTimeImmutable($pg['publish_at'], new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Asia/Tehran'))->format('Y-m-d H:i') : '') . '"></label>'
            . '<label>عنوان سئو<input name="seo_title" value="' . e((string)$pg['seo_title']) . '"></label><label>توضیح متا<input name="seo_description" value="' . e((string)$pg['seo_description']) . '"></label><label>تصویر اشتراک‌گذاری (مسیر رسانه)<input dir="ltr" name="og_image" value="' . e((string)$pg['og_image']) . '"></label>'
            . '<label>ایندکس<select name="robots"><option value="">پیش‌فرض (ایندکس؛ فیلتر و صفحه‌بندی noindex)</option>' . implode('', array_map(fn($v) => '<option value="' . $v . '"' . $sel($v, (string)$pg['robots']) . '>' . $v . '</option>', ['index,follow', 'noindex,follow', 'noindex,nofollow'])) . '</select></label></div>';
        $h .= '<h2 id="blocks">بلوک‌ها (ترتیب با عدد «ترتیب»)</h2>';
        foreach (DB::all('SELECT * FROM {p}page_blocks WHERE page_id = ? ORDER BY position, id', [$id]) as $b) {
            $d = (json_decode((string)$b['data'], true) ?: []) + Landing::defaultData($b['type']); $bid = (int)$b['id'];
            $h .= '<details class="box blockbox"' . (count($errors) ? ' open' : '') . '><summary><b>' . e($b['label']) . '</b> <small dir="ltr">' . e($b['type']) . '</small>' . ($b['enabled'] ? '' : ' <em>(پنهان)</em>') . '</summary><div class="grid2">'
                . '<label>ترتیب<input type="number" name="pos[' . $bid . ']" value="' . (int)$b['position'] . '"></label><label><input type="checkbox" name="on[' . $bid . ']" value="1"' . ($b['enabled'] ? ' checked' : '') . '> نمایش در صفحه</label>'
                . '<label>شناسه لنگر (لاتین)<input dir="ltr" name="b[' . $bid . '][anchor]" value="' . e((string)($d['anchor'] ?? '')) . '"></label><label>عنوان در «دسترسی سریع» (خالی = نمایش داده نشود)<input name="b[' . $bid . '][jump]" value="' . e((string)($d['jump'] ?? '')) . '"></label></div>'
                . self::fields('b[' . $bid . ']', Landing::SCHEMA[$b['type']][1], $d)
                . '<p><button class="ghost" name="act" value="dup:' . $bid . '">تکثیر</button> <label style="display:inline"><input type="checkbox" name="del[' . $bid . ']" value="1"> حذف این بلوک هنگام ذخیره</label></p></details>';
        }
        $h .= '<p><select name="addtype">';
        foreach (Landing::SCHEMA as $t => [$l]) $h .= '<option value="' . e($t) . '">' . e($l) . '</option>';
        $h .= '</select> <button class="ghost" name="act" value="add:folio" onclick="this.value=\'add:\'+this.form.addtype.value">+ افزودن بلوک</button></p>';
        $h .= '<button class="primary" name="act" value="save">ذخیره</button> <a href="/admin/landings">بازگشت</a></form>';
        $h .= '<h2>تاریخچه نسخه‌ها</h2><form method="post" class="box">' . $this->tok() . '<table><thead><tr><th>نسخه</th><th>زمان</th><th>یادداشت</th><th></th></tr></thead><tbody>';
        foreach (DB::all('SELECT * FROM {p}page_revisions WHERE page_id = ? ORDER BY version DESC LIMIT 15', [$id]) as $r) $h .= '<tr><td>' . e(Text::faDigits((string)$r['version'])) . '</td><td dir="ltr">' . e($r['created_at']) . '</td><td>' . e($r['note']) . '</td><td><button class="ghost" name="act" value="restore:' . (int)$r['version'] . '" onclick="return confirm(\'این نسخه بازیابی شود؟\')">بازیابی</button></td></tr>';
        return $h . '</tbody></table></form>';
    }

    /** فرم شمادار: متن، چندخطی، آدرس، تصویر، انتخاب، فهرست‌های تکرارشونده (با یک ردیف خالی برای افزودن) */
    private static function fields(string $prefix, array $schema, array $data): string
    {
        $h = '';
        $labels = ['variant' => 'سبک', 'kicker' => 'عنوان کوچک', 'title' => 'عنوان', 'title_latin' => 'نام لاتین', 'text' => 'متن', 'cta_label' => 'متن دکمه', 'cta_url' => 'آدرس دکمه', 'image' => 'تصویر (مسیر رسانه)', 'image_alt' => 'متن جایگزین تصویر', 'brandmark' => 'لوگوی برند (مسیر رسانه)',
            'items' => 'ردیف‌ها', 'url' => 'آدرس', 'limit' => 'حداکثر تعداد', 'more_label' => 'متن «مشاهده همه»', 'more_url' => 'آدرس «مشاهده همه»', 'source' => 'منبع محصولات', 'industry' => 'صنعت', 'brand_slug' => 'اسلاگ برند', 'manual_ids' => 'شناسه محصول‌ها (با کاما)',
            'mode' => 'حالت', 'slugs' => 'اسلاگ برندها (با کاما)', 'paragraphs' => 'پاراگراف‌ها (هر خط یک پاراگراف)', 'peek' => 'خط محو اول (peek)', 'sections' => 'بخش‌های بازشونده', 'heading' => 'سرتیتر', 'q' => 'پرسش', 'a' => 'پاسخ', 'links' => 'پیوندها', 'label' => 'برچسب',
            'columns' => 'ستون‌ها', 'link_label' => 'متن پیوند', 'link_url' => 'آدرس پیوند', 'kind' => 'نوع', 'source_name' => 'منبع', 'intro' => 'مقدمه', 'note_label' => 'برچسب فیلد توضیح', 'html' => 'HTML'];
        foreach ($schema as $k => $t) {
            $name = $prefix . '[' . $k . ']'; $lab = $labels[$k] ?? $k;
            if (is_array($t)) {
                $rows = (array)($data[$k] ?? []); $rows[] = array_fill_keys(array_keys($t[1]), '');
                $h .= '<fieldset><legend>' . e($lab) . '</legend>';
                foreach ($rows as $i => $row) $h .= '<div class="listrow">' . self::fields($name . '[' . $i . ']', $t[1], (array)$row) . '</div>';
                $h .= '<small>برای حذف یک ردیف، همه فیلدهایش را خالی کنید. یک ردیف خالی پایین برای افزودن است.</small></fieldset>'; continue;
            }
            $v = (string)($data[$k] ?? '');
            if ($t === 'textarea' || $t === 'lines') $h .= '<label>' . e($lab) . '<textarea name="' . e($name) . '" rows="' . ($t === 'lines' ? 4 : 3) . '">' . e($v) . '</textarea></label>';
            elseif (str_starts_with($t, 'select:')) { $h .= '<label>' . e($lab) . '<select name="' . e($name) . '">'; foreach (explode(',', substr($t, 7)) as $o) $h .= '<option value="' . e($o) . '"' . ($v === $o ? ' selected' : '') . '>' . e($o) . '</option>'; $h .= '</select></label>'; }
            elseif ($t === 'int') $h .= '<label>' . e($lab) . '<input type="number" min="1" max="48" name="' . e($name) . '" value="' . e($v) . '"></label>';
            else $h .= '<label>' . e($lab) . '<input' . ($t === 'url' || $t === 'image' ? ' dir="ltr"' : '') . ' name="' . e($name) . '" value="' . e($v) . '"></label>';
        }
        return $h;
    }

    // ───────── کتابخانه رسانه ─────────
    private function mediaLibrary(): void
    {
        $this->need('media');
        $err = '';
        if (Http::method() === 'POST') {
            $this->csrf();
            try { $ids = Media::saveUploads('files'); foreach ($ids as $mid) if (($alt = trim(Http::post('alt')))) DB::update('media', ['alt' => mb_substr($alt, 0, 255)], 'id = ?', [$mid]); Auth::audit('media.upload', 'media', implode(',', $ids)); $this->flash(count($ids) . ' فایل بارگذاری شد.'); Http::redirect('/admin/media'); }
            catch (\RuntimeException $e) { $err = $e->getMessage(); }
        }
        $rows = DB::all("SELECT * FROM {p}media WHERE path IS NOT NULL ORDER BY id DESC LIMIT 120");
        $h = ($err ? '<p class="flash err" role="alert">' . e($err) . '</p>' : '') . '<form method="post" enctype="multipart/form-data" class="box narrow">' . $this->tok() . '<label>بارگذاری تصویر (JPG/PNG/WebP تا ۶MB)<input type="file" name="files[]" multiple accept="image/jpeg,image/png,image/webp" required></label><label>متن جایگزین (برای همه)<input name="alt"></label><button class="primary">بارگذاری</button></form>';
        $h .= '<p>مسیر داخل فیلد «تصویر» صفحه‌ها و بلوک‌ها را از ستون مسیر کپی کنید.</p><table><thead><tr><th>پیش‌نمایش</th><th>مسیر</th><th>ابعاد</th><th>متن جایگزین</th><th>منبع</th></tr></thead><tbody>';
        foreach ($rows as $r) { $p = ($r['storage'] === 'assets' ? 'assets/' : 'uploads/') . $r['path']; $h .= '<tr><td><img class="thumb" alt="" loading="lazy" src="/' . e($p) . '"></td><td dir="ltr"><code>' . e($p) . '</code></td><td dir="ltr">' . (int)$r['width'] . '×' . (int)$r['height'] . '</td><td>' . e($r['alt']) . '</td><td>' . ($r['source_url'] ? 'سایت قدیم' : ($r['storage'] === 'assets' ? 'بسته طراحی' : 'بارگذاری')) . '</td></tr>'; }
        $this->page('رسانه', $h . '</tbody></table>');
    }

    // ───────── ریدایرکت‌ها (فقط مدیریت؛ هیچ ریدایرکت گروهی ساخته نمی‌شود) ─────────
    private function redirects(): void
    {
        $this->need('settings');
        $err = [];
        if (Http::method() === 'POST') {
            $this->csrf();
            if (Http::post('bulk') !== '') \Ario\AdminList::bulk(['key' => 'redirects', 'url' => '/admin/redirects', 'noun' => 'ریدایرکت', 'bulk' => ['delete' => ['حذف ریدایرکت‌های انتخاب‌شده', 'settings']], 'undo' => self::redirectsUndo()], function (string $act, array $ids): int { $n = DB::exec('DELETE FROM {p}redirects WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids); Cache::bump(); return $n; });
            if (Http::post('del')) { DB::exec('DELETE FROM {p}redirects WHERE id = ?', [(int)Http::post('del')]); Cache::bump(); $this->flash('حذف شد.'); Http::redirect('/admin/redirects'); }
            [$ok, $msg] = self::validateRedirect(Http::post('from'), Http::post('to'), (int)Http::post('code', '301'));
            if ($ok) { Auth::audit('redirect.add', 'redirect', Http::post('from')); Cache::bump(); $this->flash('ریدایرکت ثبت شد.'); Http::redirect('/admin/redirects'); }
            $err[] = $msg;
        }
        $h = ''; foreach ($err as $x) $h .= '<p class="flash err" role="alert">' . e($x) . '</p>';
        $h .= '<form method="post" class="box filters">' . $this->tok() . '<input dir="ltr" name="from" placeholder="/مسیر-قدیم/" required><input dir="ltr" name="to" placeholder="/مسیر-جدید/ یا https://…" required><select name="code"><option>301</option><option>302</option><option>307</option><option>308</option></select><button class="primary">افزودن</button></form>';
        $h .= '<p class="meta">اعتبارسنجی: مقصد باید مسیر موجود یا https باشد؛ حلقه و زنجیره رد می‌شود؛ مسیر دارای محتوای زنده قابل ریدایرکت نیست. جدول به‌صورت پیش‌فرض خالی است.</p>';
        $c = [
            'key' => 'redirects', 'url' => '/admin/redirects', 'noun' => 'ریدایرکت', 'title' => 'فهرست ریدایرکت‌ها', 'placeholder' => 'جست‌وجو در مسیرها',
            'from' => '{p}redirects r', 'select' => 'r.*', 'where' => ['1=1'], 'search' => ['r.from_path', 'r.to_path'], 'tiebreak' => 'r.id', 'sort' => ['id', 'desc'], 'identity' => 'from',
            'filters' => ['code' => ['کد', ['301' => '301', '302' => '302', '307' => '307', '308' => '308'], 'r.code = ?']],
            'columns' => [
                'from' => ['label' => 'از', 'sort' => 'r.from_path', 'cell' => fn($r) => '<bdi dir="ltr">' . e($r['from_path']) . '</bdi>'],
                'to' => ['label' => 'به', 'sort' => 'r.to_path', 'default' => true, 'cell' => fn($r) => '<bdi dir="ltr">' . e($r['to_path']) . '</bdi>'],
                'code' => ['label' => 'کد', 'sort' => 'r.code', 'default' => true, 'cell' => fn($r) => (int)$r['code']],
                'hits' => ['label' => 'بازدید', 'sort' => 'r.hits', 'default' => true, 'cell' => fn($r) => Text::faDigits((string)(int)$r['hits'])],
                'id' => ['label' => 'شناسه', 'sort' => 'r.id', 'cell' => fn($r) => (int)$r['id']],
            ],
            'bulk' => ['delete' => ['حذف ریدایرکت‌های انتخاب‌شده', 'settings']], 'undo' => self::redirectsUndo(),
            'empty' => 'هنوز ریدایرکتی ثبت نشده است.',
        ];
        $this->page('ریدایرکت‌ها', $h . \Ario\AdminList::render($c));
    }
    /** @return array{0:bool,1:string} */
    public static function validateRedirect(string $from, string $to, int $code): array
    {
        $from = '/' . trim(rawurldecode(trim($from)), '/') . '/'; $to = trim($to);
        if ($from === '//' || $from === '/') return [false, 'مسیر مبدأ نامعتبر است.'];
        if (!in_array($code, [301, 302, 307, 308], true)) return [false, 'کد نامعتبر است.'];
        $internal = !preg_match('#^https?://#i', $to);
        if ($internal) { if ($to === '' || $to[0] !== '/') return [false, 'مقصد داخلی باید با / شروع شود.']; $to = '/' . trim(rawurldecode($to), '/') . '/'; }
        elseif (!preg_match('#^https://[^\s"<>]+$#', $to)) return [false, 'مقصد خارجی باید https معتبر باشد.'];
        $kf = Text::pathHash($from);
        if ($internal && Text::pathHash($to) === $kf) return [false, 'مبدأ و مقصد یکی است (حلقه).'];
        if (DB::val('SELECT id FROM {p}redirects WHERE from_hash = ?', [$kf])) return [false, 'برای این مسیر ریدایرکت وجود دارد.'];
        if (DB::val('SELECT id FROM {p}permalinks WHERE path_hash = ?', [$kf])) return [false, 'این مسیر محتوای زنده دارد؛ ریدایرکت آن را از دسترس خارج می‌کند.'];
        if ($internal && DB::val('SELECT id FROM {p}redirects WHERE from_hash = ?', [Text::pathHash($to)])) return [false, 'زنجیره: مقصد خودش ریدایرکت است.'];
        if (DB::val('SELECT id FROM {p}redirects WHERE to_path = ?', [$from])) return [false, 'زنجیره: ریدایرکت دیگری به این مبدأ اشاره می‌کند.'];
        if ($internal && !DB::val('SELECT id FROM {p}permalinks WHERE path_hash = ?', [Text::pathHash($to)]) && !in_array(trim($to, '/'), ['', 'product', 'blog', 'all-posts', 'wood', 'metal'], true)) return [false, 'مقصد داخلی پیدا نشد (مسیر ثبت‌شده در CMS نیست).'];
        DB::insert('redirects', ['from_hash' => $kf, 'from_path' => mb_substr($from, 0, 700), 'to_path' => mb_substr($to, 0, 700), 'code' => $code, 'created_at' => DB::now()]);
        return [true, ''];
    }

    // ───────── بکاپ، بازیابی، به‌روزرسانی ─────────
    private function backups(array $seg): void
    {
        $this->need('settings');
        if (Http::method() === 'POST') {
            $this->csrf(); $act = Http::post('act');
            try {
                if ($act === 'backup') { $r = Backup::run('manual'); $this->flash($r['ok'] ? 'بکاپ ساخته و اعتبارسنجی شد: ' . $r['file'] : 'بکاپ ناموفق: ' . $r['detail']); }
                elseif ($act === 'restore') { $r = Backup::restore((int)Http::post('id')); $this->flash($r[1]); }
                elseif ($act === 'upload_restore') {
                    $f = $_FILES['bak'] ?? null; if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new \RuntimeException('فایل بکاپ انتخاب نشد.');
                    $name = 'uploaded-' . gmdate('Ymd-His') . '.zip'; move_uploaded_file($f['tmp_name'], ARIO_STORAGE . '/backups/' . $name);
                    $bid = DB::insert('backups', ['file' => $name, 'kind' => 'manual', 'size_bytes' => (int)filesize(ARIO_STORAGE . '/backups/' . $name), 'sha256' => hash_file('sha256', ARIO_STORAGE . '/backups/' . $name), 'state' => 'ok', 'detail' => 'بارگذاری‌شده', 'created_at' => DB::now()]);
                    $r = Backup::restore($bid); $this->flash($r[1]);
                } elseif ($act === 'update') {
                    $f = $_FILES['pkg'] ?? null; if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new \RuntimeException('بسته به‌روزرسانی انتخاب نشد.');
                    $r = Backup::update($f['tmp_name']); $this->flash($r[1]);
                }
            } catch (\Throwable $e) { $this->flash('خطا: ' . $e->getMessage()); }
            Http::redirect('/admin/backups');
        }
        $last = DB::one("SELECT created_at, size_bytes FROM {p}backups WHERE state = 'ok' ORDER BY id DESC LIMIT 1");
        $szf = fn(int $b) => $b >= 1048576 ? Text::faDigits(number_format($b / 1048576, 1)) . ' مگابایت' : Text::faDigits(number_format($b / 1024, 0)) . ' کیلوبایت';
        $h = '<div class="cards4"><div class="stat"><b dir="ltr">' . e(ARIO_VERSION) . '</b><span>نسخهٔ نصب‌شده</span></div><div class="stat"><b>' . Text::faDigits((string)(int)DB::val("SELECT COUNT(*) FROM {p}backups WHERE state = 'ok'")) . '</b><span>بکاپ سالم (حداکثر ۴ نگه داشته می‌شود)</span></div><div class="stat"><b>' . ($last ? '<bdi dir="ltr">' . e(substr((string)$last['created_at'], 0, 16)) . '</bdi>' : '—') . '</b><span>آخرین بکاپ سالم (UTC)' . ($last ? ' · ' . $szf((int)$last['size_bytes']) : '') . '</span></div></div>';
        $h .= '<form method="post" class="panel side-card" style="margin-bottom:16px">' . $this->tok() . '<h2>ساخت بکاپ</h2><p class="meta">بکاپ هفتگی خودکار: cron پنل هاست باید هر ساعت این آدرس را باز کند: <bdi dir="ltr">' . e(Http::baseUrl()) . '/cron/run?token=' . e(Backup::cronToken()) . '</bdi> (راه‌اندازی cron روی هاست واقعی توسط مالک انجام و آزموده می‌شود).</p><p><button class="btn primary" name="act" value="backup">ساخت بکاپ اکنون</button></p></form>';
        $h .= '<section class="panel desk-list"><div class="list-heading"><h2>بکاپ‌های اخیر</h2></div><div class="tablewrap"><table class="inventory"><thead><tr><th>زمان (UTC)</th><th>فایل</th><th>نوع</th><th>حجم</th><th>وضعیت</th><th>اقدام</th></tr></thead><tbody>';
        $rows = DB::all('SELECT * FROM {p}backups ORDER BY id DESC LIMIT 30');
        foreach ($rows as $b) $h .= '<tr><td data-label="زمان" class="idcell"><bdi dir="ltr">' . e((string)$b['created_at']) . '</bdi></td><td data-label="فایل"><bdi dir="ltr">' . e($b['file']) . '</bdi></td><td data-label="نوع">' . e($b['kind']) . '</td><td data-label="حجم">' . $szf((int)$b['size_bytes']) . '</td><td data-label="وضعیت">' . \Ario\AdminUi::badge($b['state'] === 'ok' ? 'سالم' : $b['state'], $b['state'] === 'ok' ? 'ok' : 'no') . ' <small>' . e((string)$b['detail']) . '</small></td><td data-label="اقدام">' . ($b['state'] === 'ok' ? '<form method="post" onsubmit="return confirm(\'سایت با این بکاپ بازیابی شود؟ ابتدا یک بکاپ پیش‌از‌بازیابی گرفته می‌شود.\')">' . $this->tok() . '<input type="hidden" name="id" value="' . $b['id'] . '"><button class="btn danger" name="act" value="restore">بازیابی</button> <a class="btn" href="/admin/backups/download/' . $b['id'] . '">دانلود</a></form>' : '') . '</td></tr>';
        if (!$rows) $h .= '<tr><td colspan="6"><div class="empty"><b>هنوز بکاپی ساخته نشده است.</b></div></td></tr>';
        $h .= '</tbody></table></div></section><div class="fields">';
        $h .= '<form method="post" enctype="multipart/form-data" class="panel side-card" onsubmit="return confirm(\'سایت با فایل انتخاب‌شده جایگزین می‌شود. ادامه می‌دهید؟\')">' . $this->tok() . '<h2>انتقال به نصب تازه / بازیابی از فایل</h2><p class="meta">عملیات حساس: پیش از بازیابی بکاپ خودکار گرفته می‌شود.</p><label>فایل بکاپ (zip)<input type="file" name="bak" accept=".zip"></label><p><button class="btn danger" name="act" value="upload_restore">بارگذاری و بازیابی</button></p></form>';
        $h .= '<form method="post" enctype="multipart/form-data" class="panel side-card">' . $this->tok() . '<h2>به‌روزرسانی</h2><p class="meta">بسته باید امضای معتبر داشته باشد. پیش از ارتقا بکاپ گرفته می‌شود و در صورت شکست، فایل‌ها و دیتابیس برمی‌گردند.</p><label>بستهٔ به‌روزرسانی (zip)<input type="file" name="pkg" accept=".zip"></label><p><button class="btn primary" name="act" value="update">پیش‌بررسی و ارتقا</button></p></form></div>';
        if (($seg[1] ?? '') === 'download' && isset($seg[2])) {
            $b = DB::one("SELECT * FROM {p}backups WHERE id = ? AND state = 'ok'", [(int)$seg[2]]); $f = $b ? ARIO_STORAGE . '/backups/' . basename($b['file']) : '';
            if ($b && is_file($f)) { Auth::audit('backup.download', 'backup', (string)$b['id']); header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="' . basename($b['file']) . '"'); header('Content-Length: ' . filesize($f)); readfile($f); exit; }
        }
        $this->page('بکاپ و به‌روزرسانی', $h);
    }

    // ───────── انتقال مرحله‌ای رسانه ─────────
    private function mediaImport(): void
    {
        $this->need('settings');
        if (!is_dir(ARIO_STORAGE . '/imports')) @mkdir(ARIO_STORAGE . '/imports', 0750, true);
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
        $h .= '<form method="post" class="panel side-card media-setup">' . $this->tok() . '<h2>تنظیم و شروع انتقال</h2><p class="meta">فایل‌ها در <bdi dir="ltr">wp-content/uploads/…</bdi> با همان مسیر سایت قدیم ذخیره می‌شوند تا URL تصویرها پس از انتقال دامنه معتبر بماند. فقط تصویر، فقط میزبان مجاز، تکراری‌ها (sha256) دوباره نوشته نمی‌شوند.</p><label>میزبان‌های مجاز (با کاما)<input dir="ltr" name="hosts" value="' . e((string)Settings::get('media_hosts', 'ario.co')) . '"></label><div class="savebar" style="position:static;padding:0;border:0"><button class="btn primary" name="act" value="start"' . ($pending ? '' : ' disabled') . '>شروع انتقال</button><button class="btn" name="act" value="hosts">ذخیرهٔ میزبان‌ها</button><a class="btn ghost" href="/admin/media-import?export=1">فهرست باقی‌مانده (CSV)</a></div></form>';
        if ($run) {
            $h .= '<section class="panel side-card"><h2>اجرا #' . (int)$run['id'] . '</h2><p>وضعیت: <b id="m-state">' . e($run['state']) . '</b></p><progress id="m-bar" max="' . max(1, (int)$run['total_rows']) . '" value="0"></progress> <span id="m-text"></span><p><button class="btn primary" id="m-go" data-run="' . (int)$run['id'] . '" data-csrf="' . e(\Ario\Csrf::session()) . '">' . ($run['cursor_pos'] > 0 ? 'ادامه' : 'اجرا') . '</button> <button class="btn ghost" id="m-stop">توقف</button></p>';
            $cnt = DB::all('SELECT action, COUNT(*) c FROM {p}import_rows WHERE run_id = ? GROUP BY action', [$run['id']]);
            $h .= '<div class="tablewrap"><table class="inventory"><thead><tr><th>نتیجه</th><th>تعداد</th></tr></thead><tbody>'; foreach ($cnt as $c) $h .= '<tr><td data-label="نتیجه">' . e($c['action']) . '</td><td data-label="تعداد">' . Text::faDigits((string)(int)$c['c']) . '</td></tr>'; $h .= '</tbody></table></div>';
            $errs = DB::all("SELECT * FROM {p}import_rows WHERE run_id = ? AND action = 'error' ORDER BY id DESC LIMIT 30", [$run['id']]);
            if ($errs) { $h .= '<h2>خطاها</h2><table><tbody>'; foreach ($errs as $x) $h .= '<tr><td dir="ltr">' . e($x['legacy_id']) . '</td><td>' . e($x['message']) . '</td></tr>'; $h .= '</tbody></table><form method="post">' . $this->tok() . '<input type="hidden" name="run" value="' . (int)$run['id'] . '"><button class="ghost" name="act" value="retry">تلاش مجدد خطاها (و ادامه)</button></form>'; }
            $h .= '</section><script>(()=>{const g=document.getElementById("m-go"),bar=document.getElementById("m-bar"),t=document.getElementById("m-text");let stop=false;document.getElementById("m-stop").onclick=()=>stop=true;g.onclick=async()=>{stop=false;g.disabled=true;let n=0;for(;;){const fd=new FormData();fd.append("act","chunk");fd.append("run",g.dataset.run);fd.append("_csrf",g.dataset.csrf);let d;try{d=await(await fetch("/admin/media-import",{method:"POST",body:fd,credentials:"same-origin"})).json()}catch(e){t.textContent="اتصال قطع شد؛ «ادامه» بزنید.";g.disabled=false;return}if(!d.ok){t.textContent=d.message;g.disabled=false;return}n+=d.processed;bar.max=Math.max(bar.max,n+d.remaining);bar.value=n;t.textContent=n+" پردازش شد، "+d.remaining+" باقی‌مانده";if(d.done||stop){g.disabled=false;if(d.done)location.reload();return}}}})();</script>';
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
            $main = $this->wsGroup('منبع رسمی', '<label>آدرس صفحه رسمی همین مدل<input dir="ltr" name="source_url" value="' . e((string)$it['source_url']) . '"></label><label>وضعیت منبع<select name="source_status">' . $opt(['find_source', 'verify_candidate', 'matched_partial', 'matched', 'rejected'], $it['source_status']) . '</select></label><label>برند منبع<input name="source_brand" value="' . e((string)$it['source_brand']) . '"></label><label>مدل/نسخه منبع<input dir="ltr" name="source_model" value="' . e((string)$it['source_model']) . '"></label>')
                . $this->wsGroup('متن', '<label class="wide">متن اصلی (با تاریخ دریافت: ' . e((string)($it['fetched_at'] ?: '—')) . ')<textarea dir="ltr" name="original_text" rows="6">' . e((string)$it['original_text']) . '</textarea></label><label class="wide">ترجمه فارسی (پیش‌نمایش؛ تا «تأییدشده» منتشر نمی‌شود)<textarea name="fa_text" rows="6">' . e((string)$it['fa_text']) . '</textarea></label><label class="wide">یادداشت (مثلاً تفاوت ولتاژ/بازار/نسخه)<input name="notes" value="' . e($it['notes']) . '"></label>');
            $h = $this->wsForm($main, 'بازبینی', '<input type="hidden" name="act" value="save"><input type="hidden" name="id" value="' . $it['id'] . '"><p class="meta">محصول: <a href="/admin/products/' . $it['product_id'] . '">' . e($it['title']) . '</a></p><label>وضعیت بازبینی<select name="review_status">' . $opt(['queue', 'in_review', 'approved', 'rejected'], $it['review_status']) . '</select></label>', 'ذخیره', '/admin/enrichment');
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

    // ───────── ترتیب ویترین خانه ─────────
    private function showcase(): void
    {
        $this->need('blocks');
        if (Http::method() === 'POST') {
            $this->csrf();
            foreach ((array)($_POST['ord'] ?? []) as $pid => $o) DB::update('products', ['home_order' => (int)$o, 'home_showcase' => isset($_POST['on'][$pid]) ? 1 : 0, 'home_family' => in_array($_POST['fam'][$pid] ?? '', ['edge', 'cut', 'cnc', 'other'], true) ? $_POST['fam'][$pid] : null], 'id = ?', [(int)$pid]);
            $add = (int)Http::post('add'); if ($add && DB::val("SELECT id FROM {p}products WHERE id = ? AND status = 'published'", [$add])) DB::update('products', ['home_showcase' => 1, 'home_order' => 999], 'id = ?', [$add]);
            Auth::audit('showcase.update', 'products'); Cache::bump(); $this->flash('ترتیب ویترین ذخیره شد.'); Http::redirect('/admin/showcase');
        }
        $rows = DB::all('SELECT id, title, home_order, home_family, status FROM {p}products WHERE home_showcase = 1 AND deleted_at IS NULL ORDER BY home_order, id');
        $t = '<section class="panel desk-list"><div class="list-heading"><h2>محصولات ویترین</h2><span class="count">' . Text::faDigits((string)count($rows)) . ' محصول</span></div><p class="meta" style="padding:0 16px">عدد کوچک‌تر زودتر نمایش داده می‌شود. فقط محصول منتشرشده و قابل‌مشاهده در ویترین می‌آید؛ ۴ کارت اول در شبکه و بقیه در «مشاهده سایر دستگاه‌ها».</p>';
        if (!$rows) $t .= '<div class="empty">هنوز محصولی در ویترین نیست. شناسهٔ داخلی یک محصول منتشرشده را در کارت کناری وارد کنید.</div>';
        else {
            $t .= '<div class="tablewrap"><table class="inventory"><thead><tr><th>محصول</th><th>وضعیت</th><th>ترتیب</th><th>گروه فیلتر</th><th>نمایش</th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $t .= '<tr><td class="idcell"><a class="record" href="/admin/products/' . (int)$r['id'] . '"><span class="record-initial" aria-hidden="true">' . e(mb_substr((string)$r['title'], 0, 1)) . '</span><span><b>' . e($r['title']) . '</b></span></a></td><td data-label="وضعیت">' . ($r['status'] === 'published' ? \Ario\AdminUi::badge('منتشرشده', 'ok') : \Ario\AdminUi::badge('پیش‌نویس؛ نمایش داده نمی‌شود', 'warn')) . '</td><td data-label="ترتیب"><input type="number" name="ord[' . $r['id'] . ']" aria-label="ترتیب" value="' . (int)$r['home_order'] . '" style="width:6rem"></td><td data-label="گروه فیلتر"><select name="fam[' . $r['id'] . ']" aria-label="گروه فیلتر">';
                foreach (['' => '—', 'edge' => 'لبه‌چسبانی', 'cut' => 'برش و دورکن', 'cnc' => 'سی‌ان‌سی', 'other' => 'سایر'] as $k => $l) $t .= '<option value="' . $k . '"' . ((string)$r['home_family'] === (string)$k ? ' selected' : '') . '>' . $l . '</option>';
                $t .= '</select></td><td data-label="نمایش"><label class="chk"><input type="checkbox" name="on[' . $r['id'] . ']" value="1" checked> در ویترین</label></td></tr>';
            }
            $t .= '</tbody></table></div>';
        }
        $h = $this->wsForm($t . '</section>', 'افزودن و ذخیره', '<label>افزودن محصول با شناسه داخلی<input type="number" name="add"></label><p class="meta">محصول باید منتشرشده باشد. حذف تیک «در ویترین» و ذخیره، محصول را از ویترین برمی‌دارد.</p>', 'ذخیره', '/admin/blocks', '');
        $this->page('ترتیب ویترین خانه', $h);
    }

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
        \Ario\AdminUi::$actions = '<a class="btn primary" href="/admin/catalog-docs/new">+ کاتالوگ تازه</a>';
        $docs = \Ario\Library::docs(false);
        $h = '<form method="post" class="panel">' . $this->tok() . '<div class="list-heading"><h2>کاتالوگ‌ها</h2><span class="count" role="status">' . Text::faDigits((string)count($docs)) . ' مورد</span></div>';
        if (!$docs) $h .= '<div class="empty"><p><b>هنوز کاتالوگی ثبت نشده است.</b></p></div>';
        else {
            $h .= '<div class="tablewrap"><table class="inventory"><thead><tr><th>عنوان</th><th>برند / خانواده</th><th>فایل</th><th>ترتیب</th><th>منتشر</th></tr></thead><tbody>';
            foreach ($docs as $d) $h .= '<tr><td class="idcell"><a class="record" href="/admin/catalog-docs/' . $d['id'] . '"><span class="record-initial" aria-hidden="true">' . e(mb_substr((string)$d['title'], 0, 1)) . '</span><span><b>' . e($d['title']) . '</b></span></a></td><td data-label="برند / خانواده">' . e($d['brand'] . ' / ' . $d['family']) . '</td><td data-label="فایل"><a href="' . e(\Ario\Library::href($d)) . '" target="_blank" rel="noopener">' . ($d['file_kind'] === 'upload' ? 'بارگذاری‌شده' : 'نشانی خارجی') . ' ↗</a></td><td data-label="ترتیب"><input type="number" name="pos[' . $d['id'] . ']" value="' . (int)$d['position'] . '" aria-label="ترتیب «' . e($d['title']) . '»" style="width:5rem"></td><td data-label="منتشر"><label class="chk"><input type="checkbox" name="on[' . $d['id'] . ']" value="1"' . ($d['status'] === 'published' ? ' checked' : '') . '> منتشر</label></td></tr>';
            $h .= '</tbody></table></div>';
        }
        $this->page('کتابخانه کاتالوگ', $h . '<div class="list-foot"><button class="btn primary">ذخیره ترتیب و وضعیت</button></div></form><p class="meta">کتابخانهٔ عمومی (صفحهٔ /catalog/) همین فهرست را نشان می‌دهد؛ فیلتر برند و خانواده از مقدارهای ثبت‌شده ساخته می‌شود. عدد ترتیب کوچک‌تر بالاتر می‌آید.</p>');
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
        $tones = ''; foreach (\Ario\Library::TONES as $k => $l) $tones .= '<option value="' . $k . '"' . ($d['tone'] === $k ? ' selected' : '') . '>' . $l . '</option>';
        $main = $this->wsGroup('مشخصات', '<label class="wide">عنوان<input name="title" required value="' . $v('title') . '"></label><label>برند<input name="brand" value="' . $v('brand') . '"></label><label>خانواده محصول<input name="family" value="' . $v('family') . '"></label>')
            . $this->wsGroup('جلد', '<label>رنگ جلد<select name="tone">' . $tones . '</select></label><label>برچسب روی جلد<input name="cover_label" value="' . $v('cover_label') . '"></label><label>تصویر جلد (مسیر یا بارگذاری)<input dir="ltr" name="cover_image" value="' . $v('cover_image') . '"></label><label>بارگذاری تصویر جلد جدید<input type="file" name="cover" accept="image/jpeg,image/png,image/webp"></label>')
            . $this->wsGroup('فایل PDF', '<p class="wide">فایل فعلی: ' . ($d['file_url'] !== '' ? '<a dir="ltr" href="' . e(\Ario\Library::href($d)) . '" target="_blank" rel="noopener">' . e($d['file_url']) . '</a>' : '—') . '</p><label>جایگزینی PDF (تا ۴۰ مگابایت)<input type="file" name="pdf" accept="application/pdf"></label><label>یا نشانی خارجی PDF (https)<input dir="ltr" name="file_url" value="' . ($d['file_kind'] === 'external' ? $v('file_url') : '') . '"></label>');
        $side = '<label>ترتیب<input type="number" name="position" value="' . (int)$d['position'] . '"></label><label>وضعیت<select name="status"><option value="published"' . ($d['status'] === 'published' ? ' selected' : '') . '>منتشرشده</option><option value="draft"' . ($d['status'] === 'draft' ? ' selected' : '') . '>پیش‌نویس</option></select></label>'
            . ($id ? '<button class="btn ghost danger-text" name="delete" value="1" onclick="return confirm(\'این کاتالوگ حذف شود؟\')">حذف کاتالوگ</button>' : '');
        $h = ($err ? '<p class="flash err" role="alert">' . e($err) . '</p>' : '') . $this->wsForm($main, 'انتشار', $side, 'ذخیره', '/admin/catalog-docs', 'enctype="multipart/form-data" data-guard');
        $this->page($id ? 'ویرایش کاتالوگ' : 'کاتالوگ تازه', $h);
    }

    // ───────── منو و فوتر ─────────
    private function menus(): void
    {
        $this->need('blocks');
        $m = isset(\Ario\Nav::MENUS[Http::get('m')]) ? Http::get('m') : 'header';
        \Ario\Nav::seedIfEmpty();
        if (Http::method() === 'POST') {
            $this->csrf();
            if (Http::post('reset') === '1') {
                DB::exec('DELETE FROM {p}menu_items WHERE menu = ?', [$m]);
                foreach (json_decode((string)file_get_contents(ARIO_APP . '/seed/menu-items.json'), true) ?: [] as $i) if ($i['menu'] === $m) DB::insert('menu_items', $i + ['visible' => 1]);
                Auth::audit('menu.reset', 'menu_items', $m); Cache::bump(); $this->flash('منو به نسخه اولیه طرح برگشت.'); Http::redirect('/admin/menus?m=' . $m);
            }
            $errs = []; $clean = fn(string $v, int $n) => mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $v) ?? ''), 0, $n);
            $rows = [];
            foreach ((array)($_POST['r'] ?? []) as $id => $r) $rows[(int)$id] = (array)$r;
            foreach ((array)($_POST['n'] ?? []) as $k => $r) if (trim((string)($r['title'] ?? '')) !== '') $rows['n' . $k] = (array)$r;
            foreach ($rows as $id => $r) {
                if (!empty($r['del'])) { if (is_int($id)) DB::exec('DELETE FROM {p}menu_items WHERE id = ? AND menu = ?', [$id, $m]); continue; }
                $d = ['menu' => $m, 'section' => $clean((string)($r['section'] ?? ''), 120), 'subgroup' => $clean((string)($r['subgroup'] ?? ''), 120), 'kind' => ($r['kind'] ?? '') === 'feature' ? 'feature' : 'link',
                    'title' => $clean((string)($r['title'] ?? ''), 200), 'url' => $clean((string)($r['url'] ?? ''), 1000), 'badge' => $clean((string)($r['badge'] ?? ''), 40), 'image' => $clean((string)($r['image'] ?? ''), 500),
                    'position' => (int)($r['position'] ?? 0), 'visible' => !empty($r['visible']) ? 1 : 0];
                if ($d['title'] === '' || !\Ario\Nav::safeUrl($d['url'])) { $errs[] = 'ردیف «' . $d['title'] . '» رد شد: عنوان و نشانی معتبر (https، مسیر /، tel، mailto) لازم است.'; continue; }
                if ($d['image'] !== '' && !preg_match('#^(/|https://)#', $d['image'])) { $errs[] = 'تصویر «' . $d['title'] . '» باید مسیر یا https باشد.'; $d['image'] = ''; }
                if (is_int($id)) DB::update('menu_items', $d, 'id = ? AND menu = ?', [$id, $m]); else DB::insert('menu_items', $d);
            }
            Auth::audit('menu.save', 'menu_items', $m); Cache::bump();
            $this->flash($errs ? 'ذخیره شد؛ ' . implode(' ', $errs) : 'منو ذخیره شد و روی سایت اعمال شد.'); Http::redirect('/admin/menus?m=' . $m);
        }
        $h = '<p class="tabs" role="navigation" aria-label="محل منو">'; foreach (\Ario\Nav::MENUS as $k => $l) $h .= '<a' . ($k === $m ? ' aria-current="page"' : '') . ' href="/admin/menus?m=' . $k . '">' . e($l) . '</a> ';
        $h .= '</p>' . \Ario\AdminUi::scope('global', 'منوی «' . (\Ario\Nav::MENUS[$m] ?? $m) . '» روی همهٔ صفحه‌های سایت دیده می‌شود. «بخش» عنوان منوی بازشونده یا ستون فوتر است و «گروه» عنوان ستون داخل منوی بزرگ؛ «کارت تصویری» ردیف پایانی منوی بزرگ است.');
        $h .= '<form method="post" class="panel desk-list" data-guard>' . $this->tok() . '<div class="list-heading"><h2>آیتم‌های ' . e(\Ario\Nav::MENUS[$m] ?? $m) . '</h2></div><p class="meta" style="padding:0 24px" id="live" role="status">برای تغییر ترتیب از دکمه‌های «بالا» و «پایین» هر آیتم استفاده کنید؛ سپس «ذخیره و اعمال».</p><ol class="mi-list" data-sortlist>';
        $row = function (string $pre, array $i, bool $new = false) use ($m): string {
            $f = fn(string $k, string $label, bool $ltr = false) => '<label>' . e($label) . '<input name="' . $pre . '[' . $k . ']" value="' . e((string)($i[$k] ?? '')) . '"' . ($ltr ? ' dir="ltr"' : '') . '></label>';
            $t = (string)($i['title'] ?? ''); $vis = ($i['visible'] ?? 1) ? 1 : 0;
            $x = '<li class="mi-wrap" style="display:contents"><details class="mi"' . ($new ? '' : '') . '><summary><b>' . e($new ? '+ آیتم تازه' : $t) . '</b>' . (!$new ? ' <small>' . e((string)($i['section'] ?? '')) . (($i['subgroup'] ?? '') !== '' ? ' › ' . e((string)$i['subgroup']) : '') . '</small>' . (($i['badge'] ?? '') !== '' ? ' ' . \Ario\AdminUi::badge((string)$i['badge'], '') : '') . (($i['kind'] ?? 'link') === 'feature' ? ' ' . \Ario\AdminUi::badge('کارت تصویری', 'warn') : '') . ' ' . ($vis ? '' : \Ario\AdminUi::badge('پنهان', 'mute')) : '') . '<span class="grp">'
                . (!$new ? '<button type="button" class="icon-btn" data-move="up" aria-label="بالا">↑</button><button type="button" class="icon-btn" data-move="down" aria-label="پایین">↓</button>' : '') . '</span></summary><div class="fields">'
                . $f('section', 'بخش') . ($m === 'header' ? $f('subgroup', 'گروه') . '<label>نوع<select name="' . $pre . '[kind]"><option value="link"' . (($i['kind'] ?? 'link') === 'link' ? ' selected' : '') . '>پیوند</option><option value="feature"' . (($i['kind'] ?? '') === 'feature' ? ' selected' : '') . '>کارت تصویری</option></select></label>' : '')
                . $f('title', 'عنوان') . $f('url', 'نشانی', true) . $f('badge', 'نشان') . ($m === 'header' ? $f('image', 'تصویر (مسیر یا https)', true) : '')
                . '<label>ترتیب (کوچک‌تر اول)<input type="number" name="' . $pre . '[position]" value="' . (int)($i['position'] ?? 0) . '"></label>'
                . '<label class="chk"><input type="checkbox" name="' . $pre . '[visible]" value="1"' . ($vis ? ' checked' : '') . '> نمایش در سایت</label>' . (isset($i['id']) ? '<label class="chk"><input type="checkbox" name="' . $pre . '[del]" value="1"> حذف این آیتم</label>' : '')
                . '</div></details></li>';
            return $x;
        };
        foreach (\Ario\Nav::items($m, false) as $i) $h .= $row('r[' . $i['id'] . ']', $i);
        $maxPos = (int)DB::val('SELECT COALESCE(MAX(position),0) FROM {p}menu_items WHERE menu = ?', [$m]);
        for ($k = 0; $k < 3; $k++) $h .= $row('n[' . $k . ']', ['position' => $maxPos + 10 * ($k + 1), 'visible' => 1], true);
        $h .= '</ol><div class="savebar"><button class="btn primary">ذخیره و اعمال</button> <button class="btn danger" name="reset" value="1" onclick="return confirm(\'همه ردیف‌های این منو به نسخه اولیه طرح برگردد؟\')">بازگشت به نسخه طرح</button></div></form>';
        $this->page('منو و فوتر', $h);
    }
}
