<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{AdminList, AdminUi, Auth, Cache, Catalog, DB, Http, Search, Text};

/** فهرست‌های پنل بر پایهٔ جزء مشترک AdminList: محصولات، برندها، دسته‌ها، مقالات، نویسندگان، برگه‌ها. رفتار قبلی (نشانی‌ها، مجوزها، فیلدها) دست‌نخورده است. */
final class AdminLists extends AdminController
{
    private static function media(?string $storage, ?string $path, ?string $src): ?string
    {
        return Catalog::mediaUrl($path === null && $src === null ? null : ['storage' => $storage ?? 'uploads', 'path' => $path, 'source_url' => $src]);
    }

    public function listProducts(): void
    {
        $brands = []; foreach (DB::all("SELECT id, name_fa FROM {p}brands WHERE kind = 'brand' ORDER BY name_fa") as $b) $brands[(string)$b['id']] = $b['name_fa'];
        $c = [
            'key' => 'products', 'url' => '/admin/products', 'noun' => 'محصول', 'title' => 'فهرست محصولات', 'placeholder' => 'جست‌وجو: عنوان، مدل یا شناسهٔ قدیمی',
            'from' => '{p}products p LEFT JOIN {p}brands b ON b.id = p.brand_id LEFT JOIN (SELECT product_id, MIN(media_id) mid FROM {p}product_media WHERE role = \'main\' GROUP BY product_id) pm ON pm.product_id = p.id LEFT JOIN {p}media m ON m.id = pm.mid',
            'select' => 'p.id, p.title, p.model, p.status, p.source_status, p.catalog_visibility, p.admin_locked, p.legacy_id, p.updated_at, b.name_fa brand, m.storage m_storage, m.path m_path, m.source_url m_src',
            'where' => ['p.deleted_at IS NULL'], 'search' => ['p.title', 'p.model', 'p.sku'], 'search_id' => 'p.legacy_id', 'tiebreak' => 'p.id', 'sort' => ['updated', 'desc'], 'identity' => 'title',
            'filters' => [
                'status' => ['وضعیت', ['published' => 'منتشرشده', 'draft' => 'پیش‌نویس'], 'p.status = ?'],
                'vis' => ['نمایش در کاتالوگ', ['visible' => 'قابل مشاهده', 'hidden' => 'مخفی'], 'p.catalog_visibility = ?'],
                'brand' => ['برند', $brands, 'p.brand_id = ?'],
                'mode' => ['منبع', ['manual' => 'ویرایش دستی', 'import' => 'واردشده'], fn($v) => [$v === 'manual' ? 'p.admin_locked = 1' : 'p.admin_locked = 0', []]],
                'img' => ['تصویر', ['none' => 'بدون تصویر اصلی'], fn($v) => ['m.id IS NULL', []]],
            ],
            'columns' => [
                'title' => ['label' => 'محصول', 'sort' => 'p.title', 'cell' => fn($r) => AdminUi::identity((string)$r['title'], '/admin/products/' . $r['id'], (string)$r['model'], self::media($r['m_storage'], $r['m_path'], $r['m_src']))],
                'brand' => ['label' => 'برند', 'sort' => 'b.name_fa', 'default' => true, 'cell' => fn($r) => e((string)$r['brand'] ?: '—')],
                'status' => ['label' => 'وضعیت', 'sort' => 'p.status', 'default' => true, 'cell' => fn($r) => AdminUi::badge($r['status'] === 'published' ? 'منتشرشده' : 'پیش‌نویس', $r['status'] === 'published' ? 'ok' : 'warn')],
                'vis' => ['label' => 'کاتالوگ', 'sort' => 'p.catalog_visibility', 'default' => true, 'cell' => fn($r) => $r['catalog_visibility'] === 'hidden' ? AdminUi::badge('مخفی', 'mute') : 'قابل مشاهده'],
                'mode' => ['label' => 'منبع', 'sort' => 'p.admin_locked', 'default' => true, 'cell' => fn($r) => $r['admin_locked'] ? 'ویرایش دستی' : 'واردشده'],
                'updated' => ['label' => 'آخرین تغییر', 'sort' => 'p.updated_at', 'default' => true, 'cell' => fn($r) => '<bdi dir="ltr">' . e(substr((string)$r['updated_at'], 0, 10)) . '</bdi>'],
                'legacy' => ['label' => 'شناسهٔ قدیمی', 'sort' => 'p.legacy_id', 'cell' => fn($r) => '<bdi dir="ltr">' . (int)$r['legacy_id'] . '</bdi>'],
                'src' => ['label' => 'وضعیت منبع', 'sort' => 'p.source_status', 'cell' => fn($r) => '<bdi dir="ltr">' . e((string)$r['source_status']) . '</bdi>'],
            ],
            'bulk' => ['publish' => ['انتشار', 'products'], 'draft' => ['بازگرداندن به پیش‌نویس', 'products'], 'hide' => ['مخفی‌کردن از کاتالوگ', 'products'], 'show' => ['نمایش در کاتالوگ', 'products']],
            'undo' => ['snap' => function (string $act, array $ids): array { $in = implode(',', array_fill(0, count($ids), '?')); return DB::all("SELECT id, status, catalog_visibility, admin_locked FROM {p}products WHERE id IN ($in)", $ids); },
                'restore' => function (array $snap): int { $n = 0; foreach ($snap as $r) $n += DB::exec('UPDATE {p}products SET status = ?, catalog_visibility = ?, admin_locked = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [$r['status'], $r['catalog_visibility'], $r['admin_locked'], $r['id']]); Cache::bump(); Search::reindex(); return $n; }],
            'menu' => function ($r) { $u = Catalog::productUrl((int)$r['id']); $m = [['ویرایش', '/admin/products/' . $r['id']]]; if ($u) $m[] = ['مشاهدهٔ صفحه', $u . ($r['status'] === 'draft' ? '?preview=1' : ''), true]; $m[] = ['JSON-LD (خروجی عمومی)', '/admin/schema/product/' . $r['id'], true]; return $m; },
            'empty' => 'هنوز محصولی ثبت نشده است.',
        ];
        if (Http::method() === 'POST') AdminList::bulk($c, function (string $act, array $ids): int {
            $n = 0; $in = implode(',', array_fill(0, count($ids), '?'));
            $set = match ($act) { 'publish' => "status = 'published', published_at = COALESCE(published_at, UTC_TIMESTAMP())", 'draft' => "status = 'draft'", 'hide' => "catalog_visibility = 'hidden'", default => "catalog_visibility = 'visible'" };
            $n = DB::exec("UPDATE {p}products SET $set, admin_locked = 1, updated_at = UTC_TIMESTAMP() WHERE deleted_at IS NULL AND id IN ($in)", $ids);
            Cache::bump(); Search::reindex(); return $n;
        });
        $this->need('products');
        AdminUi::$actions = '<a class="btn primary" href="/admin/products/new">+ محصول تازه</a>';
        $this->page('محصولات', AdminList::render($c));
    }

    public function listBrands(): void
    {
        $c = [
            'key' => 'brands', 'url' => '/admin/brands', 'noun' => 'برند', 'title' => 'فهرست برندها', 'placeholder' => 'جست‌وجو: نام فارسی یا لاتین',
            'from' => '{p}brands b LEFT JOIN {p}brands g ON g.id = b.parent_id LEFT JOIN {p}media m ON m.id = b.logo_media_id',
            'select' => 'b.id, b.name_fa, b.name_latin, b.kind, b.slug, b.filter_value, g.name_fa grp, m.storage m_storage, m.path m_path, m.source_url m_src, (SELECT COUNT(*) FROM {p}products p WHERE p.brand_id = b.id AND p.deleted_at IS NULL) n',
            'where' => ['1=1'], 'search' => ['b.name_fa', 'b.name_latin', 'b.slug'], 'tiebreak' => 'b.id', 'sort' => ['name', 'asc'], 'identity' => 'name',
            'filters' => ['kind' => ['نوع', ['brand' => 'برند', 'group' => 'گروه (چتر)'], 'b.kind = ?'], 'logo' => ['لوگو', ['none' => 'بدون لوگو'], fn($v) => ['m.id IS NULL', []]]],
            'columns' => [
                'name' => ['label' => 'برند', 'sort' => 'b.name_fa', 'cell' => fn($r) => AdminUi::identity((string)$r['name_fa'], '/admin/brands/' . $r['id'], (string)$r['name_latin'], self::media($r['m_storage'], $r['m_path'], $r['m_src']))],
                'latin' => ['label' => 'نام لاتین', 'sort' => 'b.name_latin', 'default' => true, 'cell' => fn($r) => '<bdi dir="ltr">' . e((string)$r['name_latin']) . '</bdi>'],
                'kind' => ['label' => 'نوع', 'sort' => 'b.kind', 'default' => true, 'cell' => fn($r) => AdminUi::badge($r['kind'] === 'group' ? 'گروه' : 'برند', $r['kind'] === 'group' ? 'warn' : '')],
                'grp' => ['label' => 'گروه مادر', 'sort' => 'g.name_fa', 'default' => true, 'cell' => fn($r) => e((string)$r['grp'] ?: '—')],
                'n' => ['label' => 'محصولات', 'sort' => 'n', 'default' => true, 'cell' => fn($r) => Text::faDigits((string)$r['n'])],
                'fv' => ['label' => 'مقدار filter_brand قدیم', 'sort' => 'b.filter_value', 'cell' => fn($r) => '<bdi dir="ltr">' . e((string)($r['filter_value'] ?? '— تأییدنشده')) . '</bdi>'],
            ],
            'menu' => fn($r) => [['ویرایش', '/admin/brands/' . $r['id']], ['محصولات این برند در پنل', '/admin/products?brand=' . $r['id']]],
            'empty' => 'هنوز برندی ثبت نشده است.',
        ];
        $this->page('برندها', AdminList::render($c));
    }

    public function listCategories(): void
    {
        $this->need('products');
        $c = [
            'key' => 'categories', 'url' => '/admin/categories', 'noun' => 'دسته', 'title' => 'فهرست دسته‌های محصول', 'placeholder' => 'جست‌وجو: نام دسته یا مسیر',
            'from' => '{p}categories c', 'select' => 'c.id, c.name, c.display_name, c.public_path, c.industry, c.parent_id, c.sort_order, (SELECT COUNT(*) FROM {p}product_category pc JOIN {p}products p ON p.id = pc.product_id AND p.status = \'published\' AND p.deleted_at IS NULL WHERE pc.category_id = c.id) n',
            'where' => ['1=1'], 'search' => ['c.name', 'c.display_name', 'c.public_path'], 'tiebreak' => 'c.id', 'sort' => ['id', 'asc'], 'identity' => 'name',
            'filters' => ['ind' => ['صنعت', ['wood' => 'چوب', 'metal' => 'فلز', 'other' => 'سایر'], 'c.industry = ?'], 'pub' => ['مسیر عمومی', ['yes' => 'دارد', 'no' => 'ندارد'], fn($v) => [$v === 'yes' ? 'c.public_path IS NOT NULL' : 'c.public_path IS NULL', []]]],
            'columns' => [
                'name' => ['label' => 'دسته', 'sort' => 'c.name', 'cell' => fn($r) => AdminUi::identity(\Ario\Plp::familyLabel($r), $r['public_path'] ? $r['public_path'] : '/admin/categories', (string)($r['public_path'] ?: ''))],
                'id' => ['label' => 'شناسه', 'sort' => 'c.id', 'cell' => fn($r) => Text::faDigits((string)$r['id'])],
                'path' => ['label' => 'مسیر عمومی', 'sort' => 'c.public_path', 'default' => true, 'cell' => fn($r) => '<bdi dir="ltr">' . e((string)($r['public_path'] ?: '—')) . '</bdi>'],
                'industry' => ['label' => 'صنعت', 'sort' => 'c.industry', 'default' => true, 'cell' => fn($r) => e((string)($r['industry'] ?: '—'))],
                'n' => ['label' => 'محصول منتشر', 'sort' => 'n', 'default' => true, 'cell' => fn($r) => Text::faDigits((string)$r['n'])],
            ],
            'menu' => fn($r) => array_values(array_filter([$r['public_path'] ? ['مشاهدهٔ صفحهٔ دسته', $r['public_path'], true] : null, ['محصولات در پنل', '/admin/products'], Auth::can('design.page') ? ['بنر و بخش‌های این دسته', '/admin/design/rec/category:' . $r['id'] . '?tab=banner'] : null])),
            'empty' => 'دسته‌ای ثبت نشده است.',
        ];
        $h = AdminUi::scope('template', 'دسته‌ها از دادهٔ مهاجرت می‌آیند؛ نام و نشانی آن‌ها از این‌جا تغییر نمی‌کند تا ارتباط محصول‌ها قطع نشود. ظاهر صفحهٔ دسته را از «صفحه‌ساز (ورودی‌ها)» و «ویرایشگر سایت» تنظیم کنید.');
        $this->page('دسته‌های محصول', $h . AdminList::render($c));
    }

    public function listArticles(): void
    {
        $authors = []; foreach (DB::all('SELECT id, name FROM {p}authors ORDER BY name') as $a) $authors[(string)$a['id']] = $a['name'];
        $c = [
            'key' => 'articles', 'url' => '/admin/articles', 'noun' => 'مقاله', 'title' => 'فهرست مقاله‌ها', 'placeholder' => 'جست‌وجوی عنوان',
            'from' => '{p}articles a LEFT JOIN {p}authors au ON au.id = a.author_id LEFT JOIN {p}media m ON m.id = a.hero_media_id',
            'select' => 'a.id, a.title, (SELECT path_raw FROM {p}permalinks WHERE target_type = \'article\' AND target_id = a.id AND is_canonical = 1 LIMIT 1) slug, a.status, a.published_at, a.updated_at, a.category_names, au.name author, m.storage m_storage, m.path m_path, m.source_url m_src, (SELECT COUNT(*) FROM {p}comments c WHERE c.target_type = \'article\' AND c.target_id = a.id AND c.status = \'approved\') cc',
            'where' => ['1=1'], 'search' => ['a.title', 'a.author_name'], 'tiebreak' => 'a.id', 'sort' => ['updated', 'desc'], 'identity' => 'title',
            'filters' => ['status' => ['وضعیت', ['published' => 'منتشر', 'draft' => 'پیش‌نویس', 'archived' => 'بایگانی'], 'a.status = ?'], 'author' => ['نویسنده', $authors, 'a.author_id = ?']],
            'columns' => [
                'title' => ['label' => 'مقاله', 'sort' => 'a.title', 'cell' => fn($r) => AdminUi::identity((string)$r['title'], '/admin/articles/' . $r['id'], (string)($r['slug'] ?? ''), self::media($r['m_storage'], $r['m_path'], $r['m_src']))],
                'author' => ['label' => 'نویسنده', 'sort' => 'au.name', 'default' => true, 'cell' => fn($r) => e((string)$r['author'] ?: '—')],
                'topic' => ['label' => 'موضوع', 'default' => true, 'cell' => fn($r) => e(Text::truncate((string)$r['category_names'], 40))],
                'pub' => ['label' => 'تاریخ انتشار', 'sort' => 'a.published_at', 'default' => true, 'cell' => fn($r) => '<bdi dir="ltr">' . e($r['published_at'] ? substr((string)$r['published_at'], 0, 10) : '—') . '</bdi>'],
                'cc' => ['label' => 'دیدگاه تأییدشده', 'sort' => 'cc', 'default' => true, 'cell' => fn($r) => Text::faDigits((string)$r['cc'])],
                'status' => ['label' => 'وضعیت', 'sort' => 'a.status', 'default' => true, 'cell' => fn($r) => AdminUi::badge(['published' => 'منتشر', 'draft' => 'پیش‌نویس', 'archived' => 'بایگانی'][$r['status']] ?? $r['status'], $r['status'] === 'published' ? 'ok' : ($r['status'] === 'draft' ? 'warn' : 'mute'))],
                'updated' => ['label' => 'آخرین تغییر', 'sort' => 'a.updated_at', 'cell' => fn($r) => '<bdi dir="ltr">' . e(substr((string)$r['updated_at'], 0, 10)) . '</bdi>'],
            ],
            'bulk' => ['publish' => ['انتشار', 'articles'], 'draft' => ['بازگرداندن به پیش‌نویس', 'articles'], 'archive' => ['بایگانی', 'articles']],
            'menu' => fn($r) => [['ویرایش', '/admin/articles/' . $r['id']], ['JSON-LD (خروجی عمومی)', '/admin/schema/article/' . $r['id'], true]],
            'undo' => ['snap' => function (string $act, array $ids): array { $in = implode(',', array_fill(0, count($ids), '?')); return DB::all("SELECT id, status, published_at, admin_locked FROM {p}articles WHERE id IN ($in)", $ids); },
                'restore' => function (array $snap): int { $n = 0; foreach ($snap as $r) $n += DB::exec('UPDATE {p}articles SET status = ?, published_at = ?, admin_locked = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [$r['status'], $r['published_at'], $r['admin_locked'], $r['id']]); \Ario\Journal::syncAll(); Cache::bump(); Search::reindex(); return $n; }],
            'empty' => 'هنوز مقاله‌ای ثبت نشده است.',
        ];
        if (Http::method() === 'POST') AdminList::bulk($c, function (string $act, array $ids): int {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $set = match ($act) { 'publish' => "status = 'published', published_at = COALESCE(published_at, UTC_TIMESTAMP())", 'draft' => "status = 'draft'", default => "status = 'archived'" };
            $n = DB::exec("UPDATE {p}articles SET $set, updated_at = UTC_TIMESTAMP(), admin_locked = 1 WHERE deleted_at IS NULL AND id IN ($in)", $ids);
            \Ario\Journal::syncAll(); Cache::bump(); Search::reindex(); return $n;
        });
        AdminUi::$actions = '<a class="btn primary" href="/admin/articles/new">+ مقالهٔ تازه</a>';
        $this->page('مقالات', AdminList::render($c));
    }

    public function listAuthors(): void
    {
        $c = [
            'key' => 'authors', 'url' => '/admin/authors', 'noun' => 'نویسنده', 'title' => 'فهرست نویسندگان', 'placeholder' => 'جست‌وجوی نام',
            'from' => '{p}authors a LEFT JOIN {p}media m ON m.id = a.photo_media_id',
            'select' => 'a.id, a.name, a.slug, a.kind, m.storage m_storage, m.path m_path, m.source_url m_src, (SELECT COUNT(*) FROM {p}articles x WHERE x.author_id = a.id AND x.status = \'published\') n',
            'where' => ['1=1'], 'search' => ['a.name', 'a.slug'], 'tiebreak' => 'a.id', 'sort' => ['name', 'asc'], 'identity' => 'name',
            'filters' => ['kind' => ['نوع', ['person' => 'شخص', 'organization' => 'سازمان'], 'a.kind = ?'], 'art' => ['مقاله', ['none' => 'بدون مقالهٔ منتشر'], fn($v) => ['(SELECT COUNT(*) FROM {p}articles x WHERE x.author_id = a.id AND x.status = \'published\') = 0', []]]],
            'columns' => [
                'name' => ['label' => 'نویسنده', 'sort' => 'a.name', 'cell' => fn($r) => AdminUi::identity((string)$r['name'], '/admin/authors/' . $r['id'], '/author/' . $r['slug'] . '/', self::media($r['m_storage'], $r['m_path'], $r['m_src']))],
                'kind' => ['label' => 'نوع', 'sort' => 'a.kind', 'default' => true, 'cell' => fn($r) => AdminUi::badge($r['kind'] === 'organization' ? 'سازمان' : 'شخص', 'mute')],
                'n' => ['label' => 'مقالهٔ منتشر', 'sort' => 'n', 'default' => true, 'cell' => fn($r) => Text::faDigits((string)$r['n'])],
                'view' => ['label' => 'صفحهٔ عمومی', 'default' => true, 'cell' => fn($r) => '<a class="btn" target="_blank" rel="noopener" href="/author/' . e($r['slug']) . '/">مشاهدهٔ صفحه ↗</a>'],
            ],
            'menu' => fn($r) => [['ویرایش', '/admin/authors/' . $r['id']], ['مشاهدهٔ صفحه', '/author/' . $r['slug'] . '/', true], ['مقالات این نویسنده در پنل', '/admin/articles?author=' . $r['id']]],
            'empty' => 'هنوز نویسنده‌ای ثبت نشده است.',
        ];
        AdminUi::$actions = '<a class="btn primary" href="/admin/authors/new">+ نویسندهٔ تازه</a>';
        $this->page('نویسندگان', AdminList::render($c));
    }

    public function listReview(): void
    {
        $codes = []; foreach (DB::all('SELECT code, COUNT(*) c FROM {p}review_flags GROUP BY code ORDER BY code') as $r) $codes[$r['code']] = $r['code'] . ' (' . Text::faDigits((string)$r['c']) . ')';
        $c = [
            'key' => 'review', 'url' => '/admin/review', 'noun' => 'مورد', 'title' => 'موارد برای بازبینی', 'placeholder' => 'جست‌وجو در توضیح یا شناسه',
            'from' => '{p}review_flags f LEFT JOIN {p}products p ON f.entity_type = \'product\' AND p.legacy_id = f.entity_id',
            'select' => 'f.id, f.code, f.entity_type, f.entity_id, f.detail, f.resolved, p.title, p.id pid',
            'where' => ['1=1'], 'search' => ['f.detail', 'f.entity_id', 'p.title'], 'tiebreak' => 'f.id', 'sort' => ['status', 'asc'], 'identity' => 'what',
            'filters' => ['state' => ['وضعیت', ['0' => 'باز', '1' => 'رفع‌شده'], 'f.resolved = ?'], 'code' => ['نوع', $codes, 'f.code = ?']],
            'columns' => [
                'what' => ['label' => 'موجودیت', 'sort' => 'p.title', 'cell' => fn($r) => $r['pid'] ? AdminUi::identity((string)$r['title'], '/admin/products/' . (int)$r['pid'], '#' . $r['entity_id']) : e($r['entity_type'] . ' #' . $r['entity_id'])],
                'code' => ['label' => 'نوع', 'sort' => 'f.code', 'default' => true, 'cell' => fn($r) => '<bdi dir="ltr">' . e((string)$r['code']) . '</bdi>'],
                'detail' => ['label' => 'توضیح', 'default' => true, 'cell' => fn($r) => e(Text::truncate((string)$r['detail'], 160))],
                'status' => ['label' => 'وضعیت', 'sort' => 'f.resolved', 'default' => true, 'cell' => fn($r) => AdminUi::badge($r['resolved'] ? 'رفع‌شده' : 'باز', $r['resolved'] ? 'ok' : 'warn')],
            ],
            'bulk' => ['resolve' => ['علامت‌گذاری «رفع‌شده»', 'products'], 'reopen' => ['بازگشایی', 'products']],
            'menu' => fn($r) => array_values(array_filter([$r['pid'] ? ['ویرایش محصول', '/admin/products/' . (int)$r['pid']] : null])),
            'undo' => ['snap' => function (string $act, array $ids): array { $in = implode(',', array_fill(0, count($ids), '?')); return DB::all("SELECT id, resolved FROM {p}review_flags WHERE id IN ($in)", $ids); },
                'restore' => function (array $snap): int { $n = 0; foreach ($snap as $r) $n += DB::exec('UPDATE {p}review_flags SET resolved = ? WHERE id = ?', [$r['resolved'], $r['id']]); return $n; }],
            'empty' => 'موردی برای بازبینی نیست.',
        ];
        if (Http::method() === 'POST' && Http::post('bulk') === '') {          // رفع/بازگشایی تکی (فرم قدیمی)
            $this->csrf(); DB::update('review_flags', ['resolved' => Http::post('resolve') === '1' ? 1 : 0], 'id = ?', [(int)Http::post('id')]); Auth::audit('review.update', 'flag', Http::post('id')); Http::redirect('/admin/review?back=1');
        }
        if (Http::method() === 'POST') AdminList::bulk($c, function (string $act, array $ids): int {
            $in = implode(',', array_fill(0, count($ids), '?')); $n = DB::exec("UPDATE {p}review_flags SET resolved = " . ($act === 'resolve' ? 1 : 0) . " WHERE id IN ($in)", $ids); return $n;
        });
        $this->page('موارد برای بازبینی', AdminList::render($c));
    }
}
