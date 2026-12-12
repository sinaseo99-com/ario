<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{AdminUi, Auth, Cache, Catalog, DB, Http, Journal, Media, Pathing, Search, Seo, Settings, Text};

/** پنل: جست‌وجوی سراسری، انتخابگر رسانه، مقالات، دسته‌های مقاله، نویسندگان، دسته‌های محصول. */
final class AdminContent extends AdminController
{
    public function route(string $first, array $seg): void
    {
        match ($first) {
            'search' => $this->search(),
            'media-pick' => $this->mediaPick(),
            'schema' => $this->schema($seg),
            'articles' => $this->articles($seg),
            'topics' => $this->topics(),
            'authors' => $this->authors($seg),
            'categories' => $this->categories(),
            'media' => $this->mediaLibrary($seg),
            default => $this->page('پیدا نشد', '<p>صفحه پنل پیدا نشد.</p>', 404),
        };
    }

    // ───────── ابزارهای مشترک فرم ─────────
    public function mediaField(string $name, ?int $id, string $label): string
    {
        $m = $id ? DB::one('SELECT * FROM {p}media WHERE id = ?', [$id]) : null;
        $url = $m ? Catalog::mediaUrl($m) : null;
        return '<div class="fieldset-media" data-media-field><span class="lbl">' . e($label) . '</span><div class="pick">' . ($url ? '<img alt="" src="' . e($url) . '">' : '') . '<input type="hidden" name="' . e($name) . '" value="' . ($id ?: '') . '"><button type="button" class="btn ghost" data-pick-media>انتخاب از کتابخانه</button><button type="button" class="btn ghost" data-clear-media>حذف</button></div></div>';
    }
    public static function wys(string $name, string $html, string $aria): string
    {
        return '<div class="wys" data-wys><div class="wys-bar" role="toolbar" aria-label="ابزار ویرایش"></div><div class="wys-area" contenteditable="true" role="textbox" aria-multiline="true" aria-label="' . e($aria) . '" dir="rtl"></div><textarea dir="ltr" name="' . e($name) . '" rows="22" hidden>' . e($html) . '</textarea></div>';
    }
    private static function badge(string $st): string
    {
        $m = ['published' => ['منتشر', 'ok'], 'draft' => ['پیش‌نویس', 'warn'], 'archived' => ['بایگانی', 'no']][$st] ?? [$st, ''];
        return '<span class="badge ' . $m[1] . '">' . e($m[0]) . '</span>';
    }
    private static function norm(string $s): string { return Search::norm($s); }

    // ───────── جست‌وجوی سراسری پنل (ی/ي، ک/ك، فاصله و کد مدل؛ نتایج تابع مجوز) ─────────
    private function search(): void
    {
        $q = trim(Http::get('q')); $n = self::norm($q); $res = [];
        if ($n !== '') {
            $like = '%' . addcslashes($n, '%_\\') . '%'; $compact = '%' . addcslashes(str_replace(' ', '', $n), '%_\\') . '%';
            $docs = DB::all("SELECT doc_type, entity_id, title FROM {p}search_docs WHERE title_norm LIKE ? OR REPLACE(title_norm,' ','') LIKE ? OR body_norm LIKE ? ORDER BY (title_norm LIKE ?) DESC LIMIT 80", [$like, $compact, $like, $like]);
            $map = ['product' => ['products', 'محصول', '/admin/products/'], 'article' => ['articles', 'مقاله', '/admin/articles/'], 'page' => ['pages.edit', 'برگه', '/admin/pages/']];
            foreach ($docs as $d) { $m = $map[$d['doc_type']] ?? null; if ($m && Auth::can($m[0])) $res[] = [$m[1], $d['title'], $m[2] . (int)$d['entity_id']]; }
            if (Auth::can('inquiries.view')) foreach (DB::all("SELECT id, name, product_title FROM {p}leads WHERE name LIKE ? OR product_title LIKE ? OR mobile LIKE ? ORDER BY id DESC LIMIT 15", ['%' . addcslashes($q, '%_\\') . '%', '%' . addcslashes($q, '%_\\') . '%', '%' . addcslashes(Text::latinDigits($q), '%_\\') . '%']) as $l) $res[] = ['درخواست', $l['name'] . ' — ' . $l['product_title'], '/admin/inquiries/' . $l['id']];
            if (Auth::can('brands')) foreach (DB::all('SELECT id, name_fa FROM {p}brands WHERE name_fa LIKE ? LIMIT 10', [$like]) as $b) $res[] = ['برند', $b['name_fa'], '/admin/brands/' . $b['id']];
        }
        $h = '<form method="get" class="filters"><input name="q" type="search" value="' . e($q) . '" placeholder="عنوان، کد مدل یا نام" aria-label="عبارت جست‌وجو" autofocus><button>جست‌وجو</button></form>';
        $h .= $q === '' ? '<p class="meta">عبارتی بنویسید. «ی/ي»، «ک/ك» و فاصلهٔ مدل‌ها (مثلاً K 945 S) یکی گرفته می‌شود. فقط بخش‌هایی که نقش شما به آن‌ها دسترسی دارد نشان داده می‌شود.</p>' : '<p>' . Text::faDigits((string)count($res)) . ' نتیجه</p>';
        if ($res) { $h .= '<table><thead><tr><th>نوع</th><th>عنوان</th></tr></thead><tbody>'; foreach ($res as [$t, $title, $href]) $h .= '<tr><td><span class="badge">' . e($t) . '</span></td><td><a href="' . e($href) . '">' . e($title) . '</a></td></tr>'; $h .= '</tbody></table>'; }
        $this->page('جست‌وجو در پنل', $h);
    }

