<?php
declare(strict_types=1);
namespace Ario;

/**
 * موتور فهرست محصولات (PLP) سمت سرور، با فیلترهای واقعی از ویژگی‌های همان محصولات.
 *  - منطق «یا» داخل هر گروه، «و» بین گروه‌ها؛ شمارش هر گروه بدون در نظر گرفتن خود همان گروه (disjunctive faceting).
 *  - فیلتر عددی فقط وقتی ساخته می‌شود که مقدارها واقعاً هم‌واحد و قابل‌اعتماد باشند.
 *  - هر صفحه ۱۰ محصول؛ همه چیز با پارامتر URL (لینک‌پذیر، قابل بازگشت).
 */
final class Plp
{
    public const PER_PAGE = 10;
    /** تعداد محصول در هر صفحهٔ فهرست؛ از «تنظیمات سایت» (۴ تا ۴۰) و پیش‌فرض ۱۰ */
    public static function perPage(): int { $n = (int)Settings::get('plp_per_page', '10'); return $n >= 4 && $n <= 40 ? $n : self::PER_PAGE; }
    /** آخرین نتیجهٔ run() در همین درخواست (برای اسکیمای ItemList) */
    public static ?array $last = null;
    public const FAMILY = 'خانواده محصول';
    public const BRAND = 'برند';
    public const STATE = 'وضعیت';
    private const BASICS = [self::FAMILY, self::BRAND, self::STATE];
    private const MAX_VALUE_LEN = 44;           // مقدار طولانی/متنی گزینه فیلتر نمی‌شود
    private const MIN_COVERAGE = 3;             // گروهی که کمتر از ۳ محصول دارد ساخته نمی‌شود
    private const MAX_GROUPS_VISIBLE = 9;

    /** فهرست کامل محصولات قابل‌نمایش با فیلدهای فیلتر (کش‌شده؛ با ویرایش محصول بی‌اعتبار می‌شود) */
    public static function index(): array
    {
        return Cache::remember('plp-index-v2', 3600, function () {
            $prod = DB::all('SELECT p.id, p.title, p.summary, p.body_html, p.kind, p.brand_id, b.name_fa brand FROM {p}products p LEFT JOIN {p}brands b ON b.id = p.brand_id WHERE ' . Catalog::LIST_WHERE . ' ORDER BY p.home_showcase DESC, p.home_order, p.id');   // ترتیب کاتالوگ: منتخب‌های ویترین، سپس ترتیب منبع
            $cat = [];
            foreach (DB::all('SELECT pc.product_id, c.id cid, c.name, c.display_name FROM {p}product_category pc JOIN {p}categories c ON c.id = pc.category_id WHERE pc.is_primary = 1') as $r) $cat[$r['product_id']] = $r;
            $attrs = [];
            foreach (DB::all('SELECT product_id, name, raw_value, unit, base_min, base_max, dimension, is_highlight FROM {p}product_attributes WHERE is_visible = 1 ORDER BY product_id, position, id') as $a) $attrs[$a['product_id']][] = $a;
            $out = [];
            foreach ($prod as $p) {
                $id = (int)$p['id'];
                $row = ['id' => $id, 'title' => $p['title'], 'brand' => (string)$p['brand'], 'brand_id' => (int)$p['brand_id'], 'cat_id' => (int)($cat[$id]['cid'] ?? 0),
                    'family' => isset($cat[$id]) ? self::familyLabel($cat[$id]) : '', 'blurb' => Text::truncate(Text::plain((string)($p['summary'] ?: $p['body_html'])), 170), 'attrs' => [], 'facts' => []];
                $row['search'] = Search::norm($p['title'] . ' ' . $row['brand'] . ' ' . $row['family']);
                foreach ($attrs[$id] ?? [] as $a) {
                    $name = $a['name']; $raw = trim($a['raw_value']);
                    if ($raw === '') continue;
                    if (!isset($row['attrs'][$name])) {
                        $row['attrs'][$name] = ['raw' => $raw, 'norm' => self::normValue($raw), 'unit' => $a['unit'], 'bmin' => $a['base_min'] !== null ? (float)$a['base_min'] : null, 'bmax' => $a['base_max'] !== null ? (float)$a['base_max'] : null, 'dim' => $a['dimension']];
                    }
                    if ($name !== self::BRAND && $name !== self::STATE && count($row['facts']) < 3) $row['facts'][] = [$name, $raw];
                }
                $row['facts'] = self::fallbackFacts($row['facts'], $row['brand'], $row['family'], (string)($row['attrs'][self::STATE]['raw'] ?? ''), 3);
                $out[$id] = $row;
            }
            return $out;
        });
    }

