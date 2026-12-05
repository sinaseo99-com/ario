<?php
declare(strict_types=1);
namespace Ario;

/**
 * صفحه‌های ورود (صنعت چوب/فلز، برند، دسته) از بلوک‌های ساختاریافته و قابل‌ویرایش در پنل.
 * هر بلوک: شمای داده، اعتبارسنجی هنگام ذخیره، خروجی SSR با همان کلاس‌های طرح.
 * محصولات/برندها/خانواده‌ها از رکورد اصلی خوانده می‌شوند؛ هیچ رابطه‌ای ساخته نمی‌شود که در CMS تأیید نشده باشد.
 */
final class Landing
{
    /** نوع بلوک → [برچسب، شما]. نوع فیلد: text|textarea|lines|url|image|select:a,b|int|list(items) */
    public const SCHEMA = [
        'folio' => ['هیروی صفحه', ['variant' => 'select:wood,steel,brand', 'kicker' => 'text', 'title' => 'text', 'title_latin' => 'text', 'text' => 'textarea', 'cta_label' => 'text', 'cta_url' => 'url', 'image' => 'image', 'image_alt' => 'text', 'brandmark' => 'image']],
        'jumps' => ['دسترسی سریع (خودکار از بلوک‌های دارای عنوان پرش)', []],
        'routes' => ['مسیرهای انتخاب (کارت تصویری)', ['title' => 'text', 'items' => ['list', ['title' => 'text', 'url' => 'url', 'image' => 'image']]]],
        'families' => ['خانواده‌های محصول (خودکار از دسته‌های دارای مسیر تأییدشده)', ['title' => 'text', 'limit' => 'int']],
        'products' => ['ردیف محصولات (کروسل)', ['title' => 'text', 'more_label' => 'text', 'more_url' => 'url', 'source' => 'select:showcase,industry,brand,manual', 'industry' => 'select:wood,metal', 'brand_slug' => 'text', 'manual_ids' => 'text', 'limit' => 'int']],
        'brands' => ['برندهای مرتبط', ['title' => 'text', 'mode' => 'select:auto,manual', 'slugs' => 'text']],
        'plp' => ['فهرست محصولات با فیلتر (محدود به همین برند/دسته)', ['title' => 'text']],
        'subcategories' => ['زیردسته‌ها (خودکار، فقط اگر وجود دارد)', ['title' => 'text']],
        'guide' => ['راهنمای انتخاب (تمام‌عرض، تاشو)', ['title' => 'text', 'paragraphs' => 'lines', 'peek' => 'text', 'sections' => ['list', ['heading' => 'text', 'text' => 'textarea']]]],
        'faq' => ['پرسش‌های متداول (تمام‌عرض)', ['title' => 'text', 'items' => ['list', ['q' => 'text', 'a' => 'textarea']], 'links' => ['list', ['label' => 'text', 'url' => 'url']]]],
        'metalstory' => ['نوار معرفی فلز', ['kicker' => 'text', 'title' => 'text', 'text' => 'text', 'image' => 'image', 'image_alt' => 'text']],
        'reading' => ['دو ستون اطلاعات', ['columns' => ['list', ['title' => 'text', 'text' => 'textarea', 'link_label' => 'text', 'link_url' => 'url']]]],
        'documents' => ['مدارک و رسانه معتبر', ['title' => 'text', 'items' => ['list', ['kind' => 'select:pdf,video,link', 'title' => 'text', 'url' => 'url', 'source' => 'text']]]],
        'consult' => ['فرم مشاوره (ثبت واقعی درخواست)', ['title' => 'text', 'intro' => 'textarea', 'industry' => 'select:wood,metal', 'note_label' => 'text']],
        'tiles' => ['کاشی‌های مسیر (پیوندهای منتخب)', ['title' => 'text', 'items' => ['list', ['kicker' => 'text', 'title' => 'text', 'text' => 'text', 'url' => 'url', 'glyph' => 'select:grid,book,layers,compare,service']]]],
        'paths' => ['مسیرهای کاری (کارت‌های صنعت)', ['title' => 'text', 'items' => ['list', ['glyph' => 'select:grid,book,layers,compare,service,document,location', 'title' => 'text', 'text' => 'text', 'label' => 'text', 'url' => 'url']]]],
        'famrail' => ['ریل خانواده‌ها (خودکار از محصولات همین صفحه)', ['title' => 'text']],
        'branddir' => ['برندهای همین مجموعه (خودکار)', ['title' => 'text']],
        'quicktable' => ['نگاه سریع به سه مدل (خودکار از مشخصات ثبت‌شده)', ['title' => 'text']],
        'html' => ['HTML آزاد (فقط مدیر؛ script/iframe حذف می‌شود)', ['html' => 'textarea']],
    ];