    /** پیش‌نمایش JSON-LD یک محصول/مقاله: دقیقاً از همان مسیر ساخت صفحهٔ عمومی (Layout::page) */
    private function schema(array $seg): void
    {
        $type = $seg[1] ?? ''; $id = (int)($seg[2] ?? 0);
        $this->need($type === 'product' ? 'products' : 'articles');
        $path = (string)DB::val('SELECT path_raw FROM {p}permalinks WHERE target_type = ? AND target_id = ? AND is_canonical = 1 LIMIT 1', [$type, $id]);
        if ($path === '' || !in_array($type, ['product', 'article'], true)) Http::json(['error' => 'not found'], 404);
        \Ario\Layout::$capture = true; \Ario\Layout::$captured = null; $_GET['preview'] = '1';
        ob_start();
        try {
            if ($type === 'product') { $p = Catalog::byPath($path); if ($p) (new ProductController())->show($p, $path); }
            else { $a = DB::one('SELECT * FROM {p}articles WHERE id = ?', [$id]); if ($a) (new ArticleController())->show($a, $path, true); }
        } catch (\RuntimeException $e) { if ($e->getMessage() !== 'ARIO_LD_CAPTURED') { ob_end_clean(); throw $e; } }
        ob_end_clean(); \Ario\Layout::$capture = false;
        Http::json(['type' => $type, 'id' => $id, 'jsonld' => \Ario\Layout::$captured ?? []]);
    }

    private function mediaPick(): void
    {
        if (!Auth::can('media') && !Auth::can('articles') && !Auth::can('products') && !Auth::can('design.page')) Http::json(['error' => 'forbidden'], 403);
        $q = trim(Http::get('q')); $w = 'path IS NOT NULL'; $par = [];
        if ($q !== '') { $w .= ' AND (alt LIKE ? OR title LIKE ? OR path LIKE ?)'; $l = '%' . addcslashes($q, '%_\\') . '%'; $par = [$l, $l, $l]; }
        $out = [];
        foreach (DB::all("SELECT * FROM {p}media WHERE $w ORDER BY id DESC LIMIT 60", $par) as $m) $out[] = ['id' => (int)$m['id'], 'url' => Catalog::mediaUrl($m), 'alt' => $m['alt']];
        Http::json($out);
    }

    // ───────── مقالات ─────────
    private function articles(array $seg): void
    {
        $this->need('articles');
        if (($seg[1] ?? '') === 'new') { $this->articleEdit(0); return; }
        if (isset($seg[1]) && ctype_digit($seg[1])) { $this->articleEdit((int)$seg[1]); return; }
        $q = trim(Http::get('q')); $st = Http::get('status'); $pageNo = max(1, (int)Http::get('page', '1'));
        $w = ['1=1']; $par = [];
        if ($q !== '') { $w[] = 'a.title LIKE ?'; $par[] = '%' . addcslashes($q, '%_\\') . '%'; }
        if (in_array($st, ['published', 'draft', 'archived'], true)) { $w[] = 'a.status = ?'; $par[] = $st; }
        if (ctype_digit(Http::get('author'))) { $w[] = 'a.author_id = ?'; $par[] = (int)Http::get('author'); }
        $where = implode(' AND ', $w);
        $total = (int)DB::val("SELECT COUNT(*) FROM {p}articles a WHERE $where", $par);
        $rows = DB::all("SELECT a.id, a.title, a.status, a.published_at, a.category_names, au.name author, (SELECT COUNT(*) FROM {p}comments c WHERE c.target_type='article' AND c.target_id=a.id AND c.status='approved') cc FROM {p}articles a LEFT JOIN {p}authors au ON au.id = a.author_id WHERE $where ORDER BY a.updated_at DESC, a.id DESC LIMIT 40 OFFSET " . (($pageNo - 1) * 40), $par);
        $h = '<div class="tbar"><a class="btn" href="/admin/articles/new">+ مقالهٔ تازه</a><form class="filters grow" method="get"><input name="q" value="' . e($q) . '" placeholder="جست‌وجوی عنوان" aria-label="جست‌وجوی عنوان"><select name="status" aria-label="وضعیت"><option value="">همه وضعیت‌ها</option>';
        foreach (['published' => 'منتشر', 'draft' => 'پیش‌نویس', 'archived' => 'بایگانی'] as $k => $v) $h .= '<option value="' . $k . '"' . ($st === $k ? ' selected' : '') . '>' . $v . '</option>';
        $h .= '</select><button>فیلتر</button></form></div><table><thead><tr><th>عنوان</th><th>نویسنده</th><th>موضوع</th><th>تاریخ انتشار</th><th>دیدگاه تأییدشده</th><th>وضعیت</th></tr></thead><tbody>';
        foreach ($rows as $r) $h .= '<tr><td><a href="/admin/articles/' . $r['id'] . '">' . e($r['title']) . '</a></td><td>' . e((string)$r['author']) . '</td><td>' . e(Text::truncate((string)$r['category_names'], 40)) . '</td><td dir="ltr">' . e($r['published_at'] ? substr((string)$r['published_at'], 0, 10) : '—') . '</td><td>' . Text::faDigits((string)$r['cc']) . '</td><td>' . self::badge($r['status']) . '</td></tr>';
        $h .= '</tbody></table><p>' . Text::faDigits((string)$total) . ' مقاله. ' . ($total > $pageNo * 40 ? '<a href="?page=' . ($pageNo + 1) . '&amp;q=' . urlencode($q) . '&amp;status=' . urlencode($st) . '">صفحهٔ بعد ←</a>' : '') . '</p>';
        $this->page('مقالات', $h);
    }

