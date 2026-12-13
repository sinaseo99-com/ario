<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{Auth, Catalog, Csrf, DB, Http, Importer, Media, Registry, Sanitizer, Settings, Text, Units};

/** پنل مدیریت فارسی RTL. هر عملیات: ورود → مجوز نقش → CSRF → اعتبارسنجی → ثبت رویداد مدیریتی. */
class AdminController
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
            case '': case 'dashboard': $this->dashboard(); return;
            case 'products': $this->need('products'); ($seg[1] ?? '') === 'new' ? $this->productNew() : (isset($seg[1]) ? $this->productEdit((int)$seg[1]) : $this->products()); return;
            case 'brands': $this->need('brands'); isset($seg[1]) ? $this->brandEdit((int)$seg[1]) : $this->brands(); return;
            case 'inquiries': $this->need('inquiries'); isset($seg[1]) ? $this->inquiryShow((int)$seg[1]) : $this->inquiries(); return;
            case 'blocks': $this->need('blocks'); $this->blocks(); return;
            case 'settings': $this->need('settings'); $this->settings(); return;
            case 'import': $this->need('import'); $this->import($seg[1] ?? ''); return;
            case 'review': $this->need('products'); $this->review(); return;
            case 'feedback': (new AdminReviews())->route(); return;
            case 'prefs': if (Http::method() === 'POST') \Ario\AdminList::prefsPost(); Http::redirect('/admin'); return;
            case 'landings': case 'redirects': case 'backups': case 'media-import': case 'enrichment': case 'showcase': case 'catalog-docs': case 'menus': case 'migration':
                (new AdminExtra())->route($first, $seg); return;
            case 'design': (new AdminDesign())->route($seg); return;
            case 'forms': case 'users': case 'history': (new AdminSystem())->route($first, $seg); return;
            case 'search': case 'schema': case 'media': case 'media-pick': case 'articles': case 'topics': case 'authors': case 'categories':
                (new AdminContent())->route($first, $seg); return;
            case 'pages': $this->need('pages.edit'); (new AdminPages())->route($seg); return;
        }
        $this->page('۴۰۴', '<p>صفحه پنل پیدا نشد.</p>', 404);
    }

    // ───────── زیرساخت ─────────
    protected function need(string $perm): void
    {
        if (!Auth::can($perm)) $this->page('دسترسی ندارید', '<p>نقش شما اجازه این بخش را ندارد.</p>', 403);
    }
    protected function csrf(): void
    {
        if (!Csrf::verifySession(Http::post('_csrf'))) $this->page('نشست منقضی شد', '<p>صفحه را تازه کنید و دوباره تلاش کنید.</p>', 400);
    }
    /** فرم دوستونه: ستون اصلی (بخش‌ها) + کارت کناری و نوار ذخیره؛ نام فیلدها را فراخواننده تعیین می‌کند */
    protected function wsForm(string $main, string $sideTitle, string $sideBody, string $label, string $cancel, string $attrs = 'data-guard', string $id = ''): string
    {
        return '<form method="post" class="editor" ' . $attrs . ($id !== '' ? ' id="' . e($id) . '"' : '') . '>' . $this->tok() . '<div class="main-col">' . $main . '</div><aside class="panel side-card" aria-label="' . e($sideTitle) . '"><h2>' . e($sideTitle) . '</h2>' . $sideBody
            . '<div class="savebar"><button class="btn primary" type="submit">' . e($label) . '</button><a class="btn" href="' . e($cancel) . '">انصراف</a><span class="dirty-note" data-dirty hidden>تغییر ذخیره‌نشده دارید.</span></div></aside></form>';
    }
    protected function wsGroup(string $title, string $body, string $cls = 'fields', string $hint = ''): string
    {
        return '<section class="box"><h2 style="margin-top:0">' . e($title) . '</h2>' . ($hint !== '' ? '<p class="meta">' . $hint . '</p>' : '') . '<div class="' . $cls . '">' . $body . '</div></section>';
    }
    protected function tok(): string { return '<input type="hidden" name="_csrf" value="' . e(Csrf::session()) . '">'; }
    protected function flash(string $msg = ''): string
    {
        Auth::start();
        if ($msg !== '') { $_SESSION['flash'] = $msg; return ''; }
        $m = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);
        return $m ? '<p class="flash" role="status">' . e($m) . '</p>' : '';
    }
    protected function page(string $title, string $body, int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: text/html; charset=utf-8');
        echo \Ario\AdminUi::shell($title, $body, $this->flash(), $this->tok());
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
        $c = fn(string $sql, array $p = []) => Text::faDigits((string)(int)DB::val($sql, $p));
        $cards = [
            ['products', '/admin/products', $c("SELECT COUNT(*) FROM {p}products WHERE status='published' AND deleted_at IS NULL"), 'محصول منتشرشده'],
            ['articles', '/admin/articles', $c("SELECT COUNT(*) FROM {p}articles WHERE status='published'"), 'مقالهٔ منتشرشده'],
            ['pages.edit', '/admin/pages', $c("SELECT COUNT(*) FROM {p}pages WHERE template='page' AND status='published'"), 'برگهٔ منتشرشده'],
            ['inquiries.view', '/admin/inquiries?status=new', $c("SELECT COUNT(*) FROM {p}leads WHERE status='new'"), 'درخواست جدید'],
            ['comments', '/admin/feedback', $c("SELECT (SELECT COUNT(*) FROM {p}feedback WHERE status='hold') + (SELECT COUNT(*) FROM {p}comments WHERE status='hold')"), 'دیدگاه در انتظار تأیید'],
            ['products', '/admin/review', $c('SELECT COUNT(*) FROM {p}review_flags WHERE resolved = 0'), 'مورد برای بازبینی'],
            ['products', '/admin/products?status=draft', $c("SELECT COUNT(*) FROM {p}products WHERE status='draft' AND deleted_at IS NULL"), 'محصول پیش‌نویس'],
            ['articles', '/admin/articles?status=draft', $c("SELECT COUNT(*) FROM {p}articles WHERE status='draft'"), 'مقالهٔ پیش‌نویس'],
        ];
        $b = '<section class="hero"><h2>میز کار گروه صنعتی آریو</h2><p>از مشخصات یک دستگاه تا چیدمان صفحهٔ اصلی؛ همهٔ آمارها از دادهٔ زندهٔ همین سایت است.</p>'
            . (Auth::can('products') ? '<a href="/admin/products">محصولات</a>' : '') . (Auth::can('articles') ? '<a href="/admin/articles/new">نوشتن مقاله</a>' : '') . (Auth::can('design.page') ? '<a href="/admin/design">ویرایشگر سایت</a>' : '') . '</section><div class="cards4">';
        foreach ($cards as [$perm, $href, $n, $lbl]) if (Auth::can($perm)) $b .= '<a class="stat" href="' . $href . '"><b>' . $n . '</b><span>' . e($lbl) . '</span></a>';
        $b .= '</div>';
        if (Auth::can('inquiries.view')) {
            $leads = DB::all('SELECT id, name, product_title, status, created_at FROM {p}leads ORDER BY id DESC LIMIT 6');
            $b .= '<section class="panel"><div class="list-head"><h2>آخرین درخواست‌ها</h2><a class="btn ghost" href="/admin/inquiries">همهٔ درخواست‌ها</a></div>';
            if (!$leads) $b .= '<div class="empty"><p><b>هنوز درخواستی ثبت نشده است.</b></p></div>';
            else {
                $b .= '<div class="tablewrap"><table class="inventory"><thead><tr><th>نام</th><th>مورد</th><th>وضعیت</th><th>زمان ثبت (UTC)</th></tr></thead><tbody>';
                foreach ($leads as $l) $b .= '<tr><td class="idcell"><a class="record" href="/admin/inquiries/' . $l['id'] . '"><span class="record-initial" aria-hidden="true">' . e(mb_substr((string)$l['name'], 0, 1)) . '</span><span><b>' . e($l['name']) . '</b></span></a></td><td data-label="مورد">' . e(Text::truncate((string)$l['product_title'], 50)) . '</td><td data-label="وضعیت">' . \Ario\AdminUi::badge(self::STATUS_FA[$l['status']] ?? $l['status'], $l['status'] === 'new' ? 'warn' : 'mute') . '</td><td data-label="زمان ثبت"><bdi dir="ltr">' . e($l['created_at']) . '</bdi></td></tr>';
                $b .= '</tbody></table></div>';
            }
            $b .= '</section>';
        }
        if (Auth::can('settings')) {
            $files = glob(\Ario\Backup::dir() . '/*') ?: []; usort($files, fn($x, $y) => filemtime($y) <=> filemtime($x)); $lastB = $files[0] ?? null;
            $b .= '<p class="meta">آخرین بکاپ: ' . ($lastB ? '<b><bdi dir="ltr">' . e(date('Y-m-d H:i', filemtime($lastB))) . '</bdi></b> · ' . e(number_format(filesize($lastB) / 1048576, 1)) . ' مگابایت' : '<b>هنوز بکاپی گرفته نشده</b> — پیش از هر ارتقا بگیرید') . ' · <a href="/admin/backups">مدیریت بکاپ</a></p>';
        }
        $b .= '<p class="meta">نسخه ' . e(ARIO_VERSION) . ' · PHP ' . e(PHP_VERSION) . ' · ایندکس موتورهای جست‌وجو: <b>' . (Settings::get('robots_index') === '1' ? 'روشن' : 'خاموش (پیش‌نمایش)') . '</b></p>';
        $this->page('پیشخوان آریو', $b);
    }

    // ───────── محصولات ─────────
    private function products(): void { (new AdminLists())->listProducts(); }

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
                $this->saveCategories($id);
                if (ctype_digit(Http::post('main_media')) && Http::post('main_media') !== '' && DB::val('SELECT id FROM {p}media WHERE id = ?', [(int)Http::post('main_media')])) {
                    DB::exec("DELETE FROM {p}product_media WHERE product_id = ? AND role = 'main'", [$id]);
                    DB::exec("INSERT IGNORE INTO {p}product_media (product_id, media_id, role, position) VALUES (?,?,'main',0)", [$id, (int)Http::post('main_media')]);
                }
                $this->saveRich($id, $errors);
                foreach ((array)($_POST['remove_media'] ?? []) as $mid) DB::exec("DELETE FROM {p}product_media WHERE product_id = ? AND media_id = ? AND role = 'gallery'", [$id, (int)$mid]);
                Auth::audit('product.update', 'product', (string)$id, 'ویرایش دستی؛ import بعدی رونویسی نمی‌کند');
                \Ario\Cache::bump(); \Ario\Search::reindex();
                if (!$errors) { $this->flash('ذخیره شد. این محصول اکنون «ویرایش دستی» است و import مجدد آن را رونویسی نمی‌کند.'); Http::redirect('/admin/products/' . $id); }
            }
            $p = array_merge($p, $in['row'] ?? []);
        }
        $this->page('ویرایش محصول', $this->productForm($p, $errors));
    }

    /** @return array{row:array,attrs:list<array>} */

    private function saveCategories(int $id): void
    {
        if (!isset($_POST['cats']) && Http::post('primary_cat') === '') { if (!isset($_POST['cats_present'])) { /* فرم بدون بخش دسته */ } }
        $ids = array_values(array_unique(array_map('intval', (array)($_POST['cats'] ?? []))));
        $ids = array_values(array_filter($ids, fn($c) => DB::val('SELECT id FROM {p}categories WHERE id = ? AND public_path IS NOT NULL', [$c])));
        $prim = (int)Http::post('primary_cat'); if (!in_array($prim, $ids, true)) $prim = $ids[0] ?? 0;
        DB::exec('DELETE FROM {p}product_category WHERE product_id = ?', [$id]);
        foreach ($ids as $c) DB::exec('INSERT INTO {p}product_category (product_id, category_id, is_primary) VALUES (?,?,?)', [$id, $c, $c === $prim ? 1 : 0]);
    }

    private function productNew(): void
    {
        $this->need('products');
        $err = '';
        if (Http::method() === 'POST') {
            $this->csrf();
            $title = trim(Http::post('title')); $cat = (int)Http::post('category'); $brand = (int)Http::post('brand_id');
            $c = $cat ? DB::one('SELECT * FROM {p}categories WHERE id = ? AND public_path IS NOT NULL', [$cat]) : null;
            $slug = \Ario\Pathing::slugify(Http::post('slug') !== '' ? Http::post('slug') : (trim(Http::post('model')) !== '' ? $title . '-' . Http::post('model') : $title));
            $dir = $c ? preg_replace('#^category/#', '', (string)$c['public_path']) : 'woodmain';
            $path = $dir . '/' . $slug;
            if (mb_strlen($title) < 2) $err = 'عنوان محصول را بنویسید.';
            elseif ($cat && !$c) $err = 'دسته نامعتبر است.';
            elseif (($m = \Ario\Pathing::check($path)) !== null) $err = $m;
            if ($err === '') {
                $id = 0;
                DB::tx(function () use (&$id, $title, $brand, $c, $path) {
                    $id = DB::insert('products', ['legacy_id' => (int)DB::val('SELECT COALESCE(MAX(legacy_id),900000)+1 FROM {p}products WHERE legacy_id >= 900000'), 'locale' => 'fa', 'title' => mb_substr($title, 0, 300), 'model' => mb_substr(trim(Http::post('model')), 0, 160), 'kind' => 'simple', 'industry' => Http::post('industry') === 'metal' ? 'metal' : 'wood',
                        'brand_id' => $brand && DB::val('SELECT id FROM {p}brands WHERE id = ?', [$brand]) ? $brand : null, 'status' => 'draft', 'catalog_visibility' => 'visible', 'admin_locked' => 1, 'created_at' => DB::now(), 'updated_at' => DB::now()]);
                    DB::insert('permalinks', ['path_hash' => Text::pathHash($path), 'path_key' => Text::pathKey($path), 'path_raw' => $path, 'target_type' => 'product', 'target_id' => $id, 'is_canonical' => 1, 'created_at' => DB::now()]);
                    if ($c) DB::exec('INSERT INTO {p}product_category (product_id, category_id, is_primary) VALUES (?,?,1)', [$id, $c['id']]);
                });
                Auth::audit('product.create', 'product', (string)$id); \Ario\Cache::bump(); \Ario\Search::reindex();
                $this->flash('محصول به‌صورت پیش‌نویس ساخته شد؛ مشخصات، عکس و دسته را کامل کنید و منتشر کنید.'); Http::redirect('/admin/products/' . $id);
            }
        }
        $brands = implode('', array_map(fn($b) => '<option value="' . $b['id'] . '">' . e($b['name_fa']) . '</option>', DB::all("SELECT id, name_fa FROM {p}brands WHERE kind = 'brand' ORDER BY name_fa")));
        $cats = implode('', array_map(fn($c) => '<option value="' . $c['id'] . '">' . e(\Ario\Plp::familyLabel($c)) . '</option>', DB::all('SELECT * FROM {p}categories WHERE public_path IS NOT NULL ORDER BY id')));
        $main = $this->wsGroup('مشخصات اصلی', '<label class="wide">عنوان محصول<input name="title" required maxlength="300" value="' . e(Http::post('title')) . '"></label><label>مدل (اختیاری)<input name="model" dir="ltr" value="' . e(Http::post('model')) . '"></label><label>نامک (خالی = از عنوان و مدل)<input name="slug" dir="ltr" value="' . e(Http::post('slug')) . '"></label>')
            . $this->wsGroup('طبقه‌بندی', '<label>برند<select name="brand_id"><option value="">— بدون برند —</option>' . $brands . '</select></label><label>دسته (نشانی محصول از دسته ساخته می‌شود)<select name="category"><option value="">— فعلاً بدون دسته —</option>' . $cats . '</select></label><label>صنعت<select name="industry"><option value="wood">چوب</option><option value="metal">فلز</option></select></label>');
        $h = ($err ? '<p class="flash err" role="alert">' . e($err) . '</p>' : '') . $this->wsForm($main, 'ساخت پیش‌نویس', '<p class="meta">محصول ابتدا پیش‌نویس ساخته می‌شود و برای بازدیدکننده دیده نمی‌شود. پس از ساخت، ویرایشگر کامل با تب‌های اطلاعات، تصاویر، مشخصات، اسناد، پرسش‌ها و سئو باز می‌شود.</p>', 'ساخت پیش‌نویس', '/admin/products?back=1', '');
        $this->page('محصول تازه', $h);
    }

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
        $rich = $this->richParts($id);
        $h = '';
        foreach ($errors as $er) $h .= '<p class="flash err" role="alert">' . e($er) . '</p>';
        if ($id) $h .= \Ario\AdminUi::scope('record', 'ذخیره، فقط همین محصول را در سایت تغییر می‌دهد.', array_values(array_filter([Auth::can('design.page') ? ['بنر و بخش‌های اختصاصی این محصول', '/admin/design/rec/product:' . $id . '?tab=banner'] : null, ['JSON-LD (همان خروجی عمومی)', '/admin/schema/product/' . $id, true]])));
        $tabs = ['identity' => 'شناسنامه', 'content' => 'محتوا', 'specs' => 'مشخصات', 'cats' => 'دسته‌بندی', 'media' => 'رسانه و اسناد', 'faq' => 'پرسش‌ها و روابط', 'seo' => 'سئو', 'showcase' => 'ویترین'];
        $h .= '<form method="post" enctype="multipart/form-data" class="editor" data-guard>' . $this->tok() . '<div class="panel flush"><div class="workspace-tabs" role="tablist" aria-label="بخش‌های محصول" data-tabs>';
        foreach ($tabs as $k => $l) $h .= '<button type="button" role="tab" id="tab-' . $k . '" data-tab="' . $k . '" aria-controls="pane-' . $k . '" aria-selected="false">' . e($l) . '</button>';
        $h .= '</div>';
        $pane = fn(string $k, string $inner) => '<section class="tabpane" role="tabpanel" id="pane-' . $k . '" data-pane="' . $k . '" aria-labelledby="tab-' . $k . '" hidden>' . $inner . '</section>';
        // شناسنامه
        $i = '<p class="meta">شناسهٔ قدیمی: <bdi dir="ltr">' . (int)$p['legacy_id'] . '</bdi> · مسیر ثابت (مستقل از عنوان): <bdi dir="ltr">' . e((string)$url) . '</bdi></p>';
        $i .= '<div class="fields"><label>عنوان<input name="title" required maxlength="300" value="' . e($p['title']) . '"></label><label>مدل<input name="model" dir="ltr" value="' . e($p['model']) . '"></label>';
        $i .= '<label>برند (اختیاری)<select name="brand_id"><option value="">— بدون برند —</option>';
        foreach ($brands as $b) $i .= '<option value="' . $b['id'] . '"' . $o($b['id'], $p['brand_id']) . '>' . e($b['name_fa']) . '</option>';
        $i .= '</select></label><label>SKU<input name="sku" dir="ltr" value="' . e((string)$p['sku']) . '"></label></div>';
        $i .= '<label>خلاصه (زیر عنوان)<textarea name="summary" rows="3">' . e((string)$p['summary']) . '</textarea></label>';
        $h .= $pane('identity', $i);
        // محتوا (ویرایشگر بصری؛ کد HTML فقط با انتخاب کاربر)
        $h .= $pane('content', '<label for="body-wys">متن معرفی و امکانات (هنگام ذخیره پاک‌سازی می‌شود)</label>' . AdminContent::wys('body_html', (string)$p['body_html'], 'متن معرفی و امکانات محصول'));
        // مشخصات: ردیف‌ها با نام، مقدار، برچسب، شاخص، نمایش و حذف
        $s = '<fieldset><legend>مشخصات فنی</legend><p class="meta">اگر مقدار عددی + واحد باشد، برای فیلتر عددی هم تحلیل می‌شود؛ مقدار خام همیشه همان‌طور که نوشتید نمایش داده می‌شود. ردیف خالی ذخیره نمی‌شود.</p><table class="attrs" aria-label="مشخصات فنی"><thead><tr><th>نام ویژگی</th><th>مقدار</th><th>برچسب شاخص</th><th>شاخص بالای صفحه</th><th>نمایش</th><th>عملیات</th></tr></thead><tbody id="attr-rows">';
        $rows = $attrs ?: [];
        $rows[] = ['name' => '', 'raw_value' => '', 'short_label' => '', 'is_highlight' => 0, 'is_visible' => 1];
        foreach ($rows as $k => $a) $s .= '<tr><td data-label="نام ویژگی"><input name="attr_name[' . $k . ']" value="' . e($a['name']) . '" aria-label="نام ویژگی"></td><td data-label="مقدار"><input name="attr_value[' . $k . ']" value="' . e($a['raw_value']) . '" aria-label="مقدار"></td><td data-label="برچسب شاخص"><input name="attr_label[' . $k . ']" value="' . e((string)$a['short_label']) . '" aria-label="برچسب شاخص"></td><td data-label="شاخص"><input type="checkbox" name="attr_highlight[' . $k . ']" value="1"' . ($a['is_highlight'] ? ' checked' : '') . ' aria-label="شاخص بالای صفحه"></td><td data-label="نمایش"><input type="checkbox" name="attr_visible[' . $k . ']" value="1"' . ($a['is_visible'] ? ' checked' : '') . ' aria-label="نمایش در صفحه"></td><td data-label="عملیات"><button type="button" class="icon-btn" data-clear-row aria-label="حذف این ردیف" title="حذف ردیف">✕</button></td></tr>';
        $s .= '</tbody></table><p><button type="button" id="add-attr" class="btn ghost">+ ردیف جدید</button> <small data-attr-note role="status"></small></p></fieldset>';
        $h .= $pane('specs', $s);
        // دسته‌بندی: جست‌وجو، برچسب انتخاب‌شده‌ها، یک دستهٔ اصلی در همان ردیف
        $mine = array_column(DB::all('SELECT category_id, is_primary FROM {p}product_category WHERE product_id = ?', [$id]), 'is_primary', 'category_id');
        $c = '<fieldset><legend>دسته‌بندی (محصول در فهرست همین دسته‌ها دیده می‌شود)</legend><div class="cat-box" data-catbox><div class="cat-tools"><input type="search" placeholder="جست‌وجوی دسته…" aria-label="جست‌وجوی دسته" autocomplete="off"></div><div class="cat-scroll">';
        foreach (DB::all('SELECT * FROM {p}categories WHERE public_path IS NOT NULL ORDER BY id') as $cat) {
            $lab = \Ario\Plp::familyLabel($cat);
            $c .= '<div class="cat-row" data-title="' . e($lab) . '"><label><input type="checkbox" name="cats[]" value="' . $cat['id'] . '"' . (isset($mine[$cat['id']]) ? ' checked' : '') . '> ' . e($lab) . '</label><label class="prim"><input type="radio" name="primary_cat" value="' . $cat['id'] . '"' . (!empty($mine[$cat['id']]) ? ' checked' : '') . '> دستهٔ اصلی</label></div>';
        }
        $c .= '</div></div><div class="chips" aria-live="polite"></div></fieldset>';
        $h .= $pane('cats', $c);
        // رسانه و اسناد
        $m = (new AdminContent())->mediaField('main_media', null, 'تصویر اصلی از کتابخانهٔ رسانه (جایگزین تصویر فعلی می‌شود)');
        $m .= '<fieldset><legend>تصاویر</legend><div class="media-editor">' . ($main ? '<img alt="تصویر اصلی فعلی" src="' . e((string)Catalog::mediaUrl($main)) . '">' : '<em>تصویر اصلی ندارد' . ($main === null && DB::val("SELECT COUNT(*) FROM {p}product_media pm JOIN {p}media m ON m.id=pm.media_id WHERE pm.product_id=? AND pm.role='main' AND m.path IS NULL", [$id]) ? ' (فایل هنوز از سایت قدیم دانلود نشده)' : '') . '</em>') . '<label>جایگزینی تصویر اصلی (JPG/PNG/WebP تا ۶MB)<input type="file" name="image_main" accept="image/jpeg,image/png,image/webp"></label></div>';
        $m .= '<div class="upload"><label>افزودن به گالری<input type="file" name="image_gallery[]" accept="image/jpeg,image/png,image/webp" multiple></label></div>';
        if ($gallery) { $m .= '<div class="thumbs">'; foreach ($gallery as $g) $m .= '<label><img class="thumb" alt="" src="' . e((string)Catalog::mediaUrl($g)) . '"><input type="checkbox" name="remove_media[]" value="' . $g['id'] . '"> حذف</label>'; $m .= '</div>'; }
        $m .= '<label>لینک ویدئو (آپارات؛ اختیاری)<input name="video_url" dir="ltr" placeholder="https://www.aparat.com/v/xxxxx" value="' . e((string)$p['video_url']) . '"></label></fieldset>' . $rich['docs'];
        $h .= $pane('media', $m);
        $h .= $pane('faq', $rich['faq'] . $rich['rel'] . $rich['blocks']);
        $h .= $pane('seo', '<div class="fields"><label>عنوان سئو (اختیاری)<input name="seo_title" value="' . e((string)$p['seo_title']) . '"></label><label>توضیح متا (اختیاری)<input name="seo_description" value="' . e((string)$p['seo_description']) . '"></label></div><p class="meta">خالی‌گذاشتن، عنوان و خلاصهٔ محصول را به‌کار می‌برد.</p>');
        $sc = '<div class="fields"><label class="chk"><input type="checkbox" name="home_showcase" value="1"' . ($p['home_showcase'] ? ' checked' : '') . '> نمایش در ویترین خانه</label><label>ترتیب در ویترین<input type="number" name="home_order" value="' . (int)$p['home_order'] . '"></label><label>گروه فیلتر ویترین<select name="home_family"><option value="">—</option>';
        foreach (['edge' => 'لبه‌چسبانی', 'cut' => 'برش و دورکن', 'cnc' => 'سی‌ان‌سی', 'other' => 'سایر'] as $k => $l) $sc .= '<option value="' . $k . '"' . $o($k, $p['home_family']) . '>' . $l . '</option>';
        $h .= $pane('showcase', $sc . '</select></label></div>');
        $h .= '<div class="savebar"><button class="btn primary" type="submit">ذخیره</button><a class="btn" href="/admin/products?back=1">انصراف و بازگشت به فهرست</a><span class="dirty-note" data-dirty hidden>تغییر ذخیره‌نشده دارید.</span></div></div>';
        // کارت جانبی: وضعیت انتشار، تصویر اصلی، پیوندها
        $h .= '<aside class="panel side-card" aria-label="وضعیت و تصویر"><h2>وضعیت انتشار</h2><div class="product-summary">' . ($main ? '<img alt="" src="' . e((string)Catalog::mediaUrl($main)) . '">' : '<span class="meta">بدون تصویر اصلی</span>') . '</div>';
        $h .= '<label>وضعیت انتشار<select name="status"><option value="draft"' . $o('draft', $p['status']) . '>پیش‌نویس</option><option value="published"' . $o('published', $p['status']) . '>منتشرشده</option></select></label>';
        $h .= '<label>نمایش در کاتالوگ<select name="catalog_visibility"><option value="visible"' . $o('visible', $p['catalog_visibility']) . '>قابل مشاهده</option><option value="hidden"' . $o('hidden', $p['catalog_visibility']) . '>مخفی (فقط با لینک مستقیم)</option></select></label>';
        $h .= '<button class="btn primary" type="submit">ذخیره</button>' . ($url ? '<a class="btn" target="_blank" rel="noopener" href="' . e($url) . ($p['status'] === 'draft' ? '?preview=1' : '') . '">مشاهده' . ($p['status'] === 'draft' ? ' (پیش‌نمایش خصوصی)' : '') . ' ↗</a>' : '') . '</aside></form>';
        return $h;
    }

    // ───────── برندها ─────────
    private function brands(): void { (new AdminLists())->listBrands(); }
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
                if (!$err) { DB::update('brands', $data, 'id = ?', [$id]); Auth::audit('brand.update', 'brand', (string)$id); \Ario\Cache::bump(); \Ario\Search::reindex(); $this->flash('ذخیره شد.'); Http::redirect('/admin/brands/' . $id); }
            }
        }
        $logo = Catalog::brand($id)['logo_url'] ?? null;
        $h = ''; foreach ($err as $e1) $h .= '<p class="flash err">' . e($e1) . '</p>';
        $n = (int)DB::val('SELECT COUNT(*) FROM {p}products WHERE brand_id = ? AND deleted_at IS NULL', [$id]);
        $h .= \Ario\AdminUi::scope('template', 'نام و لوگوی برند در فهرست برندها، صفحهٔ برند و کارت محصولاتِ این برند دیده می‌شود.');
        $h .= '<form method="post" enctype="multipart/form-data" class="editor" data-guard>' . $this->tok() . '<div class="panel flush"><div class="tabpane" style="padding:24px"><p class="meta">اسلاگ: <bdi dir="ltr">' . e($b['slug']) . '</bdi> · filter_brand قدیم: <bdi dir="ltr">' . e((string)($b['filter_value'] ?? 'تأییدنشده')) . '</bdi></p>'
            . '<div class="fields"><label>نام فارسی<input name="name_fa" required value="' . e($b['name_fa']) . '"></label><label>نام لاتین<input name="name_latin" dir="ltr" value="' . e($b['name_latin']) . '"></label></div>'
            . '<label>معرفی<textarea name="intro" rows="6">' . e((string)$b['intro']) . '</textarea></label></div>'
            . '<div class="savebar"><button class="btn primary">ذخیره</button><a class="btn" href="/admin/brands?back=1">انصراف و بازگشت به فهرست</a><span class="dirty-note" data-dirty hidden>تغییر ذخیره‌نشده دارید.</span></div></div>'
            . '<aside class="panel side-card" aria-label="لوگو"><h2>لوگو</h2><div class="product-summary">' . ($logo ? '<img alt="لوگوی فعلی" src="' . e($logo) . '">' : '<span class="meta">ندارد؛ لوگوی ساختگی ساخته نمی‌شود</span>') . '</div>'
            . '<div class="upload"><label>جایگزینی لوگو<input type="file" name="logo" accept="image/jpeg,image/png,image/webp"></label></div>'
            . '<p class="meta">' . Text::faDigits((string)$n) . ' محصول با این برند · <a href="/admin/products?brand=' . $id . '">نمایش در فهرست محصولات</a></p></aside></form>';
        $this->page('ویرایش برند: ' . $b['name_fa'], $h);
    }

    // ───────── استعلام‌ها ─────────
    public const TYPE_FA = ['product' => 'استعلام محصول', 'service' => 'خدمات', 'consult' => 'مشاوره', 'agency' => 'عاملیت فروش'];
    private function inquiries(): void
    {
        $c = [
            'key' => 'inquiries', 'url' => '/admin/inquiries', 'noun' => 'درخواست', 'title' => 'صندوق درخواست‌ها', 'placeholder' => 'نام، موبایل یا محصول',
            'from' => '{p}leads l', 'select' => 'l.*', 'where' => ['1=1'], 'search' => ['l.name', 'l.mobile', 'l.product_title'], 'tiebreak' => 'l.id', 'sort' => ['time', 'desc'], 'identity' => 'name',
            'filters' => [
                'status' => ['وضعیت', self::STATUS_FA, 'l.status = ?'], 'industry' => ['صنعت', ['wood' => 'چوب', 'metal' => 'فلز'], 'l.industry = ?'], 'type' => ['نوع فرم', self::TYPE_FA, 'l.form_type = ?'],
            ],
            'columns' => [
                'name' => ['label' => 'درخواست‌کننده', 'sort' => 'l.name', 'cell' => fn($r) => \Ario\AdminUi::identity((string)$r['name'], '/admin/inquiries/' . $r['id'], (string)$r['mobile'])],
                'product' => ['label' => 'مورد', 'sort' => 'l.product_title', 'default' => true, 'cell' => fn($r) => e((string)$r['product_title']) . ($r['subtype'] !== '' ? ' <small>(' . e((string)$r['subtype']) . ')</small>' : '')],
                'brand' => ['label' => 'برند', 'default' => true, 'cell' => fn($r) => e((string)$r['brand_name'])],
                'industry' => ['label' => 'صنعت', 'sort' => 'l.industry', 'default' => true, 'cell' => fn($r) => $r['industry'] === 'metal' ? 'فلز' : 'چوب'],
                'type' => ['label' => 'نوع فرم', 'sort' => 'l.form_type', 'default' => true, 'cell' => fn($r) => e(self::TYPE_FA[$r['form_type']] ?? $r['form_type'])],
                'status' => ['label' => 'وضعیت', 'sort' => 'l.status', 'default' => true, 'cell' => fn($r) => \Ario\AdminUi::badge(self::STATUS_FA[$r['status']] ?? $r['status'], ['new' => 'warn', 'contacted' => '', 'closed' => 'ok', 'spam' => 'no'][$r['status']] ?? '')],
                'time' => ['label' => 'زمان ثبت', 'sort' => 'l.id', 'default' => true, 'cell' => fn($r) => '<bdi dir="ltr">' . e(self::local($r['created_at'])) . '</bdi>'],
            ],
            'menu' => fn($r) => [['جزئیات و پیگیری', '/admin/inquiries/' . $r['id']]],
            'empty' => 'هنوز درخواستی ثبت نشده است.',
        ];
        $this->page('صندوق درخواست‌ها', \Ario\AdminList::render($c));
    }
    private static function extraRows(string $json): string
    {
        $d = json_decode($json, true); if (!is_array($d)) return '';
        $lbl = ['company' => 'نام مجموعه', 'city' => 'شهر', 'field' => 'حوزه فعالیت', 'website' => 'وب‌سایت'];
        $o = ''; foreach ($d as $k => $v) {
            if ($k === 'custom' && is_array($v)) { foreach ($v as $c) if (!empty($c['label'])) $o .= '<dt>' . e((string)$c['label']) . '</dt><dd>' . e((string)($c['value'] ?? '')) . '</dd>'; continue; }
            if (is_scalar($v) && $v !== '') $o .= '<dt>' . e($lbl[$k] ?? $k) . '</dt><dd>' . e((string)$v) . '</dd>';
        }
        return $o;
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
            if (Http::post('note_add') !== '' && trim(Http::post('note_add')) !== '') {
                DB::insert('lead_events', ['lead_id' => $id, 'type' => 'note', 'detail' => mb_substr(trim(Http::post('note_add')), 0, 500), 'user_id' => Auth::user()['id'], 'created_at' => DB::now()]);
                Auth::audit('lead.note', 'lead', (string)$id);
            }
            if (Auth::can('inquiries.assign') && Http::post('assigned_to') !== (string)($l['assigned_to'] ?? '')) {
                $to = ctype_digit(Http::post('assigned_to')) ? (int)Http::post('assigned_to') : null;
                if ($to === null || DB::val("SELECT id FROM {p}users WHERE id = ? AND active = 1 AND role IN ('sales','admin')", [$to])) {
                    DB::update('leads', ['assigned_to' => $to, 'updated_at' => DB::now()], 'id = ?', [$id]);
                    DB::insert('lead_events', ['lead_id' => $id, 'type' => 'assign', 'detail' => 'ارجاع به: ' . ($to ? (string)DB::val('SELECT COALESCE(NULLIF(display_name,\'\'), username) FROM {p}users WHERE id = ?', [$to]) : 'بدون مسئول'), 'user_id' => Auth::user()['id'], 'created_at' => DB::now()]);
                    Auth::audit('lead.assign', 'lead', (string)$id);
                }
            }
            if (isset(self::STATUS_FA[$st])) {
                DB::update('leads', ['status' => $st, 'notes' => trim(Http::post('notes')) ?: null, 'updated_at' => DB::now()], 'id = ?', [$id]);
                DB::insert('lead_events', ['lead_id' => $id, 'type' => 'status', 'detail' => 'وضعیت: ' . self::STATUS_FA[$st], 'user_id' => Auth::user()['id'], 'created_at' => DB::now()]);
                Auth::audit('lead.update', 'lead', (string)$id, 'وضعیت ← ' . $st);
            }
            $this->flash('ذخیره شد.'); Http::redirect('/admin/inquiries/' . $id);
        }
        $ev = DB::all('SELECT * FROM {p}lead_events WHERE lead_id = ? ORDER BY id', [$id]);
        $h = '<div class="editor"><div class="box"><h2 style="margin-top:0">مشخصات درخواست</h2><dl class="kv"><dt>نام</dt><dd>' . e($l['name']) . '</dd><dt>موبایل</dt><dd dir="ltr">' . e($l['mobile']) . '</dd><dt>محصول</dt><dd>' . e($l['product_title']) . ($l['product_id'] ? ' <a href="/admin/products/' . (int)$l['product_id'] . '">(پنل)</a>' : '') . '</dd><dt>برند</dt><dd>' . e($l['brand_name'] ?: '—') . '</dd><dt>نوع فرم</dt><dd>' . e(self::TYPE_FA[$l['form_type']] ?? $l['form_type']) . ($l['subtype'] !== '' ? ' — ' . e($l['subtype']) : '') . '</dd><dt>نسخه/پیکربندی/توضیح</dt><dd>' . e((string)($l['config_note'] ?: '—')) . '</dd>' . self::extraRows((string)$l['extra'])
            . '<dt>صفحه مبدأ</dt><dd dir="ltr">' . e($l['source_url']) . '</dd><dt>زمان ثبت</dt><dd dir="ltr">' . e(self::local($l['created_at'])) . '</dd><dt>شناسه ثابت (CRM)</dt><dd dir="ltr">' . e($l['public_id']) . '</dd><dt>وضعیت CRM</dt><dd>' . e($l['crm_state']) . ' (ارسال خارجی غیرفعال)</dd></dl></div>'
            . '<form method="post" class="panel side-card" data-guard><h2>پیگیری</h2>' . $this->tok() . '<label>وضعیت پیگیری<select name="status">';
        foreach (self::STATUS_FA as $k => $lbl) $h .= '<option value="' . $k . '"' . ($l['status'] === $k ? ' selected' : '') . '>' . $lbl . '</option>';
        $h .= '</select></label><label>مسئول پیگیری<select name="assigned_to"><option value="">— بدون مسئول —</option>' . implode('', array_map(fn($u) => '<option value="' . $u['id'] . '"' . ((int)$l['assigned_to'] === (int)$u['id'] ? ' selected' : '') . '>' . e($u['display_name'] ?: $u['username']) . '</option>', DB::all("SELECT id, username, display_name FROM {p}users WHERE active = 1 AND role IN ('sales','admin') ORDER BY username"))) . '</select></label><label>یادداشت ثابت<textarea name="notes" rows="2">' . e((string)$l['notes']) . '</textarea></label><label>افزودن یادداشت داخلی (در تاریخچه می‌ماند)<input name="note_add" maxlength="500"></label><button class="btn primary">ذخیره</button> <a class="btn" href="/admin/inquiries?back=1">بازگشت به فهرست</a></form></div><section class="box"><h2 style="margin-top:0">تاریخچهٔ پیگیری</h2><ul>';
        foreach ($ev as $e1) $h .= '<li><bdi dir="ltr">' . e(self::local($e1['created_at'])) . '</bdi> — ' . e($e1['type']) . ': ' . e($e1['detail']) . '</li>';
        $this->page('استعلام #' . $id, $h . '</ul></section>');
    }

    // ───────── بلوک‌های خانه ─────────
    private function blocks(): void
    {
        $page = DB::one("SELECT * FROM {p}pages WHERE page_key = 'home'");
        if (Http::method() === 'POST') {
            $this->csrf();
            foreach ((array)($_POST['pos'] ?? []) as $bid => $pos) DB::update('page_blocks', ['position' => (int)$pos, 'enabled' => isset($_POST['enabled'][$bid]) ? 1 : 0], 'id = ? AND page_id = ?', [(int)$bid, $page['id']]);
            DB::update('pages', ['seo_title' => trim(Http::post('seo_title')) ?: null, 'seo_description' => trim(Http::post('seo_description')) ?: null, 'updated_at' => DB::now()], 'id = ?', [$page['id']]);
            Auth::audit('blocks.update', 'page', (string)$page['id']); \Ario\Cache::bump();
            $this->flash('ترتیب و وضعیت بلوک‌ها ذخیره شد.'); Http::redirect('/admin/blocks');
        }
        $rows = DB::all('SELECT * FROM {p}page_blocks WHERE page_id = ? ORDER BY position, id', [$page['id']]);
        $t = '<section class="panel desk-list"><div class="list-heading"><h2>بلوک‌های صفحهٔ اصلی</h2><span class="count">' . Text::faDigits((string)count($rows)) . ' بلوک</span></div><p class="meta" style="padding:0 16px">عدد کوچک‌تر بالاتر نمایش داده می‌شود. بلوک‌های «ثابت» از طرح تحویلی‌اند؛ فقط «ویترین محصولات» از دیتابیس خوانده می‌شود.</p><div class="tablewrap"><table class="inventory"><thead><tr><th>بلوک</th><th>نوع</th><th>ترتیب</th><th>نمایش</th></tr></thead><tbody>';
        foreach ($rows as $r) $t .= '<tr><td class="idcell"><span class="record"><span class="record-initial" aria-hidden="true">' . e(mb_substr((string)$r['label'], 0, 1)) . '</span><span><b>' . e($r['label']) . '</b><small><bdi dir="ltr">' . e($r['block_key']) . '</bdi></small></span></span></td><td data-label="نوع">' . ($r['type'] === 'product_showcase' ? \Ario\AdminUi::badge('پویا (دیتابیس)', 'ok') : \Ario\AdminUi::badge('ثابت از طرح', 'mute')) . '</td><td data-label="ترتیب"><input type="number" name="pos[' . $r['id'] . ']" aria-label="ترتیب ' . e($r['label']) . '" value="' . (int)$r['position'] . '" style="width:6rem"></td><td data-label="نمایش"><label class="chk"><input type="checkbox" name="enabled[' . $r['id'] . ']" value="1"' . ($r['enabled'] ? ' checked' : '') . '> نمایش داده شود</label></td></tr>';
        $t .= '</tbody></table></div></section>';
        $main = $t . $this->wsGroup('سئوی صفحهٔ اصلی', '<label>عنوان سئوی خانه<input name="seo_title" value="' . e((string)$page['seo_title']) . '"></label><label>توضیح متای خانه<textarea name="seo_description" rows="2">' . e((string)$page['seo_description']) . '</textarea></label>', 'fields');
        $h = $this->wsForm($main, 'ذخیرهٔ ترتیب', '<p class="meta">ترتیب و نمایش بلوک‌ها پس از ذخیره روی صفحهٔ اصلی اعمال می‌شود. بلوک ویترین را از «ترتیب ویترین خانه» تنظیم کنید.</p><a class="btn" href="/admin/showcase">ترتیب ویترین ←</a>', 'ذخیره', '/admin/blocks');
        $this->page('بلوک‌های صفحه خانه', $h);
    }

    // ───────── تنظیمات ─────────
    private function settings(): void
    {
        $fields = ['site_name' => 'نام سایت', 'phone_tel' => 'شماره تماس (برای لینک tel، لاتین)', 'phone_display' => 'شماره تماس (نمایشی)', 'address' => 'نشانی', 'about' => 'متن معرفی فوتر',
            'metal_cta_label' => 'متن دکمه مشاوره صنعت فلز', 'metal_cta_tel' => 'شماره دکمه مشاوره فلز', 'phone2_tel' => 'تلفن دفتر (برای لینک tel، لاتین)', 'phone2_display' => 'تلفن دفتر (نمایشی)', 'email' => 'ایمیل تماس', 'whatsapp_url' => 'پیوند واتساپ پشتیبانی', 'tour_url' => 'پیوند بازدید مجازی از شوروم', 'hours_1_label' => 'ساعات بازدید ۱: روزها', 'hours_1' => 'ساعات بازدید ۱: ساعت', 'hours_2_label' => 'ساعات بازدید ۲: روزها', 'hours_2' => 'ساعات بازدید ۲: ساعت', 'social_aparat' => 'پیوند آپارات', 'social_linkedin' => 'پیوند لینکدین', 'social_youtube' => 'پیوند یوتیوب', 'social_telegram' => 'پیوند تلگرام', 'social_instagram' => 'پیوند اینستاگرام', 'plp_per_page' => 'تعداد محصول در هر صفحهٔ فهرست (۴ تا ۴۰؛ پیش‌فرض ۱۰)', 'inquiry_button' => 'متن دکمه استعلام', 'inquiry_ok_message' => 'پیام تأیید ثبت استعلام', 'base_url' => 'آدرس پایه سایت (اختیاری، مثل https://ario.co)'];
        if (Http::method() === 'POST') {
            $this->csrf();
            foreach ($fields as $k => $_) { $v = trim(Http::post($k)); if ($k === 'base_url' && $v !== '' && !preg_match('#^https?://[A-Za-z0-9.\-:]+$#', $v)) { continue; } Settings::set($k, $v); }
            Settings::set('robots_index', Http::post('robots_index') === '1' ? '1' : '0');
            Auth::audit('settings.update', 'settings'); \Ario\Cache::bump();
            $this->flash('تنظیمات ذخیره شد.'); Http::redirect('/admin/settings');
        }
        $s = Settings::all();
        $groups = [
            'تماس و نشانی' => ['site_name', 'phone_tel', 'phone_display', 'phone2_tel', 'phone2_display', 'email', 'address', 'hours_1_label', 'hours_1', 'hours_2_label', 'hours_2'],
            'فوتر و شبکه‌های اجتماعی' => ['about', 'whatsapp_url', 'tour_url', 'social_aparat', 'social_linkedin', 'social_youtube', 'social_telegram', 'social_instagram'],
            'استعلام و مشاوره' => ['inquiry_button', 'inquiry_ok_message', 'metal_cta_label', 'metal_cta_tel'],
            'فهرست‌ها و نشانی پایه' => ['plp_per_page', 'base_url'],
        ];
        $seen = []; $field = function (string $k) use ($fields, $s, &$seen): string {
            if (!isset($fields[$k])) return ''; $seen[$k] = 1; $l = $fields[$k];
            $ltr = str_contains($k, 'tel') || str_contains($k, 'url') || str_contains($k, 'social_') || $k === 'email';
            return '<label' . (in_array($k, ['about', 'inquiry_ok_message', 'address'], true) ? ' class="wide"' : '') . '>' . e($l) . (in_array($k, ['about', 'inquiry_ok_message', 'address'], true) ? '<textarea name="' . $k . '" rows="3">' . e((string)$s[$k]) . '</textarea>' : '<input name="' . $k . '" value="' . e((string)$s[$k]) . '"' . ($ltr ? ' dir="ltr"' : '') . '>') . '</label>';
        };
        $h = '<form method="post" class="editor" data-guard>' . $this->tok() . '<div class="main-col">';
        foreach ($groups as $gt => $keys) { $h .= '<section class="box"><h2 style="margin-top:0">' . e($gt) . '</h2><div class="fields">'; foreach ($keys as $k) $h .= $field($k); $h .= '</div></section>'; }
        $rest = ''; foreach ($fields as $k => $_) if (!isset($seen[$k])) $rest .= $field($k);
        if ($rest !== '') $h .= '<section class="box"><h2 style="margin-top:0">سایر</h2><div class="fields">' . $rest . '</div></section>';
        $h .= '</div><aside class="panel side-card" aria-label="انتشار"><h2>انتشار و موتورهای جست‌وجو</h2><label class="chk"><input type="checkbox" name="robots_index" value="1"' . ($s['robots_index'] === '1' ? ' checked' : '') . '> اجازه ایندکس به موتورهای جست‌وجو</label><p class="meta">روی نسخهٔ پیش‌نمایش (/sina/) خاموش بماند.</p>'
            . '<div class="savebar"><button class="primary">ذخیره تنظیمات</button></div></aside></form>';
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
            try { $res = $r['source'] === 'wp_posts_content' ? (new \Ario\ArticleImporter())->runChunk($run, $file, 60) : (new Importer())->runChunk($run, $file, 40); }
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
            $run = Importer::startRun($kind === 'wp_post_content' ? 'wp_posts_content' : 'wc_products', $f['name'], $mode, $only ?: null, Auth::user()['id']);
            move_uploaded_file($f['tmp_name'], $dir . '/run-' . $run . '.csv');
            Auth::audit('import.start', 'import', (string)$run, $mode);
            Http::redirect('/admin/import/' . $run);
        }
        if (ctype_digit($sub) && $sub !== '' && Http::method() === 'POST' && Http::post('act') === 'map') {   // ذخیرهٔ نگاشت ستون‌ها (فقط پیش از شروع)
            $this->csrf(); $rid = (int)$sub; $old = DB::one('SELECT * FROM {p}import_runs WHERE id = ?', [$rid]); $f = $dir . '/run-' . $rid . '.csv';
            if (!$old || (int)$old['cursor_pos'] > 0 || !is_file($f)) { $this->flash('نگاشت فقط پیش از شروع اجرا قابل تغییر است.'); Http::redirect('/admin/import/' . $rid); }
            $fh = fopen($f, 'rb'); if (fread($fh, 3) !== "\xEF\xBB\xBF") rewind($fh); $hd = array_map(fn($x) => trim((string)$x), fgetcsv($fh, 0, ',', '"', '') ?: []); fclose($fh);
            $map = []; $seen = []; $dupe = '';
            foreach ($hd as $i => $col) { $to = trim((string)(($_POST['map'] ?? [])[$i] ?? '')); $map[$col] = $to; if ($to !== '') { if (isset($seen[$to])) $dupe = $to; $seen[$to] = 1; } }
            if ($dupe !== '') { $this->flash('دو ستون به «' . $dupe . '» نگاشت شده؛ هر فیلد فقط یک ستون می‌گیرد.'); Http::redirect('/admin/import/' . $rid); }
            file_put_contents($dir . '/run-' . $rid . '.map.json', json_encode($map, JSON_UNESCAPED_UNICODE)); Auth::audit('import.map', 'import', (string)$rid);
            $this->flash('نگاشت ستون‌ها ذخیره شد؛ اجرا از همین نگاشت استفاده می‌کند.'); Http::redirect('/admin/import/' . $rid);
        }
        if (ctype_digit($sub) && $sub !== '' && Http::method() === 'POST') {      // تبدیل اجرای آزمایشی کامل‌شده به اجرای واقعی با همان فایل
            $this->csrf(); $old = DB::one('SELECT * FROM {p}import_runs WHERE id = ?', [(int)$sub]); $oldFile = $dir . '/run-' . (int)$sub . '.csv';
            if (!$old || $old['mode'] !== 'dry' || $old['state'] !== 'done' || !is_file($oldFile) || Http::post('confirm') !== '1') { $this->flash('برای اجرای واقعی، اجرای آزمایشی باید کامل شده و تأیید علامت زده شود.'); Http::redirect('/admin/import/' . (int)$sub); }
            $new = Importer::startRun((string)$old['source'], (string)$old['file_name'], 'real', $old['only_ids'] ?: null, Auth::user()['id']); copy($oldFile, $dir . '/run-' . $new . '.csv'); if (is_file($dir . '/run-' . (int)$sub . '.map.json')) copy($dir . '/run-' . (int)$sub . '.map.json', $dir . '/run-' . $new . '.map.json');
            Auth::audit('import.start', 'import', (string)$new, 'real-from-dry:' . (int)$sub); Http::redirect('/admin/import/' . $new);
        }
        if (ctype_digit($sub) && $sub !== '') {
            $r = DB::one('SELECT * FROM {p}import_runs WHERE id = ?', [(int)$sub]);
            if (!$r) $this->page('پیدا نشد', '<p>اجرا وجود ندارد.</p>', 404);
            $rows = DB::all("SELECT * FROM {p}import_rows WHERE run_id = ? AND action IN ('error','skipped_locked') ORDER BY id LIMIT 200", [$r['id']]);
            $cnt = DB::all('SELECT action, COUNT(*) c FROM {p}import_rows WHERE run_id = ? GROUP BY action', [$r['id']]);
            $stepNo = $r['state'] === 'done' ? 4 : ((int)$r['cursor_pos'] > 0 || $r['state'] === 'running' ? 3 : 2);
            $h = $this->importSteps($stepNo) . $this->importPreview((string)$r['source'], $dir . '/run-' . (int)$r['id'] . '.csv', $r['mode'] === 'real' && $r['state'] !== 'done', (string)$r['mode'], $r['state'] === 'done', (int)$r['id'], (int)$r['cursor_pos'] === 0 && $r['state'] !== 'done');
            $h .= '<div class="box"><p>حالت: <b>' . ($r['mode'] === 'dry' ? 'آزمایشی (dry-run) — چیزی نوشته نمی‌شود' : 'واقعی') . '</b> · فایل: <bdi dir="ltr">' . e($r['file_name']) . '</bdi> · وضعیت: <b id="run-state">' . e($this->runFa((string)$r['state'])) . '</b></p>'
                . '<progress id="run-bar" max="' . max(1, (int)$r['total_rows']) . '" value="' . (int)$r['cursor_pos'] . '"></progress> <span id="run-text"></span>'
                . ($r['state'] !== 'done' ? '<p>' . ($r['mode'] === 'real' && $r['cursor_pos'] == 0 ? $this->importBackupNote() . '<label class="chk"><input type="checkbox" data-gate="#run-go"> متوجه‌ام که این اجرا در دیتابیس می‌نویسد؛ بکاپ اخیر دارم و راه بازگشت (بازیابی بکاپ) را می‌دانم. محصول ویرایش‌شده در پنل رونویسی نمی‌شود.</label> ' : '') . '<button class="primary" id="run-go"' . ($r['mode'] === 'real' && $r['cursor_pos'] == 0 ? ' disabled' : '') . ' data-run="' . (int)$r['id'] . '" data-csrf="' . e(Csrf::session()) . '">' . ($r['cursor_pos'] > 0 ? 'ادامه' : 'شروع') . ' اجرا</button> <small>در صورت قطع اتصال، دوباره «ادامه» بزنید؛ از همان ردیف ادامه می‌یابد.</small></p>' : '')
                . '<table><thead><tr><th>نتیجه</th><th>تعداد</th></tr></thead><tbody>';
            foreach ($cnt as $c) $h .= '<tr><td data-label="نتیجه">' . $this->runBadge((string)$c['action']) . '</td><td data-label="تعداد">' . (int)$c['c'] . '</td></tr>';
            $h .= '</tbody></table>' . ($r['mode'] === 'dry' && $r['state'] === 'done' && is_file($dir . '/run-' . (int)$r['id'] . '.csv') ? '<form method="post" class="promote">' . $this->tok() . '<label class="chk"><input type="checkbox" name="confirm" value="1" required> گزارش آزمایشی را دیدم؛ همین فایل واقعی اجرا شود.</label> <button class="btn primary">ساخت اجرای واقعی با همین فایل</button></form>' : '') . '</div>';
            if ($rows) { $h .= '<h2>خطاها و رکوردهای رد‌شده</h2><table><tbody>'; foreach ($rows as $x) $h .= '<tr><td data-label="شناسهٔ مبدأ"><bdi dir="ltr">' . e($x['legacy_id']) . '</bdi></td><td data-label="نتیجه">' . $this->runBadge((string)$x['action']) . '</td><td data-label="توضیح">' . e($x['message']) . '</td></tr>'; $h .= '</tbody></table>'; }
            $this->page('اجرای import #' . $r['id'], $h);
        }
        $runs = DB::all('SELECT * FROM {p}import_runs ORDER BY id DESC LIMIT 15');
        $h = '<form method="post" enctype="multipart/form-data" class="box narrow">' . $this->tok() . '<p>خروجی CSV محصولات ووکامرس را بارگذاری کنید. فایل در پوشه خصوصی ذخیره می‌شود و هرگز در وب باز نمی‌شود. ورود مجدد همان رکورد، محصول تکراری نمی‌سازد؛ محصولی که در پنل ویرایش شده رونویسی نمی‌شود.</p>'
            . '<label>نوع ورودی<select name="kind"><option value="wc_products">محصولات ووکامرس (CSV) — ساخت/به‌روزرسانی محصول</option><option value="wp_post_content">نوشته‌ها (CSV) — ساخت/به‌روزرسانی مقاله با محتوا</option><option value="wp_page">دفتر URL: برگه‌ها (CSV) — فقط ثبت مسیر</option><option value="wp_post">دفتر URL: نوشته‌ها (CSV) — فقط ثبت مسیر</option><option value="homepage_link">دفتر URL: پیوندهای خانه (txt)</option></select></label><label>فایل<input type="file" name="csv" accept=".csv,.txt,text/csv,text/plain" required></label><label>فقط این شناسه‌ها (اختیاری، با کاما؛ مثل 41802)<input name="only_ids" dir="ltr" placeholder="41802"></label>'
            . '<label>حالت<select name="mode"><option value="dry">آزمایشی (dry-run) — فقط گزارش، چیزی نوشته نمی‌شود</option><option value="real">واقعی — در دیتابیس می‌نویسد</option></select></label><p><small>مراحل: ۱) انتخاب نوع و فایل ← ۲) آماده‌سازی ← ۳) اجرا با نوار پیشرفت (قابل ادامه) ← ۴) گزارش خطاها و ردشده‌ها. توصیه: اول «آزمایشی».</small></p><button class="primary">آماده‌سازی اجرا</button></form><h2>اجراهای اخیر</h2><table><thead><tr><th>#</th><th>فایل</th><th>حالت</th><th>وضعیت</th><th>پیشرفت</th></tr></thead><tbody>';
        foreach ($runs as $r) $h .= '<tr><td data-label="اجرا"><a href="/admin/import/' . $r['id'] . '">#' . $r['id'] . '</a></td><td data-label="فایل"><bdi dir="ltr">' . e($r['file_name']) . '</bdi></td><td data-label="حالت">' . $this->runBadge((string)$r['mode']) . '</td><td data-label="وضعیت">' . $this->runBadge((string)$r['state']) . '</td><td data-label="پیشرفت">' . (int)$r['cursor_pos'] . ' از ' . (int)$r['total_rows'] . '</td></tr>';
        $this->page('ورود داده (import)', $h . '</tbody></table>');
    }

    /** پیش از اجرای واقعی: آخرین بکاپ سالم را نشان می‌دهد؛ اگر در ۲۴ ساعت اخیر نبود هشدار با پیوند ساخت بکاپ می‌دهد (راه بازگشت = بازیابی همان بکاپ) */
    private function importBackupNote(): string
    {
        $b = DB::one("SELECT file, created_at FROM {p}backups WHERE state = 'ok' ORDER BY id DESC LIMIT 1");
        $recent = $b && strtotime((string)$b['created_at'] . ' UTC') > time() - 86400;
        return '<span class="backup-note ' . ($recent ? 'ok' : 'warn') . '">' . ($recent ? 'آخرین بکاپ سالم: <bdi dir="ltr">' . e((string)$b['created_at']) . '</bdi> (UTC). اگر نتیجه خوب نبود، همان را در «بکاپ» بازیابی کنید.' : 'بکاپ سالمی در ۲۴ ساعت اخیر نیست. <a href="/admin/backups" target="_blank" rel="noopener">اول بکاپ بگیرید ↗</a>، بعد برگردید و اجرا کنید.') . '</span> ';
    }
    private function importSteps(int $now): string
    {
        $o = '<ol class="steps" aria-label="مراحل ورود داده">';
        foreach (['۱) انتخاب فایل', '۲) پیش‌نمایش و نقشهٔ ستون‌ها', '۳) اجرا', '۴) نتیجه و خطاها'] as $i => $t) $o .= '<li' . ($i + 1 === $now ? ' aria-current="step" class="on"' : ($i + 1 < $now ? ' class="done"' : '')) . '>' . e($t) . '</li>';
        return $o . '</ol>';
    }
    /** سرستون‌های فایل را با ستون‌های شناخته‌شدهٔ ورودی تطبیق می‌دهد و ۵ ردیف نخست را نشان می‌دهد؛ ستون الزامی ناموجود هشدار می‌دهد. */
    private function importPreview(string $source, string $file, bool $real, string $mode, bool $done, int $runId = 0, bool $editable = false): string
    {
        if (!is_file($file)) return '<p class="meta">فایل این اجرا دیگر روی سرور نیست؛ فقط گزارش ردیف‌ها در دسترس است.</p>';
        $article = $source === 'wp_posts_content';
        $known = $article ? ['ID' => ['شناسهٔ مبدأ', 1], 'Title' => ['عنوان', 1], 'Content' => ['متن', 0], 'Excerpt' => ['خلاصه', 0], 'Status' => ['وضعیت', 0], 'Date' => ['تاریخ انتشار', 0], 'Custom URI' => ['نشانی', 0], 'Image URL' => ['تصویر', 0], 'Image Alt Text' => ['متن جایگزین تصویر', 0], 'Author First Name' => ['نام نویسنده', 0], 'Author Last Name' => ['نام‌خانوادگی نویسنده', 0], 'Author ID' => ['شناسهٔ نویسنده', 0]]
            : ['شناسه' => ['شناسهٔ مبدأ', 1], 'نام' => ['عنوان محصول', 1], 'نوع' => ['نوع محصول', 0], 'شناسه محصول' => ['کد/SKU', 0], 'منتشر شده' => ['وضعیت انتشار', 0], 'قابل مشاهده در کاتالوگ' => ['نمایش در کاتالوگ', 0], 'توضیح کوتاه' => ['خلاصه', 0], 'توضیحات' => ['متن', 0], 'دسته‌ها' => ['دسته‌ها', 0], 'تصاویر' => ['تصویرها', 0], 'Custom URI' => ['نشانی', 0]];
        $fh = @fopen($file, 'rb'); if (!$fh) return '';
        if (fread($fh, 3) !== "\xEF\xBB\xBF") rewind($fh);
        $head = fgetcsv($fh, 0, ',', '"', '') ?: []; $sample = []; while (count($sample) < 5 && ($r = fgetcsv($fh, 0, ',', '"', '')) !== false) { if ($r !== [null]) $sample[] = $r; }
        $count = count($sample); while (fgetcsv($fh, 0, ',', '"', '') !== false) $count++; fclose($fh);
        $head = array_map(fn($x) => trim((string)$x), $head);
        $mf = preg_replace('/\.csv$/', '.map.json', $file); $saved = is_file($mf) ? (json_decode((string)file_get_contents($mf), true) ?: []) : [];
        $eff = []; foreach ($head as $i => $col) $eff[$i] = array_key_exists($col, $saved) ? (string)$saved[$col] : $col;
        $missing = array_keys(array_filter($known, fn($v, $k) => $v[1] === 1 && !in_array($k, $eff, true), ARRAY_FILTER_USE_BOTH));
        $o = '<section class="box"><h2>پیش‌نمایش فایل و نقشهٔ ستون‌ها</h2><p class="meta">' . Text::faDigits((string)$count) . ' ردیف داده · ' . Text::faDigits((string)count($head)) . ' ستون.' . ($editable ? ' اگر نام ستون‌های فایل شما فرق دارد، برای هر ستون فیلد مقصد را انتخاب کنید و «ذخیرهٔ نگاشت» بزنید؛ ستونِ «نادیده» چیزی نمی‌نویسد.' : '') . '</p>';
        if ($missing) $o .= '<p class="flash err" role="alert">ستون الزامی در فایل نیست: ' . e(implode('، ', array_map(fn($k) => $known[$k][0], $missing))) . ' — این اجرا خطا می‌دهد؛ نگاشت را اصلاح کنید یا فایل درست را بارگذاری کنید.</p>';
        if ($editable && $runId) $o .= '<form method="post" action="/admin/import/' . $runId . '">' . $this->tok() . '<input type="hidden" name="act" value="map">';
        $o .= '<div class="tablewrap"><table class="inventory"><thead><tr><th>ستون فایل</th><th>می‌شود</th><th>نمونهٔ ردیف اول</th></tr></thead><tbody>';
        foreach ($head as $i => $col) {
            $to = $eff[$i]; $t = $known[$to] ?? null; $attr = !$t && !$article && $to !== '' && preg_match('/^(ویژگی|مشخصه)/u', $to);
            $badge = $t ? \Ario\AdminUi::badge($t[0] . ($t[1] ? ' (الزامی)' : ''), 'ok') : ($attr ? \Ario\AdminUi::badge('مشخصهٔ فنی محصول', 'ok') : \Ario\AdminUi::badge('نادیده گرفته می‌شود', 'mute'));
            $cell = $badge;
            if ($editable && $runId) { $cell = '<select name="map[' . $i . ']" aria-label="فیلد مقصد برای ستون ' . e($col) . '"><option value=""' . ($t || $attr ? '' : ' selected') . '>— نادیده —</option>'; foreach ($known as $k => $v) $cell .= '<option value="' . e($k) . '"' . ($to === $k ? ' selected' : '') . '>' . e($v[0] . ($v[1] ? ' (الزامی)' : '')) . '</option>'; if ($attr) $cell .= '<option value="' . e($to) . '" selected>مشخصهٔ فنی محصول</option>'; $cell .= '</select> ' . $badge; }
            $o .= '<tr><td data-label="ستون فایل"><bdi dir="auto">' . e($col) . '</bdi></td><td data-label="می‌شود">' . $cell . '</td><td data-label="نمونه"><bdi dir="auto">' . e(Text::truncate((string)($sample[0][$i] ?? ''), 60)) . '</bdi></td></tr>';
        }
        $o .= '</tbody></table></div>' . ($editable && $runId ? '<p><button class="btn">ذخیرهٔ نگاشت</button></p></form>' : '');
        return $o . '</section>';
    }
    private const RUN_FA = ['dry' => 'آزمایشی', 'real' => 'واقعی', 'done' => 'کامل شد', 'ready' => 'آماده', 'running' => 'در حال اجرا', 'prepared' => 'آماده', 'failed' => 'ناموفق', 'error' => 'خطا', 'created' => 'ساخته شد', 'updated' => 'به‌روز شد', 'unchanged' => 'بدون تغییر', 'skipped_locked' => 'رد شد؛ در پنل ویرایش شده', 'skipped' => 'رد شد', 'would_create' => 'ساخته می‌شود', 'would_update' => 'به‌روز می‌شود'];
    private function runFa(string $k): string { return self::RUN_FA[$k] ?? $k; }
    private function runBadge(string $k): string { $t = in_array($k, ['done', 'created', 'updated'], true) ? 'ok' : (in_array($k, ['error', 'failed'], true) ? 'no' : (in_array($k, ['skipped_locked', 'skipped'], true) ? 'warn' : 'mute')); return \Ario\AdminUi::badge($this->runFa($k), $t); }
    // ───────── موارد برای بازبینی ─────────
    private function review(): void { (new AdminLists())->listReview(); }

    // ───────── محتوای غنی محصول: اسناد، پرسش‌ها، روابط، بلوک‌ها ─────────
    /** بخش‌های ویرایشگر محصول: اسناد (فهرست بازشو)، پرسش‌ها، روابط، بلوک‌ها. نام فیلدها همان قبلی است. */
    private function richParts(int $id): array
    {
        $docs = DB::all('SELECT * FROM {p}product_documents WHERE product_id = ? ORDER BY position, id', [$id]);
        $docs[] = ['kind' => 'video', 'title' => '', 'url' => '', 'thumb_url' => '', 'source_name' => '', 'lang' => 'fa', 'status' => 'published'];
        $faqs = DB::all('SELECT * FROM {p}product_faqs WHERE product_id = ? ORDER BY position, id', [$id]);
        $faqs[] = ['question' => '', 'answer' => '', 'status' => 'published'];
        $blocks = DB::all('SELECT type, enabled, data FROM {p}product_blocks WHERE product_id = ? ORDER BY position, id', [$id]);
        $rel = ['related' => [], 'accessory' => []];
        foreach (DB::all('SELECT related_id, type FROM {p}product_relations WHERE product_id = ? ORDER BY position', [$id]) as $r) $rel[$r['type']][] = (int)$r['related_id'];
        $kinds = ['video' => 'ویدئو', 'pdf' => 'PDF', 'link' => 'پیوند', 'image' => 'تصویر منبع'];
        $d = '<fieldset><legend>اسناد: ویدئو، کاتالوگ PDF، لینک منبع</legend><p class="meta">فقط https؛ ویدئو فقط یوتیوب یا آپارات. برای حذف یک سند، آدرسش را خالی کنید.</p><div class="item-stack">';
        foreach ($docs as $i => $x) {
            $new = $x['url'] === '';
            $d .= '<details class="compact-item"' . ($new ? '' : '') . '><summary><b>' . e($new ? '+ سند تازه' : ($x['title'] !== '' ? $x['title'] : $x['url'])) . '</b> <small>' . e($kinds[$x['kind']] ?? $x['kind']) . ' · ' . e($x['lang']) . ($x['status'] === 'published' ? '' : ' · پیش‌نویس') . '</small></summary><div class="fields">';
            $d .= '<label>نوع<select name="doc_kind[' . $i . ']">';
            foreach ($kinds as $k => $l) $d .= '<option value="' . $k . '"' . ($x['kind'] === $k ? ' selected' : '') . '>' . $l . '</option>';
            $d .= '</select></label><label>عنوان<input name="doc_title[' . $i . ']" value="' . e($x['title']) . '"></label><label>آدرس<input dir="ltr" name="doc_url[' . $i . ']" value="' . e($x['url']) . '"></label><label>تصویر بندانگشتی<input dir="ltr" name="doc_thumb[' . $i . ']" value="' . e((string)$x['thumb_url']) . '"></label><label>منبع<input name="doc_source[' . $i . ']" value="' . e($x['source_name']) . '"></label><label>زبان<input name="doc_lang[' . $i . ']" value="' . e($x['lang']) . '" size="3" dir="ltr"></label><label>وضعیت<select name="doc_status[' . $i . ']"><option value="published"' . ($x['status'] === 'published' ? ' selected' : '') . '>منتشر</option><option value="draft"' . ($x['status'] !== 'published' ? ' selected' : '') . '>پیش‌نویس</option></select></label></div></details>';
        }
        $d .= '</div></fieldset>';
        $f = '<fieldset><legend>پرسش‌های راهنمای آریو برای همین محصول</legend><p class="meta">جدا از پرسش‌های ارسالی مشتری. برای حذف، پرسش را خالی کنید.</p><div class="item-stack">';
        foreach ($faqs as $i => $q) $f .= '<details class="compact-item"><summary><b>' . e($q['question'] !== '' ? Text::truncate((string)$q['question'], 70) : '+ پرسش تازه') . '</b></summary><div class="fields"><label>پرسش<input name="faq_q[' . $i . ']" value="' . e($q['question']) . '"></label><label>پاسخ<textarea name="faq_a[' . $i . ']" rows="3">' . e($q['answer']) . '</textarea></label></div></details>';
        $f .= '</div></fieldset>';
        $r = '<fieldset><legend>روابط (شناسهٔ داخلی محصول‌ها با کاما؛ مشابه‌ها خودکار و از همان خانواده‌اند)</legend><div class="fields"><label>محصولات مرتبط (کاربری/رابطه مستند)<input dir="ltr" name="rel_related" value="' . e(implode(',', $rel['related'])) . '"></label><label>لوازم سازگار (فقط با تطبیق فنی تأییدشده)<input dir="ltr" name="rel_accessory" value="' . e(implode(',', $rel['accessory'])) . '"></label></div></fieldset>';
        $b = '';
        if ($blocks) {
            $b = '<fieldset><legend>بلوک‌های محتوای غنی (JSON معتبر؛ هر بلوک یک بخش صفحهٔ محصول)</legend><div class="item-stack">';
            foreach ($blocks as $x) $b .= '<details class="compact-item"><summary><b>' . e($x['type']) . '</b> <small>' . ($x['enabled'] ? 'فعال' : 'غیرفعال') . '</small></summary><div class="fields"><label class="chk"><input type="checkbox" name="block_on[' . e($x['type']) . ']" value="1"' . ($x['enabled'] ? ' checked' : '') . '> فعال</label><label>دادهٔ JSON<textarea dir="ltr" name="block_data[' . e($x['type']) . ']" rows="6">' . e($x['data']) . '</textarea></label></div></details>';
            $b .= '</div></fieldset>';
        }
        return ['docs' => $d, 'faq' => $f, 'rel' => $r, 'blocks' => $b];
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
            if (Http::post('kind') === 'article') {
                $map = ['approved' => 'approved', 'rejected' => 'rejected', 'hold' => 'hold'];
                if (isset($map[$act])) DB::update('comments', ['status' => $map[$act]], "id = ? AND target_type = 'article'", [$fid]);
                Auth::audit('comment.' . $act, 'comment', (string)$fid); \Ario\Cache::bump(); $this->flash('ذخیره شد.'); Http::redirect('/admin/feedback');
            }
            if (in_array($act, ['published', 'rejected', 'pending'], true)) DB::update('feedback', ['status' => $act, 'answer' => trim(Http::post('answer')) ?: null, 'answered_at' => trim(Http::post('answer')) !== '' ? DB::now() : null], 'id = ?', [$fid]);
            Auth::audit('feedback.' . $act, 'feedback', (string)$fid); \Ario\Cache::bump();
            $this->flash('ذخیره شد.'); Http::redirect('/admin/feedback');
        }
        $rows = DB::all('SELECT f.*, p.title FROM {p}feedback f JOIN {p}products p ON p.id = f.product_id ORDER BY (f.status = \'pending\') DESC, f.id DESC LIMIT 100');
        $t = '<table><thead><tr><th>محصول</th><th>نوع</th><th>متن</th><th>وضعیت و اقدام</th></tr></thead><tbody>';
        foreach ($rows as $r) $t .= '<tr><td>' . e($r['title']) . '</td><td>' . ($r['kind'] === 'review' ? 'دیدگاه' : 'پرسش') . ($r['rating'] ? ' · امتیاز ' . (int)$r['rating'] : '') . '</td><td>' . e($r['name'] ? $r['name'] . ': ' : '') . e($r['body']) . '</td><td><form method="post">' . $this->tok() . '<input type="hidden" name="id" value="' . $r['id'] . '"><textarea name="answer" rows="2" placeholder="پاسخ (برای پرسش)">' . e((string)$r['answer']) . '</textarea><select name="act"><option value="pending"' . ($r['status'] === 'pending' ? ' selected' : '') . '>در انتظار بازبینی</option><option value="published"' . ($r['status'] === 'published' ? ' selected' : '') . '>منتشر</option><option value="rejected"' . ($r['status'] === 'rejected' ? ' selected' : '') . '>رد</option></select> <button class="ghost">ثبت</button></form></td></tr>';
        $ac = DB::all("SELECT c.*, a.title FROM {p}comments c JOIN {p}articles a ON a.id = c.target_id WHERE c.target_type = 'article' AND c.origin = 'site' ORDER BY (c.status = 'hold') DESC, c.id DESC LIMIT 100");
        $t2 = '<h2>دیدگاه مقاله‌های مجله</h2><table><thead><tr><th>مقاله</th><th>دیدگاه</th><th>وضعیت و اقدام</th></tr></thead><tbody>';
        foreach ($ac as $r) $t2 .= '<tr><td>' . e($r['title']) . '</td><td>' . e($r['author_name'] ? $r['author_name'] . ': ' : '') . e($r['body']) . ($r['rating'] ? ' · امتیاز ' . (int)$r['rating'] : '') . '</td><td><form method="post">' . $this->tok() . '<input type="hidden" name="kind" value="article"><input type="hidden" name="id" value="' . $r['id'] . '"><select name="act"><option value="hold"' . ($r['status'] === 'hold' ? ' selected' : '') . '>در انتظار بازبینی</option><option value="approved"' . ($r['status'] === 'approved' ? ' selected' : '') . '>منتشر</option><option value="rejected"' . ($r['status'] === 'rejected' ? ' selected' : '') . '>رد</option></select> <button class="ghost">ثبت</button></form></td></tr>';
        $t2 .= '</tbody></table>' . ($ac ? '' : '<p>دیدگاهی برای مقاله‌ها ثبت نشده است. فقط موارد «منتشر» در صفحهٔ مقاله می‌آیند.</p>');
        $nl = (int)DB::val('SELECT COUNT(*) FROM {p}newsletter');
        $this->page('دیدگاه و پرسش‌ها', $t . '</tbody></table>' . ($rows ? '' : '<p>دیدگاه یا پرسشی ثبت نشده است. فقط موارد «منتشر» در صفحه محصول و در شمارش/امتیاز می‌آیند.</p>') . $t2 . '<p>درخواست‌های عضویت خبرنامه: ' . $nl . ' (در جدول newsletter ذخیره می‌شود؛ ارسال ایمیل در نسخهٔ آزمایشی خاموش است).</p>');
    }

    // ───────── صفحه‌های CMS (درباره، تماس، خدمات …) ─────────
    private function pages(): void
    {
        $rows = DB::all("SELECT pg.*, (SELECT path_raw FROM {p}permalinks WHERE target_type = 'page' AND target_id = pg.id AND is_canonical = 1 LIMIT 1) path FROM {p}pages pg WHERE pg.template = 'page' ORDER BY pg.id");
        $t = '<table><thead><tr><th>عنوان</th><th>مسیر ثابت</th><th>وضعیت</th></tr></thead><tbody>';
        foreach ($rows as $r) $t .= '<tr><td><a href="/admin/pages/' . $r['id'] . '">' . e($r['title']) . '</a></td><td dir="ltr">' . e((string)$r['path']) . '</td><td>' . ($r['status'] === 'published' ? 'منتشر' : 'پیش‌نویس') . '</td></tr>';
        $this->page('صفحه‌ها', $t . '</tbody></table><p>مسیر هر صفحه همان مقدار خام وردپرس است و از این‌جا تغییر نمی‌کند.</p>');
    }
    /** پاک‌سازی HTML ویرایشگر: بدون اسکریپت/iframe/فرم/رویداد/javascript: */
    public static function cleanPageHtml(string $html): string
    {
        $html = preg_replace('#<(script|iframe|object|embed|form|style)\b.*?</\1>#is', '', $html) ?? $html;
        $html = preg_replace('#<(script|iframe|object|embed|form|style)\b[^>]*/?>#i', '', $html) ?? $html;
        $html = preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
        $html = preg_replace('/(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2/i', '$1=$2#$2', $html) ?? $html;
        return trim($html);
    }

    protected function pageExtras(int $id, array $pg): string { return ''; }
    protected function pageEdit(int $id): void
    {
        $pg = DB::one("SELECT * FROM {p}pages WHERE id = ? AND template = 'page'", [$id]);
        if (!$pg) $this->page('پیدا نشد', '<p>صفحه وجود ندارد.</p>', 404);
        $bid = (int)DB::val("SELECT id FROM {p}page_blocks WHERE page_id = ? AND type = 'html_static' ORDER BY position LIMIT 1", [$id]);
        $blk = $bid ? json_decode((string)DB::val('SELECT data FROM {p}page_blocks WHERE id = ?', [$bid]), true) : ['html' => ''];
        if (!DB::val('SELECT COUNT(*) FROM {p}page_revisions WHERE page_id = ?', [$id])) \Ario\Revisions::snapshot($id, 'نسخه اولیه (پیش از اولین ویرایش)');
        $canon = (string)DB::val("SELECT path_raw FROM {p}permalinks WHERE target_type = 'page' AND target_id = ? AND is_canonical = 1 LIMIT 1", [$id]);
        if (Http::method() === 'POST') {
            $this->csrf();
            $act = Http::post('act');
            if (str_starts_with($act, 'restore:')) {
                if (\Ario\Revisions::restore($id, (int)substr($act, 8))) { Auth::audit('page.restore', 'page', (string)$id, $act); $this->flash('نسخه بازیابی شد.'); } else $this->flash('نسخه پیدا نشد.');
                Http::redirect('/admin/pages/' . $id);
            }
            $html = self::cleanPageHtml((string)($_POST['html'] ?? ''));
            if ($act === 'preview') {                                    // پیش‌نمایش ذخیره‌نشده؛ هیچ چیز نوشته نمی‌شود
                $draft = array_merge($pg, ['title' => trim(Http::post('title')) ?: $pg['title'], 'seo_title' => trim(Http::post('seo_title')) ?: null, 'seo_description' => trim(Http::post('seo_description')) ?: null]);
                header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
                echo (new PageController())->render($draft, $html, $canon, true); exit;
            }
            if (Http::post('status') === 'published' && !Auth::can('pages.publish')) $this->need('pages.publish');
            DB::update('pages', ['title' => trim(Http::post('title')) ?: $pg['title'], 'seo_title' => trim(Http::post('seo_title')) ?: null, 'seo_description' => trim(Http::post('seo_description')) ?: null, 'status' => Http::post('status') === 'draft' ? 'draft' : 'published', 'updated_at' => DB::now()], 'id = ?', [$id]);
            if ($bid) DB::update('page_blocks', ['data' => json_encode(['html' => $html], JSON_UNESCAPED_UNICODE)], 'id = ?', [$bid]);
            \Ario\Revisions::snapshot($id, trim(Http::post('note')) ?: 'ذخیره از پنل');
            Auth::audit('page.update', 'page', (string)$id); \Ario\Cache::bump(); \Ario\Search::reindex();
            $this->flash('ذخیره شد.'); Http::redirect('/admin/pages/' . $id);
        }
        $url = Text::urlFromPath($canon);
        $h = '<form method="post" class="box" id="page-form">' . $this->tok() . '<div class="grid2"><label>عنوان<input name="title" value="' . e($pg['title']) . '"></label><label>وضعیت<select name="status"><option value="published"' . ($pg['status'] === 'published' ? ' selected' : '') . '>منتشر</option><option value="draft"' . ($pg['status'] !== 'published' ? ' selected' : '') . '>پیش‌نویس</option></select></label><label>عنوان سئو<input name="seo_title" value="' . e((string)$pg['seo_title']) . '"></label><label>توضیح متا<input name="seo_description" value="' . e((string)$pg['seo_description']) . '"></label></div>'
            . '<p class="meta">نشانی عمومی: <bdi dir="ltr">' . e($url) . '</bdi>' . ($pg['status'] === 'published' ? ' · <a target="_blank" rel="noopener" href="' . e($url) . '">مشاهده در سایت ↗</a>' : ' · <a target="_blank" rel="noopener" href="' . e($url) . '?preview=1">پیش‌نمایش خصوصی ↗</a>') . '</p>'
            . '<div class="wys" data-wys><div class="wys-bar" role="toolbar" aria-label="ابزار ویرایش"></div><div class="wys-area" contenteditable="true" role="textbox" aria-multiline="true" aria-label="متن صفحه" dir="rtl"></div><textarea dir="ltr" name="html" rows="22" hidden>' . e((string)($blk['html'] ?? '')) . '</textarea></div>'
            . '<p class="meta">توکن‌های سایت مثل <code dir="ltr">{{phone_display}}</code>، <code dir="ltr">{{address}}</code>، <code dir="ltr">{{form_service}}</code> (فرم)، <code dir="ltr">{{catalog_library}}</code> را دست نزنید؛ همان‌جا اطلاعات واقعی جایگزین می‌شود. script، iframe و فرم هنگام ذخیره حذف می‌شود.</p>'
            . '<label>یادداشت نسخه (اختیاری)<input name="note" maxlength="200"></label><button class="primary">ذخیره</button> <button class="ghost" name="act" value="preview" formtarget="_blank">پیش‌نمایش (بدون ذخیره)</button> <a href="/admin/pages">بازگشت</a></form>';
        $h .= '<h2>نسخه‌های قبلی</h2><form method="post">' . $this->tok() . '<table><thead><tr><th>نسخه</th><th>زمان (UTC)</th><th>یادداشت</th><th></th></tr></thead><tbody>';
        foreach (DB::all('SELECT * FROM {p}page_revisions WHERE page_id = ? ORDER BY version DESC LIMIT 15', [$id]) as $r) $h .= '<tr><td>' . e(Text::faDigits((string)$r['version'])) . '</td><td dir="ltr">' . e($r['created_at']) . '</td><td>' . e($r['note']) . '</td><td><button class="ghost" name="act" value="restore:' . (int)$r['version'] . '" onclick="return confirm(\'این نسخه بازیابی شود؟\')">بازیابی</button></td></tr>';
        $h .= '</tbody></table></form>';
        $this->page('ویرایش صفحه: ' . $pg['title'], $h . $this->pageExtras($id, $pg));
    }
}