    /**
     * «خانواده محصول» از نام دسته: اگر داخل پرانتز باشد همان («… (دورکن چوب)» → «دورکن چوب»)، وگرنه نام بدون پیشوندهای تبلیغاتی/وضعیت
     * (خرید و قیمت، قیمت و خرید، دستگاه کارکرده، دستگاه). دورکن نو و کارکرده به یک خانواده می‌رسند و وضعیت با فیلتر «وضعیت» جدا می‌شود.
     */
    public static function familyLabel(array $c): string
    {
        $n = trim((string)($c['display_name'] ?: $c['name']));
        if (preg_match('/\(([^()]+)\)\s*$/u', $n, $m)) return trim($m[1]);
        $n = preg_replace('/^(خرید\s*و\s*قیمت|قیمت\s*و\s*خرید)\s+/u', '', $n) ?? $n;
        $n = preg_replace('/^دستگاه\s+کارکرده\s+/u', '', $n) ?? $n;
        $n = preg_replace('/^دستگاه\s+/u', '', $n) ?? $n;
        return trim($n);
    }
    public static function normValue(string $v): string
    {
        return Search::norm($v);
    }

    /** مقدار(های) یک فیلد برای یک محصول: [norm => label] */
    private static function values(array $p, string $key): array
    {
        if ($key === self::FAMILY) return $p['family'] !== '' ? [Search::norm($p['family']) => $p['family']] : [];
        if ($key === self::BRAND) return $p['brand'] !== '' ? [Search::norm($p['brand']) => $p['brand']] : [];
        $a = $p['attrs'][$key] ?? null;
        return ($a && mb_strlen($a['raw']) <= self::MAX_VALUE_LEN) ? [$a['norm'] => $a['raw']] : [];
    }

    /**
     * @param list<int>|null $scope محدودیت به این شناسه‌ها (دسته/برند)؛ null = همه
     * @param array{f?:array,r?:array,q?:string,sort?:string,page?:int} $in
     */

    /** شمارهٔ صفحهٔ درخواستی: فقط عدد صحیح مثبت؛ ?page=1 به نشانی بدون page ریدایرکت (۳۰۱)؛ نامعتبر ← ۴۰۴ */
    public static function requestedPage(): int
    {
        if (!array_key_exists('page', $_GET)) return 1;
        $raw = $_GET['page'];
        if (!is_string($raw) || !preg_match('/^[1-9][0-9]{0,5}$/', $raw)) App::notFound();
        $n = (int)$raw;
        if ($n === 1) {
            $q = $_GET; unset($q['page']);
            Http::redirect(Http::path() . ($q ? '?' . http_build_query($q) : ''), 301);
        }
        return $n;
    }

    /** ترکیب فیلتر/مرتب‌سازی/جست‌وجو (صفحه‌بندی ساده جزو آن نیست) */
    public static function isFiltered(): bool
    {
        return !empty($_GET['f']) || !empty($_GET['r']) || Http::get('q') !== '' || Http::get('sort') !== '';
    }

    /** canonical خود صفحه: صفحهٔ ۱ بدون پارامتر، صفحهٔ N با ?page=N (یا &page=N) */
    public static function pageCanonical(string $canonical, int $page): string
    {
        if ($page < 2) return $canonical;
        return $canonical . (str_contains($canonical, '?') ? '&' : '?') . 'page=' . $page;
    }