    private function articleEdit(int $id): void
    {
        $a = $id ? DB::one('SELECT * FROM {p}articles WHERE id = ?', [$id]) : null;
        if ($id && !$a) $this->page('پیدا نشد', '<p>مقاله وجود ندارد.</p>', 404);
        $err = [];
        $topics = Journal::topics();
        if (Http::method() === 'POST') {
            $this->csrf();
            if ($a && Http::post('act') === 'delete') {
                if (!Auth::can('articles.publish') && !Auth::can('articles')) $this->need('articles.publish');
                DB::update('articles', ['status' => 'archived', 'updated_at' => DB::now(), 'admin_locked' => 1], 'id = ?', [$id]); Auth::audit('article.archive', 'article', (string)$id); Cache::bump(); Search::reindex();
                $this->flash('مقاله بایگانی شد (از سایت و نقشهٔ سایت خارج شد). با تغییر وضعیت می‌توانید بازیابی کنید.'); Http::redirect('/admin/articles/' . $id);
            }
            $title = trim(Http::post('title')); $status = in_array(Http::post('status'), ['draft', 'published', 'archived'], true) ? Http::post('status') : 'draft';
            if (mb_strlen($title) < 3) $err[] = 'عنوان را بنویسید (حداقل ۳ نویسه).';
            if ($a && (int)Http::post('v') !== (int)$a['version']) $err[] = 'این مقاله همزمان توسط کاربر دیگری ذخیره شده است. صفحه را تازه کنید و تغییرات را دوباره اعمال کنید (چیزی نوشته نشد).';
            $slug = Pathing::slugify(Http::post('slug') !== '' ? Http::post('slug') : $title);
            $curPath = $a ? Pathing::canonical('article', $id) : null;
            if (!$err && ($curPath === null || Text::pathHash($curPath) !== Text::pathHash($slug)) && ($m = Pathing::check($slug, 'article', $id ?: null))) $err[] = $m;
            $date = trim(Http::post('date')); if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $err[] = 'تاریخ انتشار معتبر نیست (قالب YYYY-MM-DD).';
            $tp = array_values(array_intersect(array_keys($topics), (array)($_POST['topics'] ?? [])));
            $authorId = ctype_digit(Http::post('author_id')) ? (int)Http::post('author_id') : null;
            if ($authorId && !DB::val('SELECT id FROM {p}authors WHERE id = ?', [$authorId])) $err[] = 'نویسنده نامعتبر است.';
            $rel = array_values(array_filter(array_map('intval', (array)($_POST['rel_products'] ?? []))));
            if ($status === 'published' && trim(Text::plain(AdminController::cleanPageHtml((string)($_POST['body'] ?? '')))) === '') $err[] = 'مقالهٔ منتشرشده نمی‌تواند متن خالی داشته باشد.';
            $hero = ctype_digit(Http::post('hero_media')) && Http::post('hero_media') !== '' ? (int)Http::post('hero_media') : null;
            $heroRow = $hero ? DB::one('SELECT * FROM {p}media WHERE id = ?', [$hero]) : null;
            if ($hero && !$heroRow) $err[] = 'تصویر انتخاب‌شده در کتابخانه نیست.';
            if (!$err) {
                $names = implode('، ', array_map(fn($s) => $topics[$s]['name'], $tp));
                $row = ['title' => $title, 'excerpt' => trim(Http::post('excerpt')) ?: null, 'body_html' => AdminController::cleanPageHtml((string)($_POST['body'] ?? '')), 'status' => $status, 'author_id' => $authorId,
                    'category_names' => $names ?: null, 'source_date' => $date ?: ($a['source_date'] ?? gmdate('Y-m-d')), 'hero_media_id' => $hero, 'image_url' => $heroRow ? Catalog::mediaUrl($heroRow) : null,
                    'image_alt' => $heroRow ? ($heroRow['alt'] ?: $title) : null, 'seo_title' => trim(Http::post('seo_title')) ?: null, 'seo_description' => trim(Http::post('seo_description')) ?: null,
                    'robots' => Http::post('robots') === 'noindex' ? 'noindex' : null, 'related_product_ids' => $rel ? implode(',', $rel) : null, 'updated_at' => DB::now(), 'updated_by' => Auth::user()['id'] ?? null, 'admin_locked' => 1, 'date_flag' => null];
                try {
                    DB::tx(function () use (&$id, $a, $row, $slug, $status) {
                        if ($a) { DB::update('articles', $row + ['version' => (int)$a['version'] + 1], 'id = ?', [$id]); Pathing::move('article', $id, $slug, $a['status'] === 'published'); }
                        else { $id = DB::insert('articles', $row + ['created_at' => DB::now(), 'version' => 1]); Pathing::create('article', $id, $slug); }
                    });
                    Journal::syncArticle($id); Journal::syncAll(); Search::reindex(); Cache::bump();
                    Auth::audit($a ? 'article.update' : 'article.create', 'article', (string)$id, $status);
                    if (Http::post('act') === 'preview') { Http::redirect('/admin/articles/' . $id . '?previewed=1'); }
                    $this->flash('مقاله ذخیره شد.' . ($status === 'published' ? ' در سایت منتشر است.' : ' فعلاً پیش‌نویس است و در سایت دیده نمی‌شود.')); Http::redirect('/admin/articles/' . $id);
                } catch (\RuntimeException $e) { $err[] = $e->getMessage(); }
            }
            $a = ($a ?: []) + ['title' => $title]; $a = array_merge($a ?: [], ['title' => $title, 'excerpt' => Http::post('excerpt'), 'body_html' => (string)($_POST['body'] ?? ''), 'status' => $status, 'author_id' => $authorId, 'source_date' => $date, 'seo_title' => Http::post('seo_title'), 'seo_description' => Http::post('seo_description'), 'hero_media_id' => $hero, 'related_product_ids' => implode(',', $rel), 'category_names' => implode('،', array_map(fn($s) => $topics[$s]['name'], $tp)), 'id' => $id, 'version' => (int)Http::post('v')]);
        }
        $a = $a ?: ['title' => '', 'excerpt' => '', 'body_html' => '', 'status' => 'draft', 'author_id' => null, 'source_date' => gmdate('Y-m-d'), 'category_names' => '', 'hero_media_id' => null, 'related_product_ids' => '', 'seo_title' => '', 'seo_description' => '', 'robots' => null, 'version' => 1];
        $canon = $id ? Pathing::canonical('article', $id) : null;
        $url = $canon !== null ? Text::urlFromPath($canon) : '';
        $selTopics = []; foreach ($topics as $s => $t) if (str_contains(Search::norm((string)$a['category_names']), Search::norm($t['name']))) $selTopics[] = $s;
        $selRel = array_filter(array_map('intval', explode(',', (string)($a['related_product_ids'] ?? ''))));
        $h = ($err ? '<div class="flash err" role="alert"><ul>' . implode('', array_map(fn($x) => '<li>' . e($x) . '</li>', $err)) . '</ul></div>' : '');
        $h .= AdminUi::scope('record', 'ذخیره، فقط همین مقاله را در سایت تغییر می‌دهد. قالب مشترک مجله از «ویرایشگر سایت» تغییر می‌کند.' . ($id && Auth::can('design.page') ? ' <a href="/admin/design/rec/article:' . $id . '?tab=banner">بنر و بخش‌های اختصاصی این مقاله ←</a>' : '') . ($id ? ' · <a target="_blank" href="/admin/schema/article/' . $id . '">JSON-LD (همان خروجی عمومی) ↗</a>' : ''));
        $h .= '<form method="post" class="split" data-guard>' . $this->tok() . '<input type="hidden" name="v" value="' . (int)$a['version'] . '"><div><div class="box"><label>عنوان<input name="title" required maxlength="300" value="' . e((string)$a['title']) . '"></label>'
            . '<label>نامک (نشانی)<input name="slug" dir="ltr" value="' . e($canon !== null ? $canon : '') . '" placeholder="خالی = از عنوان ساخته می‌شود"></label>'
            . ($url ? '<p class="meta">نشانی فعلی: <bdi dir="ltr">' . e($url) . '</bdi>' . ($a['status'] === 'published' ? ' · <a target="_blank" rel="noopener" href="' . e($url) . '">مشاهده در سایت ↗</a>' : ' · <a target="_blank" rel="noopener" href="' . e($url) . '?preview=1">پیش‌نمایش خصوصی ↗</a>') . '. با تغییر نامک، نشانی قدیمی با ۳۰۱ به جدید می‌رود.</p>' : '')
            . '<label>خلاصه (در کارت‌ها و بالای مقاله)<textarea name="excerpt" rows="3" maxlength="600">' . e((string)$a['excerpt']) . '</textarea></label>'
            . self::wys('body', (string)$a['body_html'], 'متن مقاله') . '</div>'
            . '<div class="box"><h2>سئو و اشتراک‌گذاری</h2><label>عنوان سئو (خالی = عنوان مقاله)<input name="seo_title" maxlength="255" value="' . e((string)($a['seo_title'] ?? '')) . '"></label><label>توضیح متا (خالی = از خلاصه ساخته می‌شود)<textarea name="seo_description" rows="2" maxlength="500">' . e((string)($a['seo_description'] ?? '')) . '</textarea></label>'
            . '<label><input type="checkbox" name="robots" value="noindex"' . (($a['robots'] ?? '') === 'noindex' ? ' checked' : '') . '> این مقاله در موتور جست‌وجو ایندکس نشود</label></div></div>'
            . '<aside class="box"><label>وضعیت<select name="status">';
        foreach (['draft' => 'پیش‌نویس', 'published' => 'منتشر', 'archived' => 'بایگانی'] as $k => $v) $h .= '<option value="' . $k . '"' . ($a['status'] === $k ? ' selected' : '') . '>' . $v . '</option>';
        $h .= '</select></label><label>تاریخ انتشار (میلادی)<input type="date" name="date" dir="ltr" value="' . e(substr((string)$a['source_date'], 0, 10)) . '"></label><label>نویسنده<select name="author_id"><option value="">— بدون نویسندهٔ شخصی —</option>';
        foreach (DB::all('SELECT id, name FROM {p}authors ORDER BY name') as $au) $h .= '<option value="' . $au['id'] . '"' . ((int)$a['author_id'] === (int)$au['id'] ? ' selected' : '') . '>' . e($au['name']) . '</option>';
        $h .= '</select></label><fieldset><legend>موضوع</legend>';
        foreach ($topics as $s => $t) $h .= '<label><input type="checkbox" name="topics[]" value="' . e($s) . '"' . (in_array($s, $selTopics, true) ? ' checked' : '') . '> ' . e($t['name']) . '</label>';
        $h .= '</fieldset>' . $this->mediaField('hero_media', $a['hero_media_id'] ? (int)$a['hero_media_id'] : null, 'تصویر شاخص');
        $h .= '<label>محصولات مرتبط (حداکثر ۳)<select name="rel_products[]" multiple size="6">';
        foreach (DB::all("SELECT id, title FROM {p}products WHERE status = 'published' AND deleted_at IS NULL ORDER BY title LIMIT 400") as $p) $h .= '<option value="' . $p['id'] . '"' . (in_array((int)$p['id'], $selRel, true) ? ' selected' : '') . '>' . e(Text::truncate($p['title'], 60)) . '</option>';
        $h .= '</select></label><button class="btn">ذخیره</button>' . ($id ? ' <button class="btn ghost danger-text" name="act" value="delete" onclick="return confirm(\'مقاله بایگانی شود؟ از سایت خارج می‌شود.\')">بایگانی</button>' : '') . '</aside></form>';
        $this->page($id ? 'ویرایش مقاله' : 'مقالهٔ تازه', $h);
    }