    public static function defaultData(string $type): array
    {
        $d = [];
        foreach (self::SCHEMA[$type][1] as $k => $t) $d[$k] = is_array($t) ? [] : '';
        if ($type === 'products') { $d['source'] = 'showcase'; $d['industry'] = 'wood'; $d['limit'] = 8; }
        if ($type === 'families') $d['limit'] = 12;
        if ($type === 'consult') $d['industry'] = 'wood';
        $d['anchor'] = ''; $d['jump'] = '';
        return $d;
    }

    // ───────── اعتبارسنجی/پاک‌سازی ورودی بلوک ─────────
    public static function cleanUrl(string $u): string
    {
        $u = trim($u);
        if ($u === '' || str_starts_with($u, '/') || str_starts_with($u, '#') || preg_match('#^(https?://|tel:|mailto:)#i', $u)) return $u;
        return '';
    }
    public static function cleanImage(string $p): string
    {
        $p = trim($p);
        if ($p === '') return '';
        if (preg_match('#^(assets|uploads)/[A-Za-z0-9_./\-]+$#', $p) && !str_contains($p, '..')) return $p;
        if (preg_match('#^https://ario\.co/[^\s"<>]+$#', $p)) return $p;
        return '';
    }
    /** @return array{0:array,1:list<string>} [داده پاک‌شده، خطاها] */
    public static function sanitize(string $type, array $in): array
    {
        $errors = []; $out = [];
        $walk = function (array $schema, array $src) use (&$walk, &$errors, $type): array {
            $o = [];
            foreach ($schema as $k => $t) {
                $v = $src[$k] ?? null;
                if (is_array($t)) {                                           // list
                    $rows = [];
                    foreach ((array)$v as $r) {
                        if (!is_array($r)) continue;
                        $clean = $walk($t[1], $r);
                        if (array_filter($clean, fn($x) => $x !== '' && $x !== [])) $rows[] = $clean;
                    }
                    $o[$k] = $rows; continue;
                }
                $v = is_string($v) ? trim($v) : '';
                switch (true) {
                    case $t === 'url': $c = self::cleanUrl($v); if ($v !== '' && $c === '') $errors[] = 'آدرس نامعتبر در «' . $k . '»'; $o[$k] = $c; break;
                    case $t === 'image': $c = self::cleanImage($v); if ($v !== '' && $c === '') $errors[] = 'مسیر تصویر نامعتبر در «' . $k . '» (assets/…، uploads/… یا https://ario.co/…)'; $o[$k] = $c; break;
                    case $t === 'int': $o[$k] = max(1, min(48, (int)$v ?: 8)); break;
                    case $t === 'lines': $o[$k] = $v; break;
                    case str_starts_with($t, 'select:'): $o[$k] = in_array($v, explode(',', substr($t, 7)), true) ? $v : explode(',', substr($t, 7))[0]; break;
                    case $t === 'textarea' && $k === 'html': $o[$k] = preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\')/i', '', preg_replace('#<(script|iframe|object|embed|form)\b.*?</\1>#is', '', $v) ?? $v) ?? $v; break;
                    default: $o[$k] = mb_substr($v, 0, 8000);
                }
            }
            return $o;
        };
        $out = $walk(self::SCHEMA[$type][1], $in);
        $anchor = preg_replace('/[^a-z0-9\-]/', '', strtolower((string)($in['anchor'] ?? '')));
        $out['anchor'] = $anchor; $out['jump'] = mb_substr(trim((string)($in['jump'] ?? '')), 0, 60);
        return [$out, $errors];
    }

    // ───────── رندر ─────────

    /** @param array<string,mixed> $ctx page, scope(?list<int>), base, keep, preview */
    public static function render(array $blocks, array $ctx): string
    {
        $jumps = [];
        foreach ($blocks as $b) { $d = $b['data']; if (!empty($d['jump'])) $jumps[] = [$d['anchor'] ?: ('sec-' . $b['id']), $d['jump']]; }
        $h = '';
        foreach ($blocks as $b) {
            $d = $b['data']; $id = $d['anchor'] ?: ('sec-' . $b['id']);
            $h .= match ($b['type']) {
                'folio' => self::folio($d),
                'jumps' => self::jumpsNav($jumps, $ctx),
                'routes' => self::routes($d, $id),
                'families' => self::families($d, $id),
                'products' => self::products($d, $id),
                'brands' => self::brands($d, $id),
                'plp' => self::plp($d, $id, $ctx),
                'subcategories' => self::subcategories($d, $id, $ctx),
                'guide' => self::guide($d, $id),
                'faq' => self::faq($d, $id),
                'metalstory' => self::metalstory($d, $id),
                'reading' => self::reading($d, $id),
                'documents' => self::documents($d, $id),
                'consult' => self::consult($d, $id),
                'tiles' => self::tiles($d, $id),
                'paths' => self::paths($d, $id),
                'famrail' => self::famrail($d, $id, $ctx),
                'branddir' => self::branddir($d, $id, $ctx),
                'quicktable' => self::quicktable($d, $id, $ctx),
                'html' => '<section id="' . e($id) . '">' . Tpl::fill((string)$d['html']) . '</section>',
                default => '',
            };
        }
        return $h;
    }

    public static function imgUrl(string $p): string
    {
        if ($p === '') return '';
        if (str_starts_with($p, 'https://')) return $p;
        return '/' . $p;
    }
    private static function folio(array $d): string
    {
        $v = $d['variant'] ?? 'wood';
        $h = '<div class="folio' . ($v === 'steel' ? ' steel' : ($v === 'brand' ? ' brandfolio' : '')) . '"><div class="folio-copy">' . ($d['kicker'] ? '<span>' . e($d['kicker']) . '</span>' : '')
            . '<h1>' . e($d['title']) . ($d['title_latin'] ? ' <bdi>' . e($d['title_latin']) . '</bdi>' : '') . '</h1>' . ($d['text'] ? '<p>' . e($d['text']) . '</p>' : '');
        if ($d['cta_label'] && $d['cta_url']) $h .= '<a href="' . Tpl::fill(e($d['cta_url'])) . '">' . Tpl::fill(e($d['cta_label'])) . '</a>';
        if ($d['brandmark']) $h .= '<img alt="' . e($d['title_latin'] ?: $d['title']) . '" class="brandmark" src="' . e(self::imgUrl($d['brandmark'])) . '">';
        $h .= '</div>';
        if ($d['image']) $h .= '<div class="folio-photo"><img alt="' . e($d['image_alt'] ?: $d['title']) . '" src="' . e(self::imgUrl($d['image'])) . '" onerror="' . Catalog::ONERROR . '"></div>';
        return $h . '</div>';
    }
    private static function jumpsNav(array $jumps, array $ctx): string
    {
        if (!$jumps) return '';
        $h = '<nav aria-label="دسترسی سریع در این صفحه" class="guide-jumps">';
        foreach ($jumps as [$id, $l]) $h .= '<a href="#' . e($id) . '">' . e($l) . '</a>';
        return $h . '</nav>';
    }
    private static function routes(array $d, string $id): string
    {
        if (empty($d['items'])) return '';
        $h = '<section id="' . e($id) . '"><div class="line"><h2>' . e($d['title']) . '</h2></div><div class="routes">';
        foreach ($d['items'] as $it) $h .= '<a href="' . e($it['url']) . '">' . ($it['image'] ? '<img alt="' . e($it['title']) . '" src="' . e(self::imgUrl($it['image'])) . '">' : '') . '<b>' . e($it['title']) . '</b><span aria-hidden="true">←</span></a>';
        return Links::localize($h . '</div></section>');
    }
    /** خانواده‌ها فقط از دسته‌هایی که مسیر عمومی تأییدشده دارند */
    private static function families(array $d, string $id): string
    {
        $idx = Plp::index(); $byFam = [];
        foreach ($idx as $r) if ($r['family'] !== '') { $byFam[$r['family']]['n'] = ($byFam[$r['family']]['n'] ?? 0) + 1; if (!isset($byFam[$r['family']]['img']) && ($img = Catalog::mediaUrl(Catalog::cardImage($r['id'])))) $byFam[$r['family']]['img'] = $img; }
        $cards = [];
        foreach (DB::all('SELECT * FROM {p}categories WHERE public_path IS NOT NULL ORDER BY id') as $c) {
            $label = Plp::familyLabel($c);
            if (isset($cards[$label]) || empty($byFam[$label])) continue;
            $cards[$label] = ['label' => $label, 'url' => '/' . trim($c['public_path'], '/') . '/', 'n' => $byFam[$label]['n'], 'img' => $byFam[$label]['img'] ?? null];
        }
        if (!$cards) return '';
        $h = '<section id="' . e($id) . '"><div class="line"><h2>' . e($d['title'] ?: 'خانواده‌های محصول') . '</h2></div><div class="routes">';
        foreach (array_slice($cards, 0, (int)($d['limit'] ?: 12)) as $c) $h .= '<a href="' . e($c['url']) . '">' . ($c['img'] ? '<img alt="' . e($c['label']) . '" loading="lazy" src="' . e($c['img']) . '" onerror="this.remove()">' : '') . '<b>' . e($c['label']) . '</b><small>' . e(Text::faDigits((string)$c['n'])) . ' محصول</small><span aria-hidden="true">←</span></a>';
        return $h . '</div></section>';
    }
    /** @return list<int> */
    public static function productIds(array $d): array
    {
        $limit = (int)($d['limit'] ?: 8); $src = $d['source'] ?? 'showcase';
        if ($src === 'manual') return array_slice(array_values(array_filter(array_map('intval', explode(',', (string)$d['manual_ids'])))), 0, $limit);
        $w = Catalog::LIST_WHERE; $par = [];
        if ($src === 'brand') { $b = DB::one('SELECT id FROM {p}brands WHERE slug = ?', [(string)$d['brand_slug']]); if (!$b) return []; $w .= ' AND p.brand_id = ?'; $par[] = $b['id']; }
        if ($src === 'industry') { $w .= ' AND p.industry = ?'; $par[] = (string)($d['industry'] ?: 'wood'); }
        if ($src === 'showcase') { $w .= ' AND p.home_showcase = 1 AND p.industry = ?'; $par[] = (string)($d['industry'] ?: 'wood'); }
        return array_map('intval', array_column(DB::all('SELECT p.id FROM {p}products p WHERE ' . $w . ' ORDER BY p.home_showcase DESC, p.home_order, p.id LIMIT ' . $limit, $par), 'id'));
    }
    private static function products(array $d, string $id): string
    {
        $idx = Plp::index(); $cards = '';
        foreach (self::productIds($d) as $pid) if (isset($idx[$pid])) $cards .= Plp::card($idx[$pid]);
        if ($cards === '') return '';
        return '<section id="' . e($id) . '"><div class="line"><h2>' . e($d['title']) . '</h2>' . ($d['more_url'] ? '<a href="' . e($d['more_url']) . '">' . e($d['more_label'] ?: 'مشاهده همه ←') . '</a>' : '') . '</div><div class="units">' . $cards . '</div></section>';
    }
    private static function brands(array $d, string $id): string
    {
        if (($d['mode'] ?? 'auto') === 'manual') {
            $slugs = array_filter(array_map('trim', explode(',', (string)$d['slugs'])));
            if (!$slugs) return '';
            $rows = DB::all('SELECT b.* FROM {p}brands b WHERE b.kind = \'brand\' AND b.slug IN (' . implode(',', array_fill(0, count($slugs), '?')) . ')', array_values($slugs));
        } else {
            $rows = DB::all("SELECT b.* FROM {p}brands b WHERE b.kind = 'brand' AND b.filter_value IS NOT NULL AND EXISTS (SELECT 1 FROM {p}products p WHERE p.brand_id = b.id AND p.status = 'published' AND p.deleted_at IS NULL AND p.catalog_visibility = 'visible') ORDER BY b.name_fa");
        }
        if (!$rows) return '';
        $h = '<section id="' . e($id) . '"><div class="line"><h2>' . e($d['title'] ?: 'برندهای کاتالوگ') . '</h2></div><div class="routes brandroutes">';
        foreach ($rows as $b) {
            $logo = Catalog::brand((int)$b['id'])['logo_url'] ?? null; $url = Catalog::brandUrl($b);
            $inner = ($logo ? '<img alt="' . e($b['name_latin'] ?: $b['name_fa']) . '" loading="lazy" src="' . e($logo) . '">' : '') . '<b>' . e($b['name_fa']) . '</b>';
            $h .= $url ? '<a href="' . e($url) . '">' . $inner . '</a>' : '<div>' . $inner . '</div>';
        }
        return $h . '</div></section>';
    }
    private static function plp(array $d, string $id, array $ctx): string
    {
        $res = Plp::run($ctx['scope'] ?? null, ['f' => $_GET['f'] ?? [], 'r' => $_GET['r'] ?? [], 'q' => Http::get('q'), 'sort' => Http::get('sort'), 'page' => Plp::requestedPage()]);
        // خانواده‌های همین مجموعه: لینک فیلتر (چیپ‌های دسترسی سریع)
        $h = '<div id="' . e($id) . '">';
        $fam = [];
        foreach ($res['facets'] as $f) if ($f['key'] === Plp::FAMILY && count($f['options']) > 1) foreach ($f['options'] as $o) $fam[] = [$o['label'], $o['norm']];
        if ($fam && !empty($ctx['family_links'])) {
            $h .= '<nav class="family-chips" aria-label="خانواده‌های این صفحه">';
            foreach ($fam as [$l, $n]) $h .= '<a href="' . e(($ctx['base'] ?? '') . '?' . http_build_query(($ctx['keep'] ?? []) + ['f' => [Plp::FAMILY => [$n]]])) . '#' . e($id) . '">' . e($l) . '</a>';
            $h .= '</nav>';
        }
        return $h . Plp::section($res, (string)$ctx['base'], (array)($ctx['keep'] ?? []), $d['title'] ?: 'محصولات', 'results') . '</div>';
    }
    private static function subcategories(array $d, string $id, array $ctx): string
    {
        $cid = (int)($ctx['category_id'] ?? 0);
        if (!$cid) return '';
        $kids = DB::all('SELECT * FROM {p}categories WHERE parent_id = ? ORDER BY name', [$cid]);
        $kids = array_values(array_filter($kids, fn($k) => $k['public_path']));
        if (!$kids) return '';
        $h = '<section id="' . e($id) . '"><div class="line"><h2>' . e($d['title'] ?: 'زیردسته‌ها') . '</h2></div><div class="routes">';
        foreach ($kids as $k) $h .= '<a href="/' . e(trim($k['public_path'], '/')) . '/"><b>' . e(Plp::familyLabel($k)) . '</b></a>';
        return $h . '</div></section>';
    }
    // ───────── بلوک‌های «اطلس» (طراحی تازه) ─────────
    private static function paths(array $d, string $id): string
    {
        $h = '';
        foreach ((array)($d['items'] ?? []) as $it) {
            if (trim((string)($it['title'] ?? '')) === '') continue;
            $g = in_array($it['glyph'] ?? '', ['grid', 'book', 'layers', 'compare', 'service', 'document', 'location'], true) ? $it['glyph'] : 'grid';
            $h .= '<article><img alt="" aria-hidden="true" height="26" src="/assets/media/action-' . $g . '.svg" width="26"><h3>' . e($it['title']) . '</h3>' . (trim((string)$it['text']) !== '' ? '<p>' . e($it['text']) . '</p>' : '')
                . (trim((string)$it['url']) !== '' && trim((string)$it['label']) !== '' ? '<a href="' . e($it['url']) . '">' . e($it['label']) . '</a>' : '') . '</article>';
        }
        if ($h === '') return '';
        return '<section class="catalog-panel industry-block" id="' . e($id) . '"><h2>' . e($d['title']) . '</h2><div class="industry-paths">' . $h . '</div></section>';
    }
    private static function glyph(string $g): string
    {
        $g = in_array($g, ['grid', 'book', 'layers', 'compare', 'service', 'link', 'document', 'location'], true) ? $g : 'grid';
        return '<img alt="" aria-hidden="true" class="action-glyph" height="17" src="/assets/media/action-' . $g . '.svg" width="17">';
    }
    private static function panel(string $title, string $inner, string $id, string $symbol = 'layers'): string
    {
        return '<section class="catalog-panel" id="' . e($id) . '"><h2><img alt="" aria-hidden="true" class="section-symbol" height="24" src="/assets/media/action-' . $symbol . '.svg" width="24">' . e($title) . '</h2>' . $inner . '</section>';
    }
    private static function tiles(array $d, string $id): string
    {
        $h = '';
        foreach ((array)($d['items'] ?? []) as $it) {
            if (trim((string)($it['title'] ?? '')) === '' || trim((string)($it['url'] ?? '')) === '') continue;
            $h .= '<a href="' . e($it['url']) . '">' . (trim((string)$it['kicker']) !== '' ? '<small>' . e($it['kicker']) . '</small>' : '') . '<strong>' . e($it['title']) . '</strong>'
                . (trim((string)$it['text']) !== '' ? '<p>' . e($it['text']) . '</p>' : '') . '<i aria-hidden="true">' . self::glyph((string)($it['glyph'] ?? 'grid')) . '</i></a>';
        }
        return $h === '' ? '' : self::panel($d['title'] ?: 'مسیرهای مرتبط', '<div class="atlas-tiles">' . $h . '</div>', $id);
    }
    /** محصولات همین صفحه (محدوده فهرست) از ایندکس مشترک؛ برای ریل/جدول/برندها */
    private static function scopeRows(array $ctx): array
    {
        $idx = Plp::index();
        return ($ctx['scope'] ?? null) === null ? $idx : array_intersect_key($idx, array_flip($ctx['scope']));
    }
    private static function famrail(array $d, string $id, array $ctx): string
    {
        $by = [];
        foreach (self::scopeRows($ctx) as $r) {
            if ($r['family'] === '' || !$r['cat_id']) continue;
            $by[$r['cat_id']]['n'] = ($by[$r['cat_id']]['n'] ?? 0) + 1; $by[$r['cat_id']]['label'] = $r['family'];
            if (!isset($by[$r['cat_id']]['img']) && ($im = Catalog::mediaUrl(Catalog::cardImage($r['id'])))) { $by[$r['cat_id']]['img'] = $im; $by[$r['cat_id']]['alt'] = $r['title']; }
        }
        $cards = '';
        foreach ($by as $cid => $f) {
            $c = DB::one('SELECT public_path FROM {p}categories WHERE id = ?', [$cid]);
            if (!$c || !$c['public_path']) continue;
            $brand = (string)($ctx['brand_name'] ?? '');
            $cards .= '<a href="/' . e(trim($c['public_path'], '/')) . '/">' . (!empty($f['img']) ? '<img alt="' . e($f['alt']) . '" class="family-photo" loading="lazy" src="' . e($f['img']) . '" onerror="this.remove()">' : '')
                . '<small>' . e(Text::faDigits((string)$f['n'])) . ' مدل' . ($brand !== '' ? ' ' . e($brand) : '') . '</small><strong>' . e($f['label']) . '</strong><span>مشاهده دسته</span></a>';
        }
        if ($cards === '') return '';
        $rid = 'family-rail-' . preg_replace('/\W+/', '', $id);
        return '<section class="catalog-panel" id="' . e($id) . '"><h2><img alt="" aria-hidden="true" class="section-symbol" height="24" src="/assets/media/action-layers.svg" width="24">' . e($d['title'] ?: 'خانواده‌های محصولات') . '</h2>'
            . '<div class="rail-buttons"><button aria-controls="' . $rid . '" aria-label="خانواده قبلی" type="button" data-rail="prev">›</button><button aria-controls="' . $rid . '" aria-label="خانواده بعدی" type="button" data-rail="next">‹</button></div>'
            . '<div class="atlas-rail" id="' . $rid . '" tabindex="0">' . $cards . '</div></section>';
    }
    private static function branddir(array $d, string $id, array $ctx): string
    {
        $by = [];
        foreach (self::scopeRows($ctx) as $r) if ($r['brand_id']) { $by[$r['brand_id']]['n'] = ($by[$r['brand_id']]['n'] ?? 0) + 1; }
        $h = '';
        foreach ($by as $bid => $x) {
            $b = Catalog::brand((int)$bid); if (!$b) continue;
            $url = ($ctx['base'] ?? '/product/') . '?' . http_build_query(['f' => [Plp::BRAND => [Search::norm($b['name_fa'])]]]);
            $h .= '<a href="' . e($url) . '">' . (!empty($b['logo_url']) ? '<img alt="" loading="lazy" src="' . e($b['logo_url']) . '">' : '') . '<strong>' . e($b['name_fa']) . '</strong><small>' . e(Text::faDigits((string)$x['n'])) . ' مدل</small></a>';
        }
        return count($by) < 2 ? '' : self::panel($d['title'] ?: 'برندهای این مجموعه', '<div class="brand-directory">' . $h . '</div>', $id);
    }
    /** جدول سه‌مدلی: فقط ستون‌هایی که برای هر سه مدل مشخصهٔ ثبت‌شده دارند؛ هیچ مقداری ساخته نمی‌شود */
    private static function quicktable(array $d, string $id, array $ctx): string
    {
        $pick = [];
        foreach (self::scopeRows($ctx) as $r) { if (count($r['attrs']) >= 2 && !in_array($r['family'], array_column($pick, 'family'), true)) $pick[] = $r; if (count($pick) === 3) break; }
        if (count($pick) < 3) { $pick = []; foreach (self::scopeRows($ctx) as $r) { if (count($r['attrs']) >= 2) $pick[] = $r; if (count($pick) === 3) break; } }
        if (count($pick) < 2) return '';
        $skip = [Plp::BRAND, Plp::STATE, Plp::FAMILY]; $cols = [];
        foreach ($pick as $r) foreach (array_keys($r['attrs']) as $n) if (!in_array($n, $skip, true)) $cols[$n] = ($cols[$n] ?? 0) + 1;
        arsort($cols); $cols = array_slice(array_keys($cols), 0, 3);
        if (!$cols) return '';
        $h = '<div class="atlas-table"><table><thead><tr><th scope="col">دستگاه</th><th scope="col">خانواده</th>';
        foreach ($cols as $c) $h .= '<th scope="col">' . e($c) . '</th>';
        $h .= '</tr></thead><tbody>';
        foreach ($pick as $r) {
            $h .= '<tr><td><a href="' . e(Catalog::productUrl((int)$r['id']) ?? '#') . '">' . e($r['title']) . '</a></td><td>' . e($r['family']) . '</td>';
            foreach ($cols as $c) $h .= '<td>' . (isset($r['attrs'][$c]) ? e(Plp::digits($r['attrs'][$c]['raw'])) : '—') . '</td>';
            $h .= '</tr>';
        }
        return '<section class="guide-comparison" id="' . e($id) . '"><h3><img alt="" aria-hidden="true" class="section-symbol" height="24" src="/assets/media/action-compare.svg" width="24">' . e($d['title'] ?: 'نگاه سریع به سه مدل') . '</h3>' . $h . '</tbody></table></div></section>';
    }

    private static function guide(array $d, string $id): string
    {
        $paras = array_values(array_filter(array_map('trim', preg_split('/\R+/u', (string)$d['paragraphs']) ?: [])));
        if (!$paras && empty($d['sections'])) return '';
        $h = '<section class="guide-reader" id="' . e($id) . '"><h2>' . e($d['title']) . '</h2><div class="guide-body">';
        foreach ($paras as $p) $h .= '<p>' . e($p) . '</p>';
        if ($d['peek']) $h .= '<p class="guide-peek">' . e($d['peek']) . '</p>';
        if (!empty($d['sections'])) {
            $h .= '<div class="guide-more" id="' . e($id) . '-more">';
            foreach ($d['sections'] as $s) $h .= ($s['heading'] ? '<h3>' . e($s['heading']) . '</h3>' : '') . '<p>' . e($s['text']) . '</p>';
            $h .= '</div></div><div class="guide-fold" hidden><button aria-controls="' . e($id) . '-more" aria-expanded="false" type="button">مشاهده بیشتر</button></div></section>';
            return $h;
        }
        return $h . '</div></section>';
    }
    private static function faq(array $d, string $id): string
    {
        if (empty($d['items'])) return '';
        $h = '<section class="shop-faq industry-faq" id="' . e($id) . '"><h2>' . e($d['title'] ?: 'سؤالات متداول') . '</h2>';
        foreach ($d['items'] as $it) $h .= '<details><summary>' . e($it['q']) . '</summary><p>' . e($it['a']) . '</p></details>';
        if (!empty($d['links'])) { $h .= '<p>' . implode(' · ', array_map(fn($l) => '<a href="' . e($l['url']) . '">' . e($l['label']) . '</a>', $d['links'])) . '</p>'; }
        return Links::localize($h . '</section>');
    }
    private static function metalstory(array $d, string $id): string
    {
        return '<section class="metalstory" id="' . e($id) . '"><div>' . ($d['kicker'] ? '<span dir="ltr">' . e($d['kicker']) . '</span>' : '') . '<h2>' . e($d['title']) . '</h2><p>' . e($d['text']) . '</p></div>'
            . ($d['image'] ? '<img alt="' . e($d['image_alt'] ?: $d['title']) . '" src="' . e(self::imgUrl($d['image'])) . '" onerror="' . Catalog::ONERROR . '">' : '') . '</section>';
    }
    private static function reading(array $d, string $id): string
    {
        if (empty($d['columns'])) return '';
        $h = '<section class="reading" id="' . e($id) . '">';
        foreach ($d['columns'] as $c) $h .= '<div><h2>' . e($c['title']) . '</h2>' . ($c['text'] ? '<p>' . e($c['text']) . '</p>' : '') . ($c['link_url'] ? '<a href="' . Tpl::fill(e($c['link_url'])) . '">' . Tpl::fill(e($c['link_label'] ?: $c['link_url'])) . '</a>' : '') . '</div>';
        return Links::localize($h . '</section>');
    }
    private static function documents(array $d, string $id): string
    {
        $items = array_values(array_filter($d['items'] ?? [], fn($i) => preg_match('#^https://#', (string)$i['url'])));
        if (!$items) return '';
        $h = '<section class="reading" id="' . e($id) . '"><div><h2>' . e($d['title'] ?: 'مدارک و رسانه') . '</h2><ul class="doc-list">';
        foreach ($items as $i) $h .= '<li><a rel="noopener" target="_blank" href="' . e($i['url']) . '">' . e($i['title'] ?: $i['url']) . ' ↗</a>' . ($i['source'] ? ' <small>(' . e($i['source']) . ')</small>' : '') . '</li>';
        return $h . '</ul></div></section>';
    }
    private static function consult(array $d, string $id): string
    {
        $ind = $d['industry'] === 'metal' ? 'metal' : 'wood';
        return '<section class="reading consult" id="' . e($id) . '"><div><h2>' . e($d['title'] ?: 'درخواست مشاوره') . '</h2>' . ($d['intro'] ? '<p>' . e($d['intro']) . '</p>' : '')
            . '<a href="tel:' . e(preg_replace('/[^0-9+]/', '', (string)($ind === 'metal' ? Settings::get('metal_cta_tel') : Settings::get('phone_tel')))) . '">' . e($ind === 'metal' ? (string)Settings::get('metal_cta_label') : '۰۲۱ ۹۱۰۰ ۹۱۲۴') . '</a></div><div>' . Tpl::consultForm($ind, $d['note_label'] ?: '') . '</div></section>';
    }
}