    /** @return array<int,array<string,mixed>> گره‌های JSON-LD: CollectionPage + ItemList همان کارت‌های SSR + BreadcrumbList */
    public static function listGraph(array $res, string $name, string $canonical, array $crumb, ?string $about = null): array
    {
        $url = Seo::abs(self::pageCanonical($canonical, (int)$res['page']));
        $items = []; $pos = ($res['page'] - 1) * self::perPage();
        foreach ($res['ids'] as $pid) {
            $u = Catalog::productUrl((int)$pid); if (!$u) continue;
            $items[] = ['@type' => 'ListItem', 'position' => ++$pos, 'url' => Seo::abs($u), 'name' => $res['rows'][$pid]['title']];
        }
        $crumbLd = array_map(fn($c) => ['name' => $c[0], 'url' => $c[1] ?? $canonical], $crumb);
        $g = ['@context' => 'https://schema.org', '@type' => 'CollectionPage', '@id' => $url . '#page', 'url' => $url, 'name' => $name, 'inLanguage' => 'fa-IR',
            'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => (int)$res['total'], 'itemListOrder' => 'https://schema.org/ItemListUnordered', 'itemListElement' => $items]];
        if ($about) $g['about'] = ['@type' => 'Brand', 'name' => $about];
        return [Seo::organization(), $g, Seo::breadcrumbs($crumbLd)];
    }

    /** پاسخ AJAX برای اسکرول پیوسته: همان run() و همان card()؛ ?_cards=1 */
    public static function cardsResponse(array $res, string $base): never
    {
        $html = ''; foreach ($res['ids'] as $pid) $html .= self::card($res['rows'][$pid]);
        $q = $_GET; unset($q['_cards'], $q['page']);
        $href = fn(int $n) => Http::path() . '?' . http_build_query($q + ($n > 1 ? ['page' => $n] : []));
        header('X-Robots-Tag: noindex'); header('Cache-Control: no-store');
        Http::json(['ok' => true, 'html' => Base::html($html), 'ids' => array_map('intval', $res['ids']), 'page' => $res['page'], 'pages' => $res['pages'], 'total' => $res['total'],
            'next' => $res['page'] < $res['pages'] ? $href($res['page'] + 1) : null]);
    }

    public static function run(?array $scope, array $in): array
    {
        $all = self::index();
        if ($scope !== null) { $set = array_flip($scope); $all = array_intersect_key($all, $set); }
        $q = Search::norm((string)($in['q'] ?? ''));
        $sel = [];                                   // key => set(norm)
        foreach ((array)($in['f'] ?? []) as $k => $vals) { $k = (string)$k; $vals = array_values(array_filter((array)$vals, 'is_string')); if ($vals) $sel[$k] = array_flip($vals); }
        $rng = [];
        foreach ((array)($in['r'] ?? []) as $k => $v) { $v = Text::latinDigits(trim((string)$v)); if ($v !== '' && is_numeric($v) && (float)$v >= 0) $rng[(string)$k] = (float)$v; }

        $base = array_filter($all, fn($p) => $q === '' || str_contains($p['search'], $q));
        $groups = self::groups($base);                // کلیدهای گروه و واحد فیلتر عددی (روی پایه جست‌وجو)

        $match = function (array $p, ?string $except) use ($sel, $rng, $groups): bool {
            foreach ($sel as $k => $set) {
                if ($k === $except) continue;
                $vals = self::values($p, $k);
                if (!$vals || !array_intersect_key($vals, $set)) return false;
            }
            foreach ($rng as $k => $min) {
                if ($k === $except) continue;
                $g = $groups['ranges'][$k] ?? null; $a = $p['attrs'][$k] ?? null;
                if (!$g || !$a || $a['bmax'] === null || $a['dim'] !== $g['dim']) return false;
                if ($a['bmax'] < $min * $g['factor']) return false;
            }
            return true;
        };

        $results = array_filter($base, fn($p) => $match($p, null));
        if (($in['sort'] ?? '') === 'az') uasort($results, fn($a, $b) => strcmp($a['title'], $b['title']));
        $total = count($results);
        $pages = max(1, (int)ceil($total / self::perPage()));
        $page = max(1, (int)($in['page'] ?? 1));
        if ($page > $pages) App::notFound();                     // خارج از بازه: ۴۰۴ واقعی، نه نمایش صفحهٔ آخر
        $slice = array_slice(array_keys($results), ($page - 1) * self::perPage(), self::perPage());

        // شمارش گروه‌ها
        $facets = [];
        foreach ($groups['keys'] as $key) {
            $counts = []; $labels = [];
            foreach ($base as $p) {
                if (!$match($p, $key)) continue;
                foreach (self::values($p, $key) as $norm => $label) { $counts[$norm] = ($counts[$norm] ?? 0) + 1; $labels[$norm][$label] = ($labels[$norm][$label] ?? 0) + 1; }
            }
            foreach (array_keys($sel[$key] ?? []) as $n) if (!isset($counts[$n])) $counts[$n] = 0;
            if (!$counts) continue;
            $opts = [];
            foreach ($counts as $norm => $n) {
                $lab = isset($labels[$norm]) ? array_key_first((function ($l) { arsort($l); return $l; })($labels[$norm])) : $norm;
                $opts[] = ['norm' => (string)$norm, 'label' => $lab, 'count' => $n, 'checked' => isset($sel[$key][$norm])];
            }
            usort($opts, fn($a, $b) => $b['count'] <=> $a['count'] ?: strnatcmp($a['label'], $b['label']));
            $facets[] = ['key' => $key, 'options' => $opts, 'total' => array_sum($counts), 'range' => $groups['ranges'][$key] ?? null, 'range_value' => $rng[$key] ?? null];
        }
        // گروهی که فقط یک گزینه دارد و انتخاب نشده بی‌فایده است
        $facets = array_values(array_filter($facets, fn($f) => count($f['options']) > 1 || array_filter($f['options'], fn($o) => $o['checked']) || $f['range_value'] !== null));
        usort($facets, function ($a, $b) {
            $pa = array_search($a['key'], self::BASICS, true); $pb = array_search($b['key'], self::BASICS, true);
            $pa = $pa === false ? 9 : $pa; $pb = $pb === false ? 9 : $pb;
            return $pa <=> $pb ?: $b['total'] <=> $a['total'] ?: strcmp($a['key'], $b['key']);
        });
        return self::$last = ['ids' => $slice, 'rows' => $all, 'total' => $total, 'page' => $page, 'pages' => $pages, 'facets' => $facets, 'sel' => $sel, 'rng' => $rng, 'q' => (string)($in['q'] ?? '')];
    }

    /** گروه‌های مجاز فیلتر و فیلتر عددی معتبر برای مجموعه */
    private static function groups(array $base): array
    {
        $cover = []; $vals = []; $unitCount = []; $unitDim = [];
        foreach ($base as $p) foreach ($p['attrs'] as $name => $a) {
            if (in_array($name, self::BASICS, true)) continue;
            $cover[$name] = ($cover[$name] ?? 0) + 1;
            if (mb_strlen($a['raw']) <= self::MAX_VALUE_LEN) $vals[$name][$a['norm']] = true;
            if ($a['unit'] && $a['bmax'] !== null) { $unitCount[$name][$a['unit']] = ($unitCount[$name][$a['unit']] ?? 0) + 1; $unitDim[$name][$a['dim']] = true; }
        }
        $keys = self::BASICS;
        $attrKeys = [];
        foreach ($cover as $name => $n) if ($n >= self::MIN_COVERAGE && count($vals[$name] ?? []) >= 2) $attrKeys[] = $name;
        usort($attrKeys, fn($a, $b) => $cover[$b] <=> $cover[$a] ?: strcmp($a, $b));
        $keys = array_merge($keys, $attrKeys);
        $ranges = [];
        foreach ($attrKeys as $name) {
            $units = $unitCount[$name] ?? []; $dims = $unitDim[$name] ?? [];
            $parsed = array_sum($units);
            // فقط وقتی ≥۷۰٪ مقدارها قابل‌اعتماد پارس شده و یک بُعد فیزیکی دارند و یک واحد غالب (≥۸۰٪ پارس‌شده‌ها)
            if ($parsed < self::MIN_COVERAGE || $parsed / $cover[$name] < 0.7 || count($dims) !== 1) continue;
            arsort($units); $unit = array_key_first($units);
            if ($units[$unit] / $parsed < 0.8) continue;
            $ranges[$name] = ['unit' => $unit, 'label' => Units::label($unit), 'dim' => array_key_first($dims), 'factor' => Units::TABLE[$unit][2]];
        }
        return ['keys' => $keys, 'ranges' => $ranges];
    }

    // ───────── خروجی HTML ─────────

    public static function card(array $p, ?array $full = null): string
    {
        $id = (int)$p['id'];
        $url = Catalog::productUrl($id) ?? '#';
        $img = Catalog::cardImage($id);
        $src = Catalog::mediaUrl($img);
        $brand = $p['brand_id'] ? Catalog::brand((int)$p['brand_id']) : null;
        $h = '<article class="unit" data-item="' . $id . '"><a aria-label="' . e($p['title']) . '" class="productphoto" href="' . e($url) . '">';
        $h .= $src ? '<img alt="' . e($p['title']) . '" loading="lazy" src="' . e($src) . '" onerror="' . Catalog::ONERROR . '">' : '<span class="photo-fallback">تصویر در دسترس نیست</span>';
        $h .= '</a><div class="unitcopy"><div class="maker">';
        if ($brand && $brand['logo_url']) $h .= '<img alt="' . e($brand['name_fa']) . '" loading="lazy" src="' . e($brand['logo_url']) . '">';
        elseif ($brand) $h .= '<span class="maker-name">' . e($brand['name_fa']) . '</span>';
        $h .= '</div><h3><a href="' . e($url) . '">' . e($p['title']) . '</a></h3>';
        if ($p['blurb'] !== '') $h .= '<p class="card-blurb">' . e($p['blurb']) . '</p>';
        if ($p['facts']) {
            $h .= '<dl class="card-facts">';
            foreach ($p['facts'] as [$k, $v]) $h .= '<div><dt>' . e($k) . '</dt><dd>' . e(self::digits($v)) . '</dd></div>';
            $h .= '</dl>';
        }
        $h .= '<div class="card-actions"><button class="quote-model" type="button" data-inquire data-product="' . $id . '" data-title="' . e($p['title']) . '" data-brand="' . e($p['brand']) . '">' . self::icon('quote') . e((string)Settings::get('inquiry_button')) . '</button>'
            . '<label class="compare-pick"><input class="pick" type="checkbox" value="' . $id . '" data-title="' . e($p['title']) . '">' . self::icon('compare') . ' مقایسه</label></div></div></article>';
        return $h;
    }
    /** جدول مشخصات کارت: اگر مشخصه فنی کم است، با اطلاعات خود سایت/عرضه تا $min ردیف پر می‌شود (مقدار فنی ساخته نمی‌شود) */
    public static function fallbackFacts(array $have, string $brand, string $family, string $state, int $min = 3): array
    {
        $names = array_column($have, 0); $out = $have; $cand = [];
        if ($brand !== '') $cand[] = ['برند', $brand];
        if ($family !== '') $cand[] = ['نوع دستگاه', $family];
        if ($state !== '') $cand[] = ['وضعیت', $state];
        $cand[] = ['عرضه‌کننده', 'گروه صنعتی آریو'];
        $cand[] = ['خدمات', 'نصب، سرویس و قطعات یدکی'];
        $cand[] = ['قیمت و تحویل', 'با استعلام همین مدل'];
        foreach ($cand as $c) { if (count($out) >= $min) break; if (!in_array($c[0], $names, true)) { $out[] = $c; $names[] = $c[0]; } }
        return $out;
    }
    public static function icon(string $n): string
    {
        $paths = ['quote' => 'M20 14a3 3 0 0 1-3 3H9l-5 4v-4a3 3 0 0 1-2-3V7a3 3 0 0 1 3-3h12a3 3 0 0 1 3 3zM7 9h8M7 12h5', 'compare' => 'M4 20V10h5v10M14 20V4h5v16M2 20h20', 'close' => 'm6 6 12 12M18 6 6 18', 'chev' => 'm6 9 6 6 6-6',
            'doc' => 'M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h6', 'specs' => 'M4 6h16M4 12h16M4 18h16M8 4v4M15 10v4M10 16v4', 'play' => 'M8 5v14l11-7z',
            'catalog' => 'M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3zM5 17a3 3 0 0 1 3-3h11M9 8h6', 'star' => 'm12 3 2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.2l-5.5 3 1-6.2L3 9.6l6.2-.9z',
            'help' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .9-1 1.7M12 17h.01', 'download' => 'M12 4v11m0 0 4-4m-4 4-4-4M5 20h14',
            'check' => 'm5 12 5 5L20 7', 'tool' => 'M14.7 6.3a4 4 0 0 0-5 5L4 17l3 3 5.7-5.7a4 4 0 0 0 5-5l-2.4 2.4-2.6-.6-.6-2.6z',
            'phone' => 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2', 'pdf' => 'M7 3h7l5 5v13H7zM14 3v5h5M9 14h2a1.5 1.5 0 0 0 0-3H9v6',
            'send' => 'm22 2-7 20-4-9-9-4zM22 2 11 13', 'link' => 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1', 'ext' => 'M7 17 17 7M8 7h9v9', 'shield' => 'M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6zM9 12l2 2 4-4',
            'gear' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 13a7.5 7.5 0 0 0 0-2l2-1.5-2-3.5-2.3 1a7.6 7.6 0 0 0-1.7-1L15 3h-4l-.4 3a7.6 7.6 0 0 0-1.7 1l-2.3-1-2 3.5L6.6 11a7.5 7.5 0 0 0 0 2l-2 1.5 2 3.5 2.3-1a7.6 7.6 0 0 0 1.7 1l.4 3h4l.4-3a7.6 7.6 0 0 0 1.7-1l2.3 1 2-3.5z'];
        return '<svg aria-hidden="true" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" viewBox="0 0 24 24"><path d="' . $paths[$n] . '"></path></svg>';
    }
    /** فقط ارقام لاتین → فارسی (نقطه/نماد دست‌نخورده؛ «۲.۱۴۵» می‌تواند هزارگان باشد) */
    public static function digits(string $s): string
    {
        return strtr($s, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
    }

    /** فرم فیلترها (GET)؛ هر تغییر با JS ارسال می‌شود، بدون JS دکمه «اعمال» کار می‌کند */
    public static function facetsHtml(array $res, string $action): string
    {
        $h = '<form class="facet-form" method="get" action="' . e($action) . '" data-facet-form>';
        if ($res['q'] !== '') $h .= '<input type="hidden" name="q" value="' . e($res['q']) . '">';
        $i = 0; $hidden = 0;
        foreach ($res['facets'] as $f) {
            $i++;
            $active = array_filter($f['options'], fn($o) => $o['checked']) || $f['range_value'] !== null;
            $extra = $i > self::MAX_GROUPS_VISIBLE && !$active;
            if ($extra) $hidden++;
            $open = $i <= 2 || $active;
            $h .= '<details class="facet-group' . ($extra ? ' facet-extra' : '') . '"' . ($open ? ' open' : '') . ($extra ? ' hidden' : '') . ' data-key="' . e($f['key']) . '"><summary>' . e($f['key']) . '</summary>';
            $opts = $f['options'];
            if (count($opts) > 5) $h .= '<input type="search" class="facet-search" data-facet-search placeholder="' . e('جست‌وجوی ' . $f['key']) . '" aria-label="' . e('جست‌وجوی ' . $f['key']) . '">';
            $h .= '<div class="facet-options">';
            foreach ($opts as $j => $o) {
                $more = $j >= 5 && !$o['checked'];
                $h .= '<label' . ($more ? ' class="facet-hidden" hidden' : '') . '><input type="checkbox" name="f[' . e($f['key']) . '][]" value="' . e($o['norm']) . '"' . ($o['checked'] ? ' checked' : '') . '><span>' . e(self::digits($o['label'])) . '</span><small>' . e(Text::faDigits((string)$o['count'])) . '</small></label>';
            }
            $h .= '</div>';
            if (count($opts) > 5) $h .= '<button type="button" class="facet-more" data-facet-more data-all="' . count($opts) . '">نمایش همه (' . e(Text::faDigits((string)count($opts))) . ')</button>';
            if ($f['range']) $h .= '<label class="facet-range">حداقل ظرفیت (' . e($f['range']['label']) . ')<input type="number" min="0" step="any" inputmode="decimal" name="r[' . e($f['key']) . ']" value="' . ($f['range_value'] !== null ? e((string)$f['range_value']) : '') . '" placeholder="بدون محدودیت"></label>';
            $h .= '</details>';
        }
        if ($hidden) $h .= '<button type="button" class="facet-more" data-groups-more>همهٔ گروه‌های فیلتر (' . e(Text::faDigits((string)count($res['facets']))) . ')</button>';
        $h .= '<noscript><button class="action" type="submit">اعمال فیلتر</button></noscript></form>';
        return $h;
    }
    public static function chipsHtml(array $res, string $action): string
    {
        $chips = '';
        $base = $_GET; unset($base['page']);
        $href = function (array $q) use ($action) { return $action . ($q ? '?' . http_build_query($q) : ''); };
        foreach ($res['facets'] as $f) {
            foreach ($f['options'] as $o) if ($o['checked']) {
                $q = $base; $vals = array_values(array_diff((array)($q['f'][$f['key']] ?? []), [$o['norm']]));
                if ($vals) $q['f'][$f['key']] = $vals; else unset($q['f'][$f['key']]);
                if (isset($q['f']) && !$q['f']) unset($q['f']);
                $chips .= '<a class="chip" href="' . e($href($q)) . '" aria-label="' . e('حذف ' . $o['label']) . '">' . e($f['key'] . ' · ' . self::digits($o['label'])) . ' ×</a>';
            }
            if ($f['range_value'] !== null) { $q = $base; unset($q['r'][$f['key']]); if (isset($q['r']) && !$q['r']) unset($q['r']); $chips .= '<a class="chip" href="' . e($href($q)) . '">' . e($f['key'] . ' ≥ ' . Text::faDigits((string)$f['range_value'])) . ' ×</a>'; }
        }
        return $chips ? '<div class="chips">' . $chips . '</div>' : '<div class="chips"></div>';
    }
    public static function pagerHtml(array $res, string $action): string
    {
        if ($res['pages'] < 2) return '<nav class="list-pages" aria-label="صفحات محصولات" hidden></nav>';
        $q = $_GET; unset($q['page']);
        $href = fn(int $n) => $action . ($q || $n > 1 ? '?' . http_build_query($q + ($n > 1 ? ['page' => $n] : [])) : '');
        $cur = $res['page']; $tot = $res['pages'];
        $h = '<nav class="list-pages" aria-label="صفحات محصولات">';
        $btn = fn(string $t, int $target, string $label, bool $current = false) => ($target < 1 || $target > $tot)
            ? '<span class="pg disabled" aria-disabled="true">' . e($t) . '</span>'
            : '<a class="pg" rel="' . ($target < $cur ? 'prev' : ($target > $cur ? 'next' : '')) . '" href="' . e($href($target)) . '" aria-label="' . e($label) . '"' . ($current ? ' aria-current="page"' : '') . '>' . e($t) . '</a>';
        $h .= $btn('قبلی', $cur - 1, 'صفحه قبلی');
        $prev = 0;
        for ($n = 1; $n <= $tot; $n++) {
            if ($n !== 1 && $n !== $tot && abs($n - $cur) > 1) continue;
            if ($prev && $n > $prev + 1) $h .= '<span>…</span>';
            $h .= $btn(Text::faDigits((string)$n), $n, 'صفحه ' . Text::faDigits((string)$n), $n === $cur);
            $prev = $n;
        }
        $h .= $btn('بعدی', $cur + 1, 'صفحه بعدی');
        return $h . '</nav>';
    }

    /** جدول مقایسه (سمت سرور؛ برای مقدار نامعلوم «اعلام نشده») */
    public static function compareTable(array $ids): string
    {
        $idx = self::index();
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, 3);
        $items = array_values(array_filter(array_map(fn($i) => $idx[$i] ?? null, $ids)));
        if (count($items) < 2) return '<p class="empty">برای مقایسه دست‌کم دو محصول لازم است.</p>';
        $keys = [self::FAMILY => true, self::BRAND => true];
        foreach ($items as $p) foreach ($p['attrs'] as $k => $a) if ($k !== self::BRAND) $keys[$k] = true;
        $h = '<table class="compare-table"><thead><tr><th scope="col">مشخصه</th>';
        foreach ($items as $p) $h .= '<th scope="col"><a href="' . e((string)Catalog::productUrl($p['id'])) . '">' . e($p['title']) . '</a></th>';
        $h .= '</tr></thead><tbody>';
        foreach (array_keys($keys) as $k) {
            $cells = []; $norms = [];
            foreach ($items as $p) {
                $v = $k === self::FAMILY ? $p['family'] : ($k === self::BRAND ? $p['brand'] : ($p['attrs'][$k]['raw'] ?? ''));
                $cells[] = $v; $norms[] = Search::norm($v);
            }
            if (!array_filter($cells)) continue;
            $same = count(array_unique($norms)) === 1 && $norms[0] !== '';
            $h .= '<tr data-same="' . ($same ? '1' : '0') . '"><th scope="row">' . e($k) . '</th>';
            foreach ($cells as $v) $h .= $v === '' ? '<td class="unknown">اعلام نشده</td>' : '<td>' . e(self::digits($v)) . '</td>';
            $h .= '</tr>';
        }
        return $h . '</tbody></table>';
    }

    /** بخش کامل «فهرست + فیلتر + مقایسه» (shop-list) برای صفحه فهرست، برند و دسته */
    public static function section(array $res, string $base, array $keep, string $title = 'محصولات', string $id = 'results'): string
    {
        if (Http::get('_cards') === '1') self::cardsResponse($res, $base);
        $h = '<section class="shop-list" id="' . e($id) . '"><div class="line"><h2 tabindex="-1">' . e($title) . '</h2><output aria-live="polite" class="count">' . e(Text::faDigits((string)$res['total'])) . ' محصول</output></div>';
        $h .= '<div class="catalog-layout"><div class="sidebar-slot"><aside aria-labelledby="facet-title" class="facet-sidebar"><div class="facet-heading"><h3 id="facet-title">فیلتر محصولات</h3></div>';
        $h .= '<div class="facets" data-facets>' . self::facetsHtml($res, $base) . '</div>' . self::chipsHtml($res, $base) . '</aside></div>';
        $h .= '<div class="catalog-results"><form class="tools" method="get" action="' . e($base) . '" role="search">';
        foreach ($keep as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
        foreach ((array)($_GET['f'] ?? []) as $fk => $fv) foreach ((array)$fv as $x) if (is_string($x)) $h .= '<input type="hidden" name="f[' . e((string)$fk) . '][]" value="' . e($x) . '">';
        foreach ((array)($_GET['r'] ?? []) as $rk => $rv) if (is_string($rv)) $h .= '<input type="hidden" name="r[' . e((string)$rk) . ']" value="' . e($rv) . '">';
        $h .= '<button aria-controls="mobile-filters" aria-haspopup="dialog" class="open-filters" type="button" data-open-filters>فیلتر محصولات</button>'
            . '<label>جست‌وجوی مدل<input class="search" name="q" placeholder="نام یا کد مدل" type="search" value="' . e($res['q']) . '"></label>'
            . '<label>ترتیب نمایش<select class="sort" name="sort"><option value="">ترتیب کاتالوگ</option><option value="az"' . (($_GET['sort'] ?? '') === 'az' ? ' selected' : '') . '>نام محصول</option></select></label>'
            . '<noscript><button class="action" type="submit">اعمال</button></noscript></form>';
        $h .= '<div class="compare-bar" hidden data-compare-bar><button class="compare" type="button" disabled data-compare-open>' . self::icon('compare') . 'مقایسه مدل‌ها</button><output aria-live="polite" class="selection" data-compare-status></output><button type="button" class="clear-choices" data-compare-clear>پاک کردن انتخاب‌ها</button></div>';
        if ($res['ids']) { $h .= '<div class="units">'; foreach ($res['ids'] as $pid) $h .= self::card($res['rows'][$pid]); $h .= '</div>'; }
        else $h .= '<p class="empty">محصولی با این مشخصات پیدا نشد. <a class="reset" href="' . e($base . ($keep ? '?' . http_build_query($keep) : '')) . '">پاک کردن فیلترها</a> · <a href="tel:' . e(preg_replace('/[^0-9+]/', '', (string)Settings::get('phone_tel'))) . '">مشاوره با آریو</a></p>';
        $h .= '<div class="scroll-status" data-scroll-status data-page="' . (int)$res['page'] . '" data-pages="' . (int)$res['pages'] . '" hidden><output aria-live="polite" data-scroll-msg></output><button class="action" type="button" data-scroll-retry hidden>تلاش دوباره</button></div><div class="catalog-sentinel" data-sentinel aria-hidden="true"></div>';
        $h .= self::pagerHtml($res, $base) . '</div></div>';
        $h .= '<dialog aria-label="فیلتر محصولات" class="filter-drawer" id="mobile-filters"><button aria-label="بستن" class="icon-dismiss" data-close-filters title="بستن" type="button">' . self::icon('close') . '</button><div class="drawer-slot"></div><button class="apply-filters" data-close-filters type="button">مشاهده نتایج</button></dialog></section>';
        return $h;
    }
    public static function compareDialog(): string
    {
        return '<dialog aria-labelledby="comparison-title" class="choice-dialog" id="comparison"><header><h2 id="comparison-title">مقایسه محصولات</h2><button aria-label="بستن" class="icon-dismiss" data-close title="بستن" type="button">' . self::icon('close') . '</button></header><label class="diff-toggle"><input id="differences" type="checkbox"> فقط تفاوت‌ها</label><div class="table-wrap" data-compare-body></div></dialog>';
    }
}