    // ───────── دسته‌های مقاله ─────────
    private function topics(): void
    {
        $this->need('articles');
        if (Http::method() === 'POST') {
            $this->csrf();
            foreach ((array)($_POST['name'] ?? []) as $tid => $nm) { $nm = trim((string)$nm); if ($nm === '' || !ctype_digit((string)$tid)) continue; DB::update('topics', ['name' => mb_substr($nm, 0, 160), 'description' => trim((string)($_POST['desc'][$tid] ?? '')) ?: null, 'sort_order' => (int)($_POST['ord'][$tid] ?? 0)], 'id = ?', [(int)$tid]); }
            Journal::syncAll(); Cache::bump(); Auth::audit('topics.update', 'topic'); $this->flash('ذخیره شد.'); Http::redirect('/admin/topics');
        }
        $h = AdminUi::scope('template', 'نام، ترتیب و توضیح موضوع در خانهٔ مجله، صفحهٔ موضوع و هر مقاله‌ای که این موضوع را دارد دیده می‌شود. نشانی (slug) موضوع‌ها ثابت است.')
            . '<form method="post" data-guard>' . $this->tok() . '<table><thead><tr><th>نامک</th><th>نام</th><th>توضیح</th><th>ترتیب</th><th>مقالهٔ منتشر</th></tr></thead><tbody>';
        foreach (DB::all('SELECT t.*, (SELECT COUNT(*) FROM {p}article_topics x JOIN {p}articles a ON a.id = x.article_id WHERE x.topic_id = t.id AND a.status = \'published\') n FROM {p}topics t ORDER BY sort_order, id') as $t) $h .= '<tr><td dir="ltr"><a target="_blank" rel="noopener" href="/cat/' . e($t['slug']) . '/">' . e($t['slug']) . '</a></td><td><input name="name[' . $t['id'] . ']" value="' . e($t['name']) . '" aria-label="نام"></td><td><input name="desc[' . $t['id'] . ']" value="' . e((string)$t['description']) . '" aria-label="توضیح"></td><td><input name="ord[' . $t['id'] . ']" type="number" value="' . (int)$t['sort_order'] . '" style="width:70px" aria-label="ترتیب"></td><td>' . Text::faDigits((string)$t['n']) . '</td></tr>';
        $this->page('دسته‌های مقاله', $h . '</tbody></table><button class="btn">ذخیره</button></form>');
    }

