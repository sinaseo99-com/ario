<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{Auth, Catalog, Csrf, DB, Http, Importer, Media, Registry, Sanitizer, Settings, Text, Units};

/** پنل مدیریت فارسی RTL. هر عملیات: ورود → مجوز نقش → CSRF → اعتبارسنجی → ثبت رویداد مدیریتی. */
final class AdminController
{
    private const STATUS_FA = ['new' => 'جدید', 'contacted' => 'تماس گرفته شد', 'closed' => 'بسته', 'spam' => 'هرزنامه'];

    public function dispatch(string $rest): void
    {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        header('X-Frame-Options: DENY');
        $rest = trim($rest, '/');
        $seg = $rest === '' ? [] : explode('/', $rest);
        $first = $seg[0] ?? '';
        if ($first === 'login') { $this->login(); return; }
        $user = Auth::user();
        if (!$user) Http::redirect('/admin/login');
        if ($first === 'logout' && Http::method() === 'POST') { $this->csrf(); Auth::logout(); Http::redirect('/admin/login'); }
        switch ($first) {
            case '': case 'dashboard': $this->need('inquiries.view'); $this->dashboard(); return;
            case 'products': $this->need('products'); isset($seg[1]) ? $this->productEdit((int)$seg[1]) : $this->products(); return;
            case 'brands': $this->need('brands'); isset($seg[1]) ? $this->brandEdit((int)$seg[1]) : $this->brands(); return;
            case 'inquiries': $this->need('inquiries'); isset($seg[1]) ? $this->inquiryShow((int)$seg[1]) : $this->inquiries(); return;
            case 'blocks': $this->need('blocks'); $this->blocks(); return;
            case 'settings': $this->need('settings'); $this->settings(); return;
            case 'import': $this->need('import'); $this->import($seg[1] ?? ''); return;
            case 'review': $this->need('products'); $this->review(); return;
        }
        $this->page('۴۰۴', '<p>صفحه پنل پیدا نشد.</p>', 404);
    }