    // ───────── نویسندگان ─────────
    private function authors(array $seg): void
    {
        $this->need('authors');
        $id = isset($seg[1]) && ctype_digit($seg[1]) ? (int)$seg[1] : 0;
        if (($seg[1] ?? '') === 'new' || $id) { $this->authorEdit($id); return; }
        $h = '<div class="tbar"><a class="btn" href="/admin/authors/new">+ نویسندهٔ تازه</a></div><table><thead><tr><th>نام</th><th>نوع</th><th>مقالهٔ منتشر</th><th>صفحهٔ عمومی</th></tr></thead><tbody>';
        foreach (DB::all("SELECT a.*, (SELECT COUNT(*) FROM {p}articles x WHERE x.author_id = a.id AND x.status = 'published') n FROM {p}authors a ORDER BY a.name") as $r) $h .= '<tr><td><a href="/admin/authors/' . $r['id'] . '">' . e($r['name']) . '</a></td><td>' . ($r['kind'] === 'organization' ? 'سازمان' : 'شخص') . '</td><td>' . Text::faDigits((string)$r['n']) . '</td><td dir="ltr"><a target="_blank" rel="noopener" href="/author/' . e($r['slug']) . '/">/author/' . e($r['slug']) . '/</a></td></tr>';
        $this->page('نویسندگان', $h . '</tbody></table>');
    }
    private function authorEdit(int $id): void
    {
        $a = $id ? DB::one('SELECT * FROM {p}authors WHERE id = ?', [$id]) : null;
        if ($id && !$a) $this->page('پیدا نشد', '<p>نویسنده وجود ندارد.</p>', 404);
        $err = [];
        if (Http::method() === 'POST') {
            $this->csrf();
            $name = trim(Http::post('name')); $slug = $a ? $a['slug'] : Pathing::slugify(Http::post('slug') ?: $name);
            $link = trim(Http::post('link_url')); $photo = ctype_digit(Http::post('photo_media')) && Http::post('photo_media') !== '' ? (int)Http::post('photo_media') : null;
            if (mb_strlen($name) < 2) $err[] = 'نام را بنویسید.';
            if (!$a && !preg_match('/^[a-z0-9\-]{2,60}$/', $slug)) $err[] = 'نامک نویسنده باید لاتین (حروف کوچک، عدد و خط تیره) باشد.';
            if (!$a && DB::val('SELECT id FROM {p}authors WHERE slug = ?', [$slug])) $err[] = 'این نامک قبلاً استفاده شده است.';
            if ($link !== '' && !preg_match('#^https://[^\s"<>]+$#', $link)) $err[] = 'پیوند باید https معتبر باشد.';
            $pm = $photo ? DB::one('SELECT * FROM {p}media WHERE id = ?', [$photo]) : null;
            if (!$err) {
                $row = ['name' => $name, 'kind' => Http::post('kind') === 'organization' ? 'organization' : 'person', 'bio' => trim(Http::post('bio')) ?: null, 'link_url' => $link ?: null, 'link_label' => trim(Http::post('link_label')) ?: null, 'photo_media_id' => $photo, 'photo' => $pm ? Catalog::mediaUrl($pm) : null];
                if ($a) DB::update('authors', $row, 'id = ?', [$id]); else $id = DB::insert('authors', $row + ['slug' => $slug, 'created_at' => DB::now()]);
                Cache::bump(); Auth::audit('author.save', 'author', (string)$id); $this->flash('ذخیره شد. در صفحهٔ نویسنده و جعبهٔ نویسندهٔ همهٔ مقاله‌هایش دیده می‌شود.'); Http::redirect('/admin/authors/' . $id);
            }
            $a = ($a ?: []) + ['slug' => $slug]; $a = array_merge($a, ['name' => $name, 'kind' => Http::post('kind'), 'bio' => Http::post('bio'), 'link_url' => $link, 'link_label' => Http::post('link_label'), 'photo_media_id' => $photo]);
        }
        $a = $a ?: ['name' => '', 'slug' => '', 'kind' => 'person', 'bio' => '', 'link_url' => '', 'link_label' => '', 'photo_media_id' => null];
        $h = ($err ? '<div class="flash err" role="alert">' . e(implode(' ', $err)) . '</div>' : '') . AdminUi::scope('template', 'تغییر نویسنده در صفحهٔ او و در هر مقاله‌ای که به او نسبت داده شده دیده می‌شود.')
            . '<form method="post" class="box" data-guard>' . $this->tok() . '<div class="grid2"><label>نام<input name="name" required value="' . e((string)$a['name']) . '"></label><label>نامک (لاتین)<input name="slug" dir="ltr" value="' . e((string)$a['slug']) . '"' . ($id ? ' readonly' : '') . '></label>'
            . '<label>نوع<select name="kind"><option value="person"' . ($a['kind'] !== 'organization' ? ' selected' : '') . '>شخص</option><option value="organization"' . ($a['kind'] === 'organization' ? ' selected' : '') . '>سازمان</option></select></label>'
            . '<label>پیوند (لینکدین، فقط https)<input name="link_url" dir="ltr" value="' . e((string)$a['link_url']) . '"></label><label>برچسب پیوند<input name="link_label" value="' . e((string)$a['link_label']) . '"></label></div>'
            . '<label>معرفی<textarea name="bio" rows="4">' . e((string)$a['bio']) . '</textarea></label>' . $this->mediaField('photo_media', $a['photo_media_id'] ? (int)$a['photo_media_id'] : null, 'عکس')
            . '<p class="meta">ایمیل نویسنده ذخیره یا نمایش داده نمی‌شود.</p><button class="btn">ذخیره</button></form>';
        $this->page($id ? 'ویرایش نویسنده' : 'نویسندهٔ تازه', $h);
    }