    // ───────── زیرساخت ─────────
    private function need(string $perm): void
    {
        if (!Auth::can($perm)) $this->page('دسترسی ندارید', '<p>نقش شما اجازه این بخش را ندارد.</p>', 403);
    }
    private function csrf(): void
    {
        if (!Csrf::verifySession(Http::post('_csrf'))) $this->page('نشست منقضی شد', '<p>صفحه را تازه کنید و دوباره تلاش کنید.</p>', 400);
    }
    private function tok(): string { return '<input type="hidden" name="_csrf" value="' . e(Csrf::session()) . '">'; }
    private function flash(string $msg = ''): string
    {
        Auth::start();
        if ($msg !== '') { $_SESSION['flash'] = $msg; return ''; }
        $m = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);
        return $m ? '<p class="flash" role="status">' . e($m) . '</p>' : '';
    }
    private function page(string $title, string $body, int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: text/html; charset=utf-8');
        $u = Auth::user();
        $nav = '';
        if ($u) {
            $items = ['dashboard' => ['داشبورد', 'inquiries.view'], 'inquiries' => ['استعلام‌ها', 'inquiries'], 'products' => ['محصولات', 'products'], 'brands' => ['برندها', 'brands'], 'blocks' => ['بلوک‌های خانه', 'blocks'],
                'import' => ['ورود داده (import)', 'import'], 'review' => ['موارد برای بازبینی', 'products'], 'settings' => ['تنظیمات', 'settings']];
            foreach ($items as $k => [$lbl, $perm]) if (Auth::can($perm)) $nav .= '<a href="/admin/' . $k . '">' . e($lbl) . '</a>';
            $nav .= '<a href="/" target="_blank" rel="noopener">مشاهده سایت ↗</a><form method="post" action="/admin/logout">' . $this->tok() . '<button>خروج (' . e($u['display_name'] ?: $u['username']) . ')</button></form>';
        }
        echo '<!doctype html><html dir="rtl" lang="fa"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . e($title) . ' | پنل آریو</title><link rel="stylesheet" href="/assets/admin.css?v=' . ARIO_VERSION . '"></head><body><header class="top"><strong>پنل آریو</strong><nav>' . $nav . '</nav></header><main class="adm"><h1>' . e($title) . '</h1>' . $this->flash() . $body . '</main><script src="/assets/admin.js?v=' . ARIO_VERSION . '" defer></script></body></html>';
        exit;
    }

    // ───────── ورود ─────────
    private function login(): void
    {
        $err = '';
        if (Http::method() === 'POST') {
            if (!Csrf::verifySession(Http::post('_csrf'))) $err = 'فرم منقضی شده؛ دوباره تلاش کنید.';
            else { [$ok, $err] = Auth::attempt(trim(Http::post('username')), Http::post('password')); if ($ok) Http::redirect('/admin/'); }
        }
        $this->page('ورود', ($err ? '<p class="flash err" role="alert">' . e($err) . '</p>' : '') . '<form method="post" class="box narrow">' . $this->tok()
            . '<label>نام کاربری<input name="username" autocomplete="username" required autofocus dir="ltr"></label><label>گذرواژه<input type="password" name="password" autocomplete="current-password" required dir="ltr"></label><button class="primary">ورود</button></form>', $err ? 401 : 200);
    }

    // ───────── داشبورد ─────────
    private function dashboard(): void
    {
        $c = fn(string $sql, array $p = []) => (int)DB::val($sql, $p);
        $b = '<div class="cards">'
            . '<a class="stat" href="/admin/inquiries?status=new"><b>' . Text::faDigits((string)$c("SELECT COUNT(*) FROM {p}leads WHERE status='new'")) . '</b><span>استعلام جدید</span></a>'
            . '<a class="stat" href="/admin/products?status=published"><b>' . Text::faDigits((string)$c("SELECT COUNT(*) FROM {p}products WHERE status='published' AND deleted_at IS NULL")) . '</b><span>محصول منتشرشده</span></a>'
            . '<a class="stat" href="/admin/products?status=draft"><b>' . Text::faDigits((string)$c("SELECT COUNT(*) FROM {p}products WHERE status='draft' AND deleted_at IS NULL")) . '</b><span>پیش‌نویس</span></a>'
            . '<a class="stat" href="/admin/review"><b>' . Text::faDigits((string)$c('SELECT COUNT(*) FROM {p}review_flags WHERE resolved = 0')) . '</b><span>مورد برای بازبینی</span></a></div>';
        $this->page('داشبورد', $b . '<p>نسخه ' . e(ARIO_VERSION) . ' · PHP ' . e(PHP_VERSION) . ' · ایندکس موتورهای جست‌وجو: <b>' . (Settings::get('robots_index') === '1' ? 'روشن' : 'خاموش (پیش‌نمایش)') . '</b></p>');
    }

    // ───────── محصولات ─────────
    private function products(): void
    {
        $q = trim(Http::get('q')); $st = Http::get('status'); $pageNo = max(1, (int)Http::get('page', '1'));
        $w = ['p.deleted_at IS NULL']; $par = [];
        if ($q !== '') { $w[] = '(p.title LIKE ? OR p.model LIKE ? OR p.legacy_id = ?)'; $par = ['%' . $q . '%', '%' . $q . '%', ctype_digit($q) ? (int)$q : 0]; }
        if (in_array($st, ['published', 'draft'], true)) { $w[] = 'p.status = ?'; $par[] = $st; }
        $where = implode(' AND ', $w);
        $total = (int)DB::val("SELECT COUNT(*) FROM {p}products p WHERE $where", $par);
        $rows = DB::all("SELECT p.*, b.name_fa brand FROM {p}products p LEFT JOIN {p}brands b ON b.id = p.brand_id WHERE $where ORDER BY p.id DESC LIMIT 50 OFFSET " . (($pageNo - 1) * 50), $par);
        $t = '<form class="filters" method="get"><input name="q" placeholder="جست‌وجو: عنوان، مدل یا شناسه قدیمی" value="' . e($q) . '"><select name="status"><option value="">همه وضعیت‌ها</option><option value="published"' . ($st === 'published' ? ' selected' : '') . '>منتشرشده</option><option value="draft"' . ($st === 'draft' ? ' selected' : '') . '>پیش‌نویس</option></select><button>فیلتر</button></form>';
        $t .= '<table><thead><tr><th>شناسه قدیمی</th><th>عنوان</th><th>برند</th><th>وضعیت</th><th>کاتالوگ</th><th>ویرایش</th></tr></thead><tbody>';
        foreach ($rows as $r) $t .= '<tr><td dir="ltr">' . (int)$r['legacy_id'] . '</td><td><a href="/admin/products/' . $r['id'] . '">' . e($r['title']) . '</a></td><td>' . e((string)$r['brand']) . '</td><td>' . ($r['status'] === 'published' ? 'منتشرشده' : 'پیش‌نویس') . ' <small dir="ltr">(' . e((string)$r['source_status']) . ')</small></td><td>' . ($r['catalog_visibility'] === 'hidden' ? 'مخفی' : 'قابل مشاهده') . '</td><td>' . ($r['admin_locked'] ? 'دستی' : '—') . '</td></tr>';
        $t .= '</tbody></table><p>' . Text::faDigits((string)$total) . ' محصول. ' . ($total > $pageNo * 50 ? '<a href="?page=' . ($pageNo + 1) . '&q=' . urlencode($q) . '&status=' . urlencode($st) . '">صفحه بعد ←</a>' : '') . '</p>';
        $this->page('محصولات', $t);
    }

    private function productEdit(int $id): void
    {
        $p = DB::one('SELECT * FROM {p}products WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$p) $this->page('پیدا نشد', '<p>محصول وجود ندارد.</p>', 404);
        $errors = [];
        if (Http::method() === 'POST') {
            $this->csrf();
            $in = $this->productInput($errors);
            if (!$errors) {
                DB::tx(function () use ($id, $p, $in) {
                    DB::update('products', $in['row'] + ['admin_locked' => 1, 'updated_at' => DB::now()]
                        + ($in['row']['status'] === 'published' && !$p['published_at'] ? ['published_at' => DB::now()] : []), 'id = ?', [$id]);
                    DB::exec('DELETE FROM {p}product_attributes WHERE product_id = ?', [$id]);
                    foreach ($in['attrs'] as $i => $a) {
                        $n = Units::parse($a['raw']);
                        DB::insert('product_attributes', ['product_id' => $id, 'position' => $i, 'name' => $a['name'], 'short_label' => $a['label'] ?: null, 'raw_value' => $a['raw'],
                            'is_visible' => $a['visible'], 'is_highlight' => $a['highlight'], 'num_min' => $n['min'] ?? null, 'num_max' => $n['max'] ?? null, 'unit' => $n['unit'] ?? null,
                            'base_min' => $n['base_min'] ?? null, 'base_max' => $n['base_max'] ?? null, 'dimension' => $n['dimension'] ?? null]);
                    }
                });
                foreach (['main' => 'image_main', 'gallery' => 'image_gallery'] as $role => $field) {
                    try {
                        foreach (Media::saveUploads($field) as $mid) {
                            if ($role === 'main') DB::exec("DELETE FROM {p}product_media WHERE product_id = ? AND role = 'main'", [$id]);
                            DB::exec('INSERT IGNORE INTO {p}product_media (product_id, media_id, role, position) VALUES (?,?,?,?)', [$id, $mid, $role, (int)DB::val('SELECT COALESCE(MAX(position),0)+1 FROM {p}product_media WHERE product_id = ?', [$id])]);
                        }
                    } catch (\RuntimeException $e) { $errors[] = $e->getMessage(); }
                }
                foreach ((array)($_POST['remove_media'] ?? []) as $mid) DB::exec("DELETE FROM {p}product_media WHERE product_id = ? AND media_id = ? AND role = 'gallery'", [$id, (int)$mid]);
                Auth::audit('product.update', 'product', (string)$id, 'ویرایش دستی؛ import بعدی رونویسی نمی‌کند');
                if (!$errors) { $this->flash('ذخیره شد. این محصول اکنون «ویرایش دستی» است و import مجدد آن را رونویسی نمی‌کند.'); Http::redirect('/admin/products/' . $id); }
            }
            $p = array_merge($p, $in['row'] ?? []);
        }
        $this->page('ویرایش محصول', $this->productForm($p, $errors));
    }

    /** @return array{row:array,attrs:list<array>} */
    private function productInput(array &$errors): array
    {
        $title = trim(Http::post('title'));
        if ($title === '' || mb_strlen($title) > 300) $errors[] = 'عنوان الزامی است (حداکثر ۳۰۰ نویسه).';
        $status = Http::post('status') === 'published' ? 'published' : 'draft';
        $brand = (int)Http::post('brand_id');
        if ($brand && !DB::val('SELECT id FROM {p}brands WHERE id = ?', [$brand])) { $errors[] = 'برند نامعتبر است.'; $brand = 0; }
        $video = trim(Http::post('video_url'));
        if ($video !== '') {
            if (preg_match('#^https://www\.aparat\.com/v/([A-Za-z0-9]+)/?$#', $video, $m) || preg_match('#^https://www\.aparat\.com/video/video/embed/videohash/([A-Za-z0-9]+)/vt/frame#', $video, $m)) $video = 'https://www.aparat.com/video/video/embed/videohash/' . $m[1] . '/vt/frame';
            else { $errors[] = 'فقط لینک آپارات پذیرفته می‌شود (aparat.com/v/…).'; $video = ''; }
        }
        $attrs = [];
        $names = (array)($_POST['attr_name'] ?? []);
        foreach ($names as $i => $n) {
            $n = trim((string)$n); $raw = trim((string)($_POST['attr_value'][$i] ?? ''));
            if ($n === '' && $raw === '') continue;
            if ($n === '') { $errors[] = 'ردیف ' . ($i + 1) . ' مشخصات: نام ویژگی خالی است.'; continue; }
            $attrs[] = ['name' => mb_substr($n, 0, 255), 'raw' => $raw, 'label' => mb_substr(trim((string)($_POST['attr_label'][$i] ?? '')), 0, 120),
                'visible' => isset($_POST['attr_visible'][$i]) ? 1 : 0, 'highlight' => isset($_POST['attr_highlight'][$i]) ? 1 : 0];
        }
        $family = Http::post('home_family');
        return ['row' => [
            'title' => $title, 'model' => mb_substr(trim(Http::post('model')), 0, 160), 'status' => $status, 'brand_id' => $brand ?: null,
            'catalog_visibility' => Http::post('catalog_visibility') === 'hidden' ? 'hidden' : 'visible',
            'summary' => trim(Http::post('summary')) ?: null, 'body_html' => Sanitizer::clean(Http::post('body_html')) ?: null,
            'video_url' => $video ?: null, 'sku' => trim(Http::post('sku')) ?: null,
            'seo_title' => trim(Http::post('seo_title')) ?: null, 'seo_description' => trim(Http::post('seo_description')) ?: null,
            'home_showcase' => Http::post('home_showcase') === '1' ? 1 : 0, 'home_order' => (int)Http::post('home_order'),
            'home_family' => in_array($family, ['edge', 'cut', 'cnc', 'other'], true) ? $family : null,
        ], 'attrs' => $attrs];
    }

    private function productForm(array $p, array $errors): string
    {
        $id = (int)$p['id'];
        $url = Catalog::productUrl($id);
        $brands = DB::all("SELECT id, name_fa, kind FROM {p}brands WHERE kind = 'brand' ORDER BY name_fa");
        $attrs = DB::all('SELECT * FROM {p}product_attributes WHERE product_id = ? ORDER BY position, id', [$id]);
        $main = Catalog::mainImage($id); $gallery = Catalog::gallery($id);
        $o = fn($v, $cur) => $v == $cur ? ' selected' : '';
        $h = '';
        foreach ($errors as $er) $h .= '<p class="flash err" role="alert">' . e($er) . '</p>';
        $h .= '<form method="post" enctype="multipart/form-data" class="box">' . $this->tok();
        $h .= '<p class="meta">شناسه قدیمی: <bdi dir="ltr">' . (int)$p['legacy_id'] . '</bdi> · مسیر ثابت (مستقل از عنوان، قابل ویرایش در این مرحله نیست): <bdi dir="ltr">' . e((string)$url) . '</bdi>'
            . ($url ? ' · <a target="_blank" rel="noopener" href="' . e($url) . ($p['status'] === 'draft' ? '?preview=1' : '') . '">مشاهده' . ($p['status'] === 'draft' ? ' (پیش‌نمایش خصوصی)' : '') . ' ↗</a>' : '') . '</p>';
        $h .= '<div class="grid2"><label>عنوان<input name="title" required maxlength="300" value="' . e($p['title']) . '"></label><label>مدل<input name="model" dir="ltr" value="' . e($p['model']) . '"></label>';
        $h .= '<label>برند (اختیاری)<select name="brand_id"><option value="">— بدون برند —</option>';
        foreach ($brands as $b) $h .= '<option value="' . $b['id'] . '"' . $o($b['id'], $p['brand_id']) . '>' . e($b['name_fa']) . '</option>';
        $h .= '</select></label><label>وضعیت انتشار<select name="status"><option value="draft"' . $o('draft', $p['status']) . '>پیش‌نویس</option><option value="published"' . $o('published', $p['status']) . '>منتشرشده</option></select></label>';
        $h .= '<label>نمایش در کاتالوگ<select name="catalog_visibility"><option value="visible"' . $o('visible', $p['catalog_visibility']) . '>قابل مشاهده</option><option value="hidden"' . $o('hidden', $p['catalog_visibility']) . '>مخفی (فقط با لینک مستقیم)</option></select></label><label>SKU<input name="sku" dir="ltr" value="' . e((string)$p['sku']) . '"></label></div>';
        $h .= '<label>خلاصه (زیر عنوان)<textarea name="summary" rows="2">' . e((string)$p['summary']) . '</textarea></label>';
        $h .= '<label>متن معرفی و امکانات (HTML ساده؛ هنگام ذخیره پاک‌سازی می‌شود)<textarea name="body_html" rows="9">' . e((string)$p['body_html']) . '</textarea></label>';
        $h .= '<fieldset><legend>مشخصات فنی (اگر مقدار عددی + واحد باشد، برای فیلتر عددی هم تحلیل می‌شود؛ مقدار خام همیشه همان‌طور که نوشتید نمایش داده می‌شود)</legend><table class="attrs"><thead><tr><th>نام ویژگی</th><th>مقدار</th><th>برچسب شاخص</th><th>شاخص بالای صفحه</th><th>نمایش</th></tr></thead><tbody id="attr-rows">';
        $rows = $attrs ?: [];
        $rows[] = ['name' => '', 'raw_value' => '', 'short_label' => '', 'is_highlight' => 0, 'is_visible' => 1];
        foreach ($rows as $i => $a) $h .= '<tr><td><input name="attr_name[' . $i . ']" value="' . e($a['name']) . '"></td><td><input name="attr_value[' . $i . ']" value="' . e($a['raw_value']) . '"></td><td><input name="attr_label[' . $i . ']" value="' . e((string)$a['short_label']) . '"></td><td><input type="checkbox" name="attr_highlight[' . $i . ']" value="1"' . ($a['is_highlight'] ? ' checked' : '') . '></td><td><input type="checkbox" name="attr_visible[' . $i . ']" value="1"' . ($a['is_visible'] ? ' checked' : '') . '></td></tr>';
        $h .= '</tbody></table><button type="button" id="add-attr" class="ghost">+ ردیف جدید</button> <small>برای حذف یک ردیف، نام و مقدارش را خالی کنید.</small></fieldset>';
        $h .= '<fieldset><legend>تصاویر</legend>';
        $h .= '<p>تصویر اصلی فعلی: ' . ($main ? '<img class="thumb" alt="" src="' . e((string)Catalog::mediaUrl($main)) . '">' : '<em>ندارد' . ($main === null && DB::val("SELECT COUNT(*) FROM {p}product_media pm JOIN {p}media m ON m.id=pm.media_id WHERE pm.product_id=? AND pm.role='main' AND m.path IS NULL", [$id]) ? ' (فایل هنوز از سایت قدیم دانلود نشده)' : '') . '</em>') . '</p>';
        $h .= '<label>جایگزینی تصویر اصلی (JPG/PNG/WebP تا ۶MB)<input type="file" name="image_main" accept="image/jpeg,image/png,image/webp"></label>';
        $h .= '<label>افزودن به گالری<input type="file" name="image_gallery[]" accept="image/jpeg,image/png,image/webp" multiple></label>';
        if ($gallery) { $h .= '<div class="thumbs">'; foreach ($gallery as $g) $h .= '<label><img class="thumb" alt="" src="' . e((string)Catalog::mediaUrl($g)) . '"><input type="checkbox" name="remove_media[]" value="' . $g['id'] . '"> حذف</label>'; $h .= '</div>'; }
        $h .= '<label>لینک ویدئو (آپارات؛ اختیاری)<input name="video_url" dir="ltr" placeholder="https://www.aparat.com/v/xxxxx" value="' . e((string)$p['video_url']) . '"></label></fieldset>';
        $h .= '<fieldset><legend>سئو و ویترین خانه</legend><div class="grid2"><label>عنوان سئو (اختیاری)<input name="seo_title" value="' . e((string)$p['seo_title']) . '"></label><label>توضیح متا (اختیاری)<input name="seo_description" value="' . e((string)$p['seo_description']) . '"></label>';
        $h .= '<label><input type="checkbox" name="home_showcase" value="1"' . ($p['home_showcase'] ? ' checked' : '') . '> نمایش در ویترین خانه</label><label>ترتیب در ویترین<input type="number" name="home_order" value="' . (int)$p['home_order'] . '"></label>';
        $h .= '<label>گروه فیلتر ویترین<select name="home_family"><option value="">—</option>';
        foreach (['edge' => 'لبه‌چسبانی', 'cut' => 'برش و دورکن', 'cnc' => 'سی‌ان‌سی', 'other' => 'سایر'] as $k => $l) $h .= '<option value="' . $k . '"' . $o($k, $p['home_family']) . '>' . $l . '</option>';
        $h .= '</select></label></div></fieldset><button class="primary">ذخیره</button> <a href="/admin/products">انصراف</a></form>';
        return $h;
    }

    // ───────── برندها ─────────
    private function brands(): void
    {
        $rows = DB::all('SELECT b.*, g.name_fa grp, (SELECT COUNT(*) FROM {p}products p WHERE p.brand_id = b.id AND p.deleted_at IS NULL) n FROM {p}brands b LEFT JOIN {p}brands g ON g.id = b.parent_id ORDER BY b.kind DESC, b.name_fa');
        $t = '<table><thead><tr><th>برند</th><th>لاتین</th><th>زیر چتر</th><th>مقدار filter_brand قدیم</th><th>محصولات</th></tr></thead><tbody>';
        foreach ($rows as $r) $t .= '<tr><td><a href="/admin/brands/' . $r['id'] . '">' . e($r['name_fa']) . '</a>' . ($r['kind'] === 'group' ? ' <small>(گروه)</small>' : '') . '</td><td dir="ltr">' . e($r['name_latin']) . '</td><td>' . e((string)$r['grp']) . '</td><td dir="ltr">' . e((string)($r['filter_value'] ?? '— تأییدنشده')) . '</td><td>' . Text::faDigits((string)$r['n']) . '</td></tr>';
        $this->page('برندها', $t . '</tbody></table>');
    }
    private function brandEdit(int $id): void
    {
        $b = DB::one('SELECT * FROM {p}brands WHERE id = ?', [$id]);
        if (!$b) $this->page('پیدا نشد', '<p>برند وجود ندارد.</p>', 404);
        $err = [];
        if (Http::method() === 'POST') {
            $this->csrf();
            $nf = trim(Http::post('name_fa')); if ($nf === '') $err[] = 'نام فارسی الزامی است.';
            if (!$err) {
                $data = ['name_fa' => $nf, 'name_latin' => trim(Http::post('name_latin')), 'intro' => trim(Http::post('intro')) ?: null, 'updated_at' => DB::now()];
                try { foreach (Media::saveUploads('logo') as $mid) { $data['logo_media_id'] = $mid; break; } } catch (\RuntimeException $e) { $err[] = $e->getMessage(); }
                if (!$err) { DB::update('brands', $data, 'id = ?', [$id]); Auth::audit('brand.update', 'brand', (string)$id); $this->flash('ذخیره شد.'); Http::redirect('/admin/brands/' . $id); }
            }
        }
        $logo = Catalog::brand($id)['logo_url'] ?? null;
        $h = ''; foreach ($err as $e1) $h .= '<p class="flash err">' . e($e1) . '</p>';
        $h .= '<form method="post" enctype="multipart/form-data" class="box narrow">' . $this->tok() . '<p class="meta">اسلاگ: <bdi dir="ltr">' . e($b['slug']) . '</bdi> · filter_brand قدیم: <bdi dir="ltr">' . e((string)($b['filter_value'] ?? 'تأییدنشده')) . '</bdi></p>'
            . '<label>نام فارسی<input name="name_fa" required value="' . e($b['name_fa']) . '"></label><label>نام لاتین<input name="name_latin" dir="ltr" value="' . e($b['name_latin']) . '"></label>'
            . '<label>معرفی<textarea name="intro" rows="5">' . e((string)$b['intro']) . '</textarea></label><p>لوگو: ' . ($logo ? '<img class="thumb" alt="" src="' . e($logo) . '">' : '<em>ندارد؛ لوگوی ساختگی ساخته نمی‌شود</em>') . '</p>'
            . '<label>جایگزینی لوگو<input type="file" name="logo" accept="image/jpeg,image/png,image/webp"></label><button class="primary">ذخیره</button> <a href="/admin/brands">بازگشت</a></form>';
        $this->page('ویرایش برند: ' . $b['name_fa'], $h);
    }

    // ───────── استعلام‌ها ─────────
    private function inquiries(): void
    {
        $st = Http::get('status'); $q = trim(Http::get('q')); $w = ['1=1']; $par = [];
        if (isset(self::STATUS_FA[$st])) { $w[] = 'status = ?'; $par[] = $st; }
        if ($q !== '') { $w[] = '(name LIKE ? OR mobile LIKE ? OR product_title LIKE ?)'; $par = array_merge($par, ['%' . $q . '%', '%' . Text::latinDigits($q) . '%', '%' . $q . '%']); }
        $rows = DB::all('SELECT * FROM {p}leads WHERE ' . implode(' AND ', $w) . ' ORDER BY id DESC LIMIT 100', $par);
        $t = '<form class="filters" method="get"><input name="q" placeholder="نام، موبایل یا محصول" value="' . e($q) . '"><select name="status"><option value="">همه</option>';
        foreach (self::STATUS_FA as $k => $l) $t .= '<option value="' . $k . '"' . ($st === $k ? ' selected' : '') . '>' . $l . '</option>';
        $t .= '</select><button>فیلتر</button></form><table><thead><tr><th>زمان</th><th>نام</th><th>موبایل</th><th>محصول</th><th>برند</th><th>وضعیت</th></tr></thead><tbody>';
        foreach ($rows as $r) $t .= '<tr><td dir="ltr">' . e(self::local($r['created_at'])) . '</td><td><a href="/admin/inquiries/' . $r['id'] . '">' . e($r['name']) . '</a></td><td dir="ltr">' . e($r['mobile']) . '</td><td>' . e($r['product_title']) . '</td><td>' . e($r['brand_name']) . '</td><td>' . e(self::STATUS_FA[$r['status']] ?? $r['status']) . '</td></tr>';
        $this->page('استعلام‌ها', $t . '</tbody></table>' . ($rows ? '' : '<p>هنوز استعلامی ثبت نشده است.</p>'));
    }
    private static function local(string $utc): string
    {
        try { return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Asia/Tehran'))->format('Y-m-d H:i'); } catch (\Throwable) { return $utc; }
    }
    private function inquiryShow(int $id): void
    {
        $l = DB::one('SELECT * FROM {p}leads WHERE id = ?', [$id]);
        if (!$l) $this->page('پیدا نشد', '<p>استعلام وجود ندارد.</p>', 404);
        if (Http::method() === 'POST') {
            $this->csrf();
            $st = Http::post('status');
            if (isset(self::STATUS_FA[$st])) {
                DB::update('leads', ['status' => $st, 'notes' => trim(Http::post('notes')) ?: null, 'updated_at' => DB::now()], 'id = ?', [$id]);
                DB::insert('lead_events', ['lead_id' => $id, 'type' => 'status', 'detail' => 'وضعیت: ' . self::STATUS_FA[$st], 'user_id' => Auth::user()['id'], 'created_at' => DB::now()]);
                Auth::audit('lead.update', 'lead', (string)$id, 'وضعیت ← ' . $st);
            }
            $this->flash('ذخیره شد.'); Http::redirect('/admin/inquiries/' . $id);
        }
        $ev = DB::all('SELECT * FROM {p}lead_events WHERE lead_id = ? ORDER BY id', [$id]);
        $h = '<div class="box"><dl class="kv"><dt>نام</dt><dd>' . e($l['name']) . '</dd><dt>موبایل</dt><dd dir="ltr">' . e($l['mobile']) . '</dd><dt>محصول</dt><dd>' . e($l['product_title']) . ($l['product_id'] ? ' <a href="/admin/products/' . (int)$l['product_id'] . '">(پنل)</a>' : '') . '</dd><dt>برند</dt><dd>' . e($l['brand_name'] ?: '—') . '</dd>'
            . '<dt>صفحه مبدأ</dt><dd dir="ltr">' . e($l['source_url']) . '</dd><dt>زمان ثبت</dt><dd dir="ltr">' . e(self::local($l['created_at'])) . '</dd><dt>شناسه ثابت (CRM)</dt><dd dir="ltr">' . e($l['public_id']) . '</dd><dt>وضعیت CRM</dt><dd>' . e($l['crm_state']) . ' (ارسال خارجی غیرفعال)</dd></dl></div>'
            . '<form method="post" class="box narrow">' . $this->tok() . '<label>وضعیت پیگیری<select name="status">';
        foreach (self::STATUS_FA as $k => $lbl) $h .= '<option value="' . $k . '"' . ($l['status'] === $k ? ' selected' : '') . '>' . $lbl . '</option>';
        $h .= '</select></label><label>یادداشت<textarea name="notes" rows="3">' . e((string)$l['notes']) . '</textarea></label><button class="primary">ذخیره</button> <a href="/admin/inquiries">بازگشت</a></form><h2>تاریخچه</h2><ul>';
        foreach ($ev as $e1) $h .= '<li><bdi dir="ltr">' . e(self::local($e1['created_at'])) . '</bdi> — ' . e($e1['type']) . ': ' . e($e1['detail']) . '</li>';
        $this->page('استعلام #' . $id, $h . '</ul>');
    }

    // ───────── بلوک‌های خانه ─────────
    private function blocks(): void
    {
        $page = DB::one("SELECT * FROM {p}pages WHERE page_key = 'home'");
        if (Http::method() === 'POST') {
            $this->csrf();
            foreach ((array)($_POST['pos'] ?? []) as $bid => $pos) DB::update('page_blocks', ['position' => (int)$pos, 'enabled' => isset($_POST['enabled'][$bid]) ? 1 : 0], 'id = ? AND page_id = ?', [(int)$bid, $page['id']]);
            DB::update('pages', ['seo_title' => trim(Http::post('seo_title')) ?: null, 'seo_description' => trim(Http::post('seo_description')) ?: null, 'updated_at' => DB::now()], 'id = ?', [$page['id']]);
            Auth::audit('blocks.update', 'page', (string)$page['id']);
            $this->flash('ترتیب و وضعیت بلوک‌ها ذخیره شد.'); Http::redirect('/admin/blocks');
        }
        $rows = DB::all('SELECT * FROM {p}page_blocks WHERE page_id = ? ORDER BY position, id', [$page['id']]);
        $h = '<form method="post" class="box">' . $this->tok() . '<p>عدد کوچک‌تر بالاتر نمایش داده می‌شود. بلوک‌های «ثابت» از طرح تحویلی‌اند؛ فقط «ویترین محصولات» از دیتابیس خوانده می‌شود.</p><table><thead><tr><th>بلوک</th><th>نوع</th><th>ترتیب</th><th>نمایش</th></tr></thead><tbody>';
        foreach ($rows as $r) $h .= '<tr><td>' . e($r['label']) . ' <small dir="ltr">(' . e($r['block_key']) . ')</small></td><td>' . ($r['type'] === 'product_showcase' ? '<b>پویا (دیتابیس)</b>' : 'ثابت از طرح') . '</td><td><input type="number" name="pos[' . $r['id'] . ']" value="' . (int)$r['position'] . '" style="width:6rem"></td><td><input type="checkbox" name="enabled[' . $r['id'] . ']" value="1"' . ($r['enabled'] ? ' checked' : '') . '></td></tr>';
        $h .= '</tbody></table><label>عنوان سئوی خانه<input name="seo_title" value="' . e((string)$page['seo_title']) . '"></label><label>توضیح متای خانه<textarea name="seo_description" rows="2">' . e((string)$page['seo_description']) . '</textarea></label><button class="primary">ذخیره</button></form>';
        $this->page('بلوک‌های صفحه خانه', $h);
    }

    // ───────── تنظیمات ─────────
    private function settings(): void
    {
        $fields = ['site_name' => 'نام سایت', 'phone_tel' => 'شماره تماس (برای لینک tel، لاتین)', 'phone_display' => 'شماره تماس (نمایشی)', 'address' => 'نشانی', 'about' => 'متن معرفی فوتر',
            'metal_cta_label' => 'متن دکمه مشاوره صنعت فلز', 'metal_cta_tel' => 'شماره دکمه مشاوره فلز', 'inquiry_button' => 'متن دکمه استعلام', 'inquiry_ok_message' => 'پیام تأیید ثبت استعلام', 'base_url' => 'آدرس پایه سایت (اختیاری، مثل https://ario.co)'];
        if (Http::method() === 'POST') {
            $this->csrf();
            foreach ($fields as $k => $_) { $v = trim(Http::post($k)); if ($k === 'base_url' && $v !== '' && !preg_match('#^https?://[A-Za-z0-9.\-:]+$#', $v)) { continue; } Settings::set($k, $v); }
            Settings::set('robots_index', Http::post('robots_index') === '1' ? '1' : '0');
            Auth::audit('settings.update', 'settings');
            $this->flash('تنظیمات ذخیره شد.'); Http::redirect('/admin/settings');
        }
        $s = Settings::all();
        $h = '<form method="post" class="box narrow">' . $this->tok();
        foreach ($fields as $k => $l) $h .= '<label>' . e($l) . (in_array($k, ['about', 'inquiry_ok_message', 'address'], true) ? '<textarea name="' . $k . '" rows="3">' . e((string)$s[$k]) . '</textarea>' : '<input name="' . $k . '" value="' . e((string)$s[$k]) . '"' . (str_contains($k, 'tel') || $k === 'base_url' ? ' dir="ltr"' : '') . '>') . '</label>';
        $h .= '<label><input type="checkbox" name="robots_index" value="1"' . ($s['robots_index'] === '1' ? ' checked' : '') . '> اجازه ایندکس به موتورهای جست‌وجو (روی نسخه پیش‌نمایش خاموش بماند)</label><button class="primary">ذخیره</button></form>';
        $this->page('تنظیمات', $h);
    }

    // ───────── ورود داده ─────────
    private function import(string $sub): void
    {
        $dir = ARIO_STORAGE . '/imports';
        if (!is_dir($dir)) @mkdir($dir, 0750, true);
        if ($sub === 'run' && Http::method() === 'POST') {          // یک قطعه؛ مرورگر تا پایان تکرار می‌کند (ادامه‌پذیر)
            if (!Csrf::verifySession(Http::post('_csrf'))) Http::json(['ok' => false, 'message' => 'نشست منقضی شد'], 400);
            $run = (int)Http::post('run');
            $r = DB::one('SELECT * FROM {p}import_runs WHERE id = ?', [$run]);
            $file = $dir . '/run-' . $run . '.csv';
            if (!$r || !is_file($file)) Http::json(['ok' => false, 'message' => 'اجرا یا فایل پیدا نشد'], 404);
            $fp = fopen($dir . '/run-' . $run . '.lock', 'c'); if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) Http::json(['ok' => false, 'message' => 'این import در حال اجراست'], 409);
            try { $res = (new Importer())->runChunk($run, $file, 40); }
            catch (\Throwable $e) { DB::update('import_runs', ['state' => 'failed', 'summary' => mb_substr($e->getMessage(), 0, 500)], 'id = ?', [$run]); Http::json(['ok' => false, 'message' => $e->getMessage()], 500); }
            finally { flock($fp, LOCK_UN); fclose($fp); }
            $x = DB::one('SELECT cursor_pos, total_rows, state FROM {p}import_runs WHERE id = ?', [$run]);
            Http::json(['ok' => true, 'done' => $res['done'], 'cursor' => (int)$x['cursor_pos'], 'total' => (int)$x['total_rows'], 'counts' => $res['counts']]);
        }
        if (Http::method() === 'POST' && $sub === '') {
            $this->csrf();
            $kind = Http::post('kind', 'wc_products');
            if (in_array($kind, ['wp_page', 'wp_post', 'homepage_link'], true)) {       // دفتر ثبت URL: کوچک، یک‌مرحله‌ای، بدون ساخت محتوا
                $f = $_FILES['csv'] ?? null;
                if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || $f['size'] > 20 * 1048576) { $this->flash('فایل معتبر انتخاب نشد.'); Http::redirect('/admin/import'); }
                $res = $kind === 'homepage_link' ? Registry::importHomepageLinks($f['tmp_name']) : Registry::importWpCsv($f['tmp_name'], $kind);
                $run = Importer::startRun('registry:' . $kind, $f['name'], 'real', null, Auth::user()['id']);
                DB::update('import_runs', ['state' => 'done', 'summary' => json_encode($res, JSON_UNESCAPED_UNICODE), 'finished_at' => DB::now(), 'total_rows' => (int)($res['rows'] ?? 0), 'cursor_pos' => (int)($res['rows'] ?? 0)], 'id = ?', [$run]);
                Auth::audit('registry.import', 'import', (string)$run, $kind);
                $this->flash('دفتر URL به‌روز شد: ' . json_encode($res, JSON_UNESCAPED_UNICODE)); Http::redirect('/admin/import');
            }
            $f = $_FILES['csv'] ?? null; $mode = Http::post('mode') === 'real' ? 'real' : 'dry';
            if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || $f['size'] > 20 * 1048576) { $this->flash('فایل CSV معتبر انتخاب نشد (حداکثر ۲۰MB).'); Http::redirect('/admin/import'); }
            $only = preg_replace('/[^0-9,]/', '', Http::post('only_ids'));
            $run = Importer::startRun('wc_products', $f['name'], $mode, $only ?: null, Auth::user()['id']);
            move_uploaded_file($f['tmp_name'], $dir . '/run-' . $run . '.csv');
            Auth::audit('import.start', 'import', (string)$run, $mode);
            Http::redirect('/admin/import/' . $run);
        }
        if (ctype_digit($sub) && $sub !== '') {
            $r = DB::one('SELECT * FROM {p}import_runs WHERE id = ?', [(int)$sub]);
            if (!$r) $this->page('پیدا نشد', '<p>اجرا وجود ندارد.</p>', 404);
            $rows = DB::all("SELECT * FROM {p}import_rows WHERE run_id = ? AND action IN ('error','skipped_locked') ORDER BY id LIMIT 200", [$r['id']]);
            $cnt = DB::all('SELECT action, COUNT(*) c FROM {p}import_rows WHERE run_id = ? GROUP BY action', [$r['id']]);
            $h = '<div class="box"><p>حالت: <b>' . ($r['mode'] === 'dry' ? 'آزمایشی (dry-run) — چیزی نوشته نمی‌شود' : 'واقعی') . '</b> · فایل: <bdi dir="ltr">' . e($r['file_name']) . '</bdi> · وضعیت: <b id="run-state">' . e($r['state']) . '</b></p>'
                . '<progress id="run-bar" max="' . max(1, (int)$r['total_rows']) . '" value="' . (int)$r['cursor_pos'] . '"></progress> <span id="run-text"></span>'
                . ($r['state'] !== 'done' ? '<p><button class="primary" id="run-go" data-run="' . (int)$r['id'] . '" data-csrf="' . e(Csrf::session()) . '">' . ($r['cursor_pos'] > 0 ? 'ادامه' : 'شروع') . ' اجرا</button> <small>در صورت قطع اتصال، دوباره «ادامه» بزنید؛ از همان ردیف ادامه می‌یابد.</small></p>' : '')
                . '<table><thead><tr><th>نتیجه</th><th>تعداد</th></tr></thead><tbody>';
            foreach ($cnt as $c) $h .= '<tr><td>' . e($c['action']) . '</td><td>' . (int)$c['c'] . '</td></tr>';
            $h .= '</tbody></table></div>';
            if ($rows) { $h .= '<h2>خطاها و رکوردهای رد‌شده</h2><table><tbody>'; foreach ($rows as $x) $h .= '<tr><td dir="ltr">' . e($x['legacy_id']) . '</td><td>' . e($x['action']) . '</td><td>' . e($x['message']) . '</td></tr>'; $h .= '</tbody></table>'; }
            $this->page('اجرای import #' . $r['id'], $h);
        }
        $runs = DB::all('SELECT * FROM {p}import_runs ORDER BY id DESC LIMIT 15');
        $h = '<form method="post" enctype="multipart/form-data" class="box narrow">' . $this->tok() . '<p>خروجی CSV محصولات ووکامرس را بارگذاری کنید. فایل در پوشه خصوصی ذخیره می‌شود و هرگز در وب باز نمی‌شود. ورود مجدد همان رکورد، محصول تکراری نمی‌سازد؛ محصولی که در پنل ویرایش شده رونویسی نمی‌شود.</p>'
            . '<label>نوع ورودی<select name="kind"><option value="wc_products">محصولات ووکامرس (CSV) — ساخت/به‌روزرسانی محصول</option><option value="wp_page">دفتر URL: برگه‌ها (CSV) — فقط ثبت مسیر</option><option value="wp_post">دفتر URL: نوشته‌ها (CSV) — فقط ثبت مسیر</option><option value="homepage_link">دفتر URL: پیوندهای خانه (txt)</option></select></label><label>فایل<input type="file" name="csv" accept=".csv,.txt,text/csv,text/plain" required></label><label>فقط این شناسه‌ها (اختیاری، با کاما؛ مثل 41802)<input name="only_ids" dir="ltr" placeholder="41802"></label>'
            . '<label>حالت<select name="mode"><option value="dry">آزمایشی (dry-run)</option><option value="real">واقعی</option></select></label><button class="primary">آماده‌سازی اجرا</button></form><h2>اجراهای اخیر</h2><table><thead><tr><th>#</th><th>فایل</th><th>حالت</th><th>وضعیت</th><th>پیشرفت</th></tr></thead><tbody>';
        foreach ($runs as $r) $h .= '<tr><td><a href="/admin/import/' . $r['id'] . '">' . $r['id'] . '</a></td><td dir="ltr">' . e($r['file_name']) . '</td><td>' . e($r['mode']) . '</td><td>' . e($r['state']) . '</td><td>' . (int)$r['cursor_pos'] . '/' . (int)$r['total_rows'] . '</td></tr>';
        $this->page('ورود داده (import)', $h . '</tbody></table>');
    }

    // ───────── موارد برای بازبینی ─────────
    private function review(): void
    {
        if (Http::method() === 'POST') { $this->csrf(); DB::update('review_flags', ['resolved' => Http::post('resolve') === '1' ? 1 : 0], 'id = ?', [(int)Http::post('id')]); Auth::audit('review.update', 'flag', Http::post('id')); Http::redirect('/admin/review'); }
        $rows = DB::all('SELECT f.*, p.title, p.id pid FROM {p}review_flags f LEFT JOIN {p}products p ON f.entity_type = \'product\' AND p.legacy_id = f.entity_id ORDER BY f.resolved, f.code, f.id LIMIT 300');
        $t = '<table><thead><tr><th>نوع</th><th>موجودیت</th><th>توضیح</th><th>وضعیت</th></tr></thead><tbody>';
        foreach ($rows as $r) $t .= '<tr><td>' . e($r['code']) . '</td><td>' . ($r['pid'] ? '<a href="/admin/products/' . (int)$r['pid'] . '">' . e($r['title']) . '</a> <small dir="ltr">#' . e($r['entity_id']) . '</small>' : e($r['entity_type'] . ' #' . $r['entity_id'])) . '</td><td>' . e($r['detail']) . '</td><td><form method="post">' . $this->tok() . '<input type="hidden" name="id" value="' . $r['id'] . '"><input type="hidden" name="resolve" value="' . ($r['resolved'] ? 0 : 1) . '"><button class="ghost">' . ($r['resolved'] ? 'بازگشایی' : 'رفع‌شده') . '</button></form></td></tr>';
        $this->page('موارد برای بازبینی', $t . '</tbody></table>' . ($rows ? '' : '<p>موردی نیست.</p>'));
    }
}