    // ───────── دسته‌های محصول (فقط‌خواندنی با پیوند به فهرست عمومی) ─────────
    private function categories(): void
    {
        $this->need('products');
        $h = AdminUi::scope('template', 'دسته‌ها از دادهٔ مهاجرت می‌آیند؛ نام و نشانی آن‌ها از این‌جا تغییر نمی‌کند تا ارتباط محصول‌ها قطع نشود. ظاهر صفحهٔ دسته را از «صفحه‌ساز (ورودی‌ها)» و «ویرایشگر سایت» تنظیم کنید.')
            . '<table><thead><tr><th>دسته</th><th>مسیر عمومی</th><th>محصول منتشر</th></tr></thead><tbody>';
        foreach (DB::all("SELECT c.*, (SELECT COUNT(*) FROM {p}product_category pc JOIN {p}products p ON p.id = pc.product_id AND p.status = 'published' AND p.deleted_at IS NULL WHERE pc.category_id = c.id) n FROM {p}categories c ORDER BY c.id") as $c) $h .= '<tr><td>' . e(\Ario\Plp::familyLabel($c)) . '</td><td dir="ltr">' . e((string)($c['public_path'] ?: '—')) . '</td><td>' . Text::faDigits((string)$c['n']) . '</td></tr>';
        $this->page('دسته‌های محصول', $h . '</tbody></table>');
    }

    // ───────── کتابخانهٔ رسانه ─────────
    /** @return list<array{0:string,1:string,2:string}> محل‌های استفاده از یک رسانه: [نوع، عنوان، پیوند پنل] */
    public static function usage(int $mid): array
    {
        $u = [];
        foreach (DB::all('SELECT DISTINCT p.id, p.title FROM {p}product_media pm JOIN {p}products p ON p.id = pm.product_id WHERE pm.media_id = ?', [$mid]) as $r) $u[] = ['محصول', $r['title'], '/admin/products/' . $r['id']];
        foreach (DB::all('SELECT id, name_fa FROM {p}brands WHERE logo_media_id = ?', [$mid]) as $r) $u[] = ['لوگوی برند', $r['name_fa'], '/admin/brands/' . $r['id']];
        foreach (DB::all('SELECT id, title FROM {p}articles WHERE hero_media_id = ?', [$mid]) as $r) $u[] = ['تصویر شاخص مقاله', $r['title'], '/admin/articles/' . $r['id']];
        foreach (DB::all('SELECT id, name FROM {p}authors WHERE photo_media_id = ?', [$mid]) as $r) $u[] = ['عکس نویسنده', $r['name'], '/admin/authors/' . $r['id']];
        foreach (DB::all("SELECT scope, target, kind FROM {p}design_items WHERE state = 'live' AND (data REGEXP ? OR data REGEXP ?)", ['\"(media|logo_media)\":' . $mid . '[,}]', '\"(media|logo_media)\":\"' . $mid . '\"']) as $r) $u[] = ['طراحی سایت (' . $r['kind'] . ')', $r['scope'] . ($r['target'] !== '' ? ': ' . $r['target'] : ''), '/admin/design'];
        return $u;
    }
    private function mediaLibrary(array $seg): void
    {
        $this->need('media');
        $id = isset($seg[1]) && ctype_digit($seg[1]) ? (int)$seg[1] : 0;
        if ($id) { $this->mediaOne($id); return; }
        $err = '';
        if (Http::method() === 'POST') {
            $this->csrf();
            try { $ids = Media::saveUploads('files'); foreach ($ids as $mid) { $alt = trim(Http::post('alt')); if ($alt !== '') DB::update('media', ['alt' => mb_substr($alt, 0, 255)], 'id = ?', [$mid]); } Auth::audit('media.upload', 'media', implode(',', $ids)); $this->flash(Text::faDigits((string)count($ids)) . ' فایل بارگذاری شد.'); Http::redirect(count($ids) === 1 ? '/admin/media/' . $ids[0] : '/admin/media'); }
            catch (\RuntimeException $e) { $err = $e->getMessage(); }
        }
        $q = trim(Http::get('q')); $pageNo = max(1, (int)Http::get('page', '1')); $w = 'path IS NOT NULL'; $par = [];
        if ($q !== '') { $w .= ' AND (alt LIKE ? OR title LIKE ? OR path LIKE ? OR description LIKE ?)'; $l = '%' . addcslashes($q, '%_\\') . '%'; $par = [$l, $l, $l, $l]; }
        $total = (int)DB::val("SELECT COUNT(*) FROM {p}media WHERE $w", $par);
        $rows = DB::all("SELECT * FROM {p}media WHERE $w ORDER BY id DESC LIMIT 48 OFFSET " . (($pageNo - 1) * 48), $par);
        $h = ($err ? '<p class="flash err" role="alert">' . e($err) . '</p>' : '') . '<form method="post" enctype="multipart/form-data" class="box">' . $this->tok() . '<div class="grid2"><label>بارگذاری تصویر (JPG/PNG/WebP، تا ۶ مگابایت)<input type="file" name="files[]" multiple accept="image/jpeg,image/png,image/webp" required></label><label>متن جایگزین (برای همهٔ فایل‌های این بارگذاری)<input name="alt" maxlength="255"></label></div><button class="btn">بارگذاری</button></form>';
        $h .= '<form class="filters" method="get"><input name="q" value="' . e($q) . '" placeholder="جست‌وجو در نام، متن جایگزین و توضیح" aria-label="جست‌وجو"><button>جست‌وجو</button></form><div class="mgrid">';
        foreach ($rows as $r) $h .= '<a class="mcard" href="/admin/media/' . $r['id'] . '"><img alt="" loading="lazy" src="' . e((string)Catalog::mediaUrl($r)) . '"><small>' . e($r['alt'] !== '' ? Text::truncate($r['alt'], 30) : ('#' . $r['id'])) . '</small></a>';
        $h .= '</div><p>' . Text::faDigits((string)$total) . ' فایل. ' . ($total > $pageNo * 48 ? '<a href="?page=' . ($pageNo + 1) . '&amp;q=' . urlencode($q) . '">صفحهٔ بعد ←</a>' : '') . '</p>';
        $this->page('کتابخانهٔ رسانه', $h);
    }
    private function mediaOne(int $id): void
    {
        $m = DB::one('SELECT * FROM {p}media WHERE id = ?', [$id]);
        if (!$m) $this->page('پیدا نشد', '<p>رسانه وجود ندارد.</p>', 404);
        $use = self::usage($id);
        if (Http::method() === 'POST') {
            $this->csrf(); $act = Http::post('act');
            if ($act === 'save') {
                DB::update('media', ['alt' => mb_substr(trim(Http::post('alt')), 0, 255), 'title' => mb_substr(trim(Http::post('title')), 0, 255), 'description' => mb_substr(trim(Http::post('description')), 0, 500)], 'id = ?', [$id]);
                Auth::audit('media.update', 'media', (string)$id); Cache::bump(); $this->flash('ذخیره شد. متن جایگزین در همهٔ جاهایی که این تصویر دارند به‌روز می‌شود.');
            } elseif ($act === 'replace') {
                if ($m['storage'] !== 'uploads') $this->flash('فقط فایل‌های بارگذاری‌شده از پنل قابل جایگزینی‌اند؛ فایل‌های بستهٔ طراحی دست‌نخورده می‌مانند.');
                else try {
                    $ids = Media::saveUploads('file');
                    if ($ids) {
                        $new = DB::one('SELECT * FROM {p}media WHERE id = ?', [$ids[0]]);
                        DB::update('media', ['path' => $new['path'], 'mime' => $new['mime'], 'width' => $new['width'], 'height' => $new['height'], 'sha256' => $new['sha256']], 'id = ?', [$id]);
                        DB::exec('DELETE FROM {p}media WHERE id = ?', [$ids[0]]);
                        $fresh = DB::one('SELECT * FROM {p}media WHERE id = ?', [$id]); $url = Catalog::mediaUrl($fresh);
                        DB::exec('UPDATE {p}articles SET image_url = ? WHERE hero_media_id = ?', [$url, $id]); DB::exec('UPDATE {p}authors SET photo = ? WHERE photo_media_id = ?', [$url, $id]);
                        if ($m['path'] && is_file(ARIO_ROOT . '/uploads/' . $m['path'])) @unlink(ARIO_ROOT . '/uploads/' . $m['path']);
                        Auth::audit('media.replace', 'media', (string)$id); Cache::bump(); $this->flash('فایل جایگزین شد؛ همهٔ محل‌های استفاده خودکار تصویر تازه را نشان می‌دهند.');
                    }
                } catch (\RuntimeException $e) { $this->flash($e->getMessage()); }
            } elseif ($act === 'delete') {
                if ($use) $this->flash('این رسانه در ' . Text::faDigits((string)count($use)) . ' جا استفاده شده و حذف نمی‌شود. ابتدا آن را از محل‌های استفاده بردارید یا جایگزین کنید.');
                elseif ($m['storage'] !== 'uploads') $this->flash('فایل‌های بستهٔ طراحی حذف نمی‌شوند.');
                else { DB::exec('DELETE FROM {p}media WHERE id = ?', [$id]); if ($m['path'] && is_file(ARIO_ROOT . '/uploads/' . $m['path'])) @unlink(ARIO_ROOT . '/uploads/' . $m['path']); Auth::audit('media.delete', 'media', (string)$id); $this->flash('حذف شد.'); Http::redirect('/admin/media'); }
            }
            Http::redirect('/admin/media/' . $id);
        }
        $url = (string)Catalog::mediaUrl($m);
        $h = '<div class="split"><div class="box"><img src="' . e($url) . '" alt="' . e($m['alt']) . '" style="max-width:100%;border-radius:12px"><p class="meta" dir="ltr">' . e((string)$m['path']) . ' · ' . (int)$m['width'] . '×' . (int)$m['height'] . ' · ' . e((string)$m['mime']) . '</p></div><div>'
            . '<form method="post" class="box" data-guard>' . $this->tok() . '<label>متن جایگزین (alt)<input name="alt" maxlength="255" value="' . e($m['alt']) . '"></label><label>عنوان<input name="title" maxlength="255" value="' . e((string)$m['title']) . '"></label><label>توضیح<textarea name="description" rows="2" maxlength="500">' . e((string)$m['description']) . '</textarea></label><button class="btn" name="act" value="save">ذخیره</button></form>'
            . '<form method="post" enctype="multipart/form-data" class="box">' . $this->tok() . '<label>جایگزینی فایل (JPG/PNG/WebP)<input type="file" name="file" accept="image/jpeg,image/png,image/webp" required></label><button class="btn ghost" name="act" value="replace">جایگزین کن</button></form>'
            . '<div class="box"><h2>محل‌های استفاده (' . Text::faDigits((string)count($use)) . ')</h2>';
        if ($use) { $h .= '<ul>'; foreach ($use as [$t, $title, $href]) $h .= '<li>' . e($t) . ': <a href="' . e($href) . '">' . e(Text::truncate((string)$title, 70)) . '</a></li>'; $h .= '</ul><p class="meta">تا زمانی که استفاده می‌شود، حذف مسدود است.</p>'; } else $h .= '<p class="meta">استفاده نشده است.</p>';
        $h .= '<form method="post">' . $this->tok() . '<button class="btn ghost danger-text" name="act" value="delete" onclick="return confirm(\'فایل حذف شود؟\')">حذف فایل</button></form></div></div></div>';
        $this->page('رسانه #' . $id, $h);
    }
}
