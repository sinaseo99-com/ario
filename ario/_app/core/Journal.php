<?php
declare(strict_types=1);
namespace Ario;

/**
 * مجلهٔ آریو: داده و منطق مشترک صفحه‌های خانه، موضوع، نویسنده، جست‌وجو و مقاله.
 * همهٔ فهرست‌ها از جدول articles (فقط published) و permalinks (مسیر canonical) می‌آیند؛ هیچ فهرست ثابتی در کد نیست.
 */
final class Journal
{
    public const HOME_FIRST = 9;      // صفحهٔ اول آرشیو خانه
    public const PER_PAGE = 12;       // صفحه‌های بعدی و موضوع/نویسنده/جست‌وجو
    public const BASE = '/blog/';

    /** slug موضوع => [نام نمایشی، ترتیب]؛ slugهای review/news/video همان مسیرهای فعلی وردپرس‌اند (/cat/…) */
    public const TOPICS = [
        'wood-industry-training' => ['آموزش صنعت چوب', 1],
        'woodworking-machinery' => ['ماشین آلات صنعت چوب', 2],
        'wood-industry-news' => ['اخبار و نمایشگاه', 3],
        'buying-guide' => ['راهنمای خرید ماشین آلات چوب', 4],
        'review-wood-industry' => ['بررسی ماشین آلات چوب', 5],
        'tools-adhesives-parts' => ['چسب، ابزار و قطعات', 6],
        'wood-industry-brands' => ['معرفی برندهای صنعت چوب', 7],
        'video' => ['ویدئو', 8],
    ];
    /** شناسهٔ کاربر وردپرس => slug نویسنده (از ستون Author ID منبع؛ نه از نام نمایشی که برای همه یکسان بود) */
    public const WP_AUTHORS = [4962 => 'ario', 1 => 'osta-mortazavi', 5392 => 'farshid-fallah', 7 => 'mehdi-mohebi', 7458 => 'editor'];
    /** ردیف‌های موضوعی صفحهٔ دسته: [عنوان، عبارت جست‌وجوی عنوان یا null = تازه‌ها] */
    public const ROWS = [
        'wood-industry-training' => [['ماشین‌کاری CNC', 'CNC'], ['تازه‌های آموزش صنعت چوب', null], ['چسب و اتصال', 'چسب'], ['رنگ و پرداخت', 'رنگ']],
        'woodworking-machinery' => [['ماشین‌کاری CNC', 'CNC'], ['تازه‌های ماشین‌آلات', null], ['چسب و اتصال', 'چسب'], ['کارگاه نجاری', 'نجاری']],
        'wood-industry-news' => [['تازه‌های اخبار و نمایشگاه', null], ['گزارش نمایشگاه', 'نمایشگاه'], ['ابزارشناسی', 'ابزار']],
        'buying-guide' => [['تازه‌های راهنمای خرید', null], ['چسب و اتصال', 'چسب'], ['کارگاه نجاری', 'نجاری']],
        'review-wood-industry' => [['ماشین‌کاری CNC', 'CNC'], ['تازه‌های بررسی دستگاه‌ها', null], ['چسب و اتصال', 'چسب'], ['لبه‌چسبانی', 'لبه']],
        'tools-adhesives-parts' => [['تازه‌های چسب و ابزار', null], ['چسب و اتصال', 'چسب']],
        'wood-industry-brands' => [['تازه‌های برندها', null]],
        'video' => [['ماشین‌کاری CNC', 'CNC'], ['تازه‌های ویدئو', null]],
    ];
    /** ردیف‌های خانه: عنوان بخش => slug موضوع */
    public const HOME_ROWS = ['wood-industry-training', 'review-wood-industry', 'tools-adhesives-parts', 'wood-industry-news', 'video'];

    private static ?array $topicCache = null;

    // ───────────── داده‌های پایه: نویسندگان و موضوعات ─────────────
    public static function seedAuthorsTopics(): void
    {
        foreach (self::TOPICS as $slug => [$name, $ord]) {
            $ex = DB::val('SELECT id FROM {p}topics WHERE slug = ?', [$slug]);
            if ($ex) DB::update('topics', ['name' => $name, 'sort_order' => $ord], 'id = ?', [$ex]);
            else DB::insert('topics', ['slug' => $slug, 'name' => $name, 'sort_order' => $ord]);
        }
        $seed = json_decode((string)@file_get_contents(ARIO_APP . '/seed/journal-authors.json'), true) ?: [];
        $wp = array_flip(self::WP_AUTHORS);
        foreach ($seed as $slug => $a) {
            $row = ['name' => $a['name'], 'kind' => $slug === 'ario' ? 'organization' : 'person', 'bio' => $a['bio'], 'photo' => !empty($a['photo']) ? '/assets/media/team-ario.webp' : null,
                'link_url' => $a['linkedin'] ?? null, 'link_label' => $a['link_label'] ?? null, 'wp_id' => $wp[$slug] ?? null];
            $ex = DB::val('SELECT id FROM {p}authors WHERE slug = ?', [$slug]);
            if ($ex) DB::update('authors', $row, 'id = ?', [$ex]);
            else DB::insert('authors', $row + ['slug' => $slug, 'created_at' => DB::now()]);
        }
        // نشانی‌های قدیمی نویسنده در وردپرس → همان نویسنده (معادل تأییدشده؛ بدون ایمیل در مسیر جدید)
        foreach (['author/ariowood' => 'osta-mortazavi', 'author/farshid-w3designergmail-com' => 'farshid-fallah', 'author/masoud-dabbagh-iegmail-com' => 'editor'] as $from => $slug) {
            $h = Text::pathHash('/' . $from . '/');
            if (!DB::val('SELECT id FROM {p}redirects WHERE from_hash = ?', [$h]))
                DB::insert('redirects', ['from_hash' => $h, 'from_path' => '/' . $from . '/', 'to_path' => '/author/' . $slug . '/', 'code' => 301, 'enabled' => 1, 'hits' => 0, 'created_at' => DB::now()]);
        }
    }

    /** @return array<string,array{id:int,slug:string,name:string,norm:string}> */
    public static function topics(): array
    {
        if (self::$topicCache !== null) return self::$topicCache;
        $out = [];
        foreach (DB::all('SELECT id, slug, name FROM {p}topics ORDER BY sort_order') as $t) $out[$t['slug']] = ['id' => (int)$t['id'], 'slug' => $t['slug'], 'name' => $t['name'], 'norm' => Search::norm($t['name'])];
        return self::$topicCache = $out;
    }
    public static function topicBySlug(string $slug): ?array { return self::topics()[$slug] ?? null; }
    public static function topicUrl(string $slug, int $page = 1): string { return '/cat/' . $slug . '/' . ($page > 1 ? 'page/' . $page . '/' : ''); }
    public static function homeUrl(int $page = 1): string { return self::BASE . ($page > 1 ? 'page/' . $page . '/' : ''); }
    public static function authorUrl(string $slug): string { return '/author/' . $slug . '/'; }

    /** نشانی canonical یک صفحهٔ CMS با کلید صفحه (همان مسیر ثبت‌شدهٔ وردپرس)؛ نبودن صفحه → null */
    public static function pageUrl(string $key): ?string
    {
        $raw = DB::val("SELECT pl.path_raw FROM {p}pages pg JOIN {p}permalinks pl ON pl.target_type = 'page' AND pl.target_id = pg.id AND pl.is_canonical = 1 WHERE pg.page_key = ? AND pg.locale = 'fa' AND pg.status = 'published' LIMIT 1", [$key]);
        return $raw === null ? null : Text::urlFromPath((string)$raw);
    }

    public static function authorBySlug(string $slug): ?array { return DB::one('SELECT * FROM {p}authors WHERE slug = ?', [$slug]); }

    // ───────────── همگام‌سازی ستون‌های مشتق (قابل تکرار) ─────────────
    public static function syncAll(): void
    {
        foreach (DB::all('SELECT id FROM {p}articles') as $r) self::syncArticle((int)$r['id']);
    }

    public static function syncArticle(int $id): void
    {
        $a = DB::one('SELECT * FROM {p}articles WHERE id = ?', [$id]);
        if (!$a) return;
        $upd = [];
        $upd['published_at'] = $a['date_flag'] ? null : self::parseDate((string)$a['source_date']);
        $words = preg_split('/\s+/u', trim(Text::plain((string)$a['body_html'])), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $upd['reading_min'] = max(1, (int)ceil(count($words) / 190));
        if (!empty($a['author_wp_id']) && empty($a['admin_locked'])) {
            $slug = self::WP_AUTHORS[(int)$a['author_wp_id']] ?? null;
            $upd['author_id'] = $slug ? (DB::val('SELECT id FROM {p}authors WHERE slug = ?', [$slug]) ?: null) : null;
        }
        DB::update('articles', $upd, 'id = ?', [$id]);
        DB::exec('DELETE FROM {p}article_topics WHERE article_id = ?', [$id]);
        $tp = self::topics();
        foreach (self::categoriesOf((string)$a['category_names']) as $t) DB::exec('INSERT IGNORE INTO {p}article_topics (article_id, topic_id) VALUES (?,?)', [$id, $t['id']]);
    }

    /** نام‌های دستهٔ یک مقاله → موضوعات (به ترتیب نام‌ها در منبع؛ نام ناشناخته رد می‌شود) */
    public static function categoriesOf(string $names): array
    {
        $whole = Search::norm(str_replace('ویدیو', 'ویدئو', $names)); $hits = [];
        if ($whole === '') return [];
        foreach (self::topics() as $t) if (($pos = strpos($whole, $t['norm'])) !== false) $hits[$pos . '-' . $t['slug']] = [$pos, $t];
        uasort($hits, fn($x, $y) => $x[0] <=> $y[0]);
        return array_values(array_map(fn($h) => $h[1], $hits));
    }

    private static function parseDate(string $s): ?string
    {
        $s = trim($s);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/', $s, $m) || (int)$m[1] < 1990) return null;
        return sprintf('%s-%s-%s %s:%s:%s', $m[1], $m[2], $m[3], $m[4] ?? '00', $m[5] ?? '00', $m[6] ?? '00');
    }
    /** تاریخ/زمان ISO؛ اگر منبع فقط تاریخ داشته باشد (بدون ساعت) فقط تاریخ برگردانده می‌شود، نه ساعت ساختگی */
    public static function iso(?string $src): ?string
    {
        $src = trim((string)$src);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/', $src, $m) || (int)$m[1] < 1990) return null;
        if (!isset($m[4])) return $m[1] . '-' . $m[2] . '-' . $m[3];
        return sprintf('%s-%s-%sT%s:%s:%s+03:30', $m[1], $m[2], $m[3], $m[4], $m[5], $m[6] ?? '00');
    }

    // ───────────── تاریخ شمسی برای نمایش ─────────────
    public static function jalali(?string $src): string
    {
        $iso = self::iso($src);
        if (!$iso) return '';
        [$gy, $gm, $gd] = array_map('intval', explode('-', substr($iso, 0, 10)));
        $g = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2 = $gm > 2 ? $gy + 1 : $gy;
        $days = 355666 + (365 * $gy) + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100) + intdiv($gy2 + 399, 400) + $gd + $g[$gm - 1];
        $jy = -1595 + 33 * intdiv($days, 12053); $days %= 12053;
        $jy += 4 * intdiv($days, 1461); $days %= 1461;
        if ($days > 365) { $jy += intdiv($days - 1, 365); $days = ($days - 1) % 365; }
        $jm = $days < 186 ? 1 + intdiv($days, 31) : 7 + intdiv($days - 186, 30);
        $jd = 1 + ($days < 186 ? $days % 31 : ($days - 186) % 30);
        $names = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
        return Text::faDigits($jd . ' ' . $names[$jm - 1] . ' ' . $jy);
    }

    // ───────────── پرس‌وجوها ─────────────
    private const FROM = "FROM {p}articles a JOIN {p}permalinks pl ON pl.target_type = 'article' AND pl.target_id = a.id AND pl.is_canonical = 1 WHERE a.status = 'published' AND a.deleted_at IS NULL";
    private const ORDER = ' ORDER BY (a.published_at IS NULL), a.published_at DESC, a.legacy_id DESC, a.id DESC';
    private const COLS = 'a.id, a.legacy_id, a.title, a.excerpt, a.image_url, a.image_alt, a.category_names, a.reading_min, a.published_at, a.source_date, a.date_flag, a.author_id, a.video_urls, a.is_video, LEFT(a.body_html, 900) AS body_head, pl.path_raw';

    /** @return list<array<string,mixed>> */
    public static function rows(string $where = '', array $params = [], int $limit = 12, int $offset = 0): array
    {
        $rows = DB::all('SELECT ' . self::COLS . ' ' . self::FROM . ($where !== '' ? ' AND ' . $where : '') . self::ORDER . ' LIMIT ' . $limit . ' OFFSET ' . $offset, $params);
        return array_map([self::class, 'shape'], $rows);
    }
    public static function count(string $where = '', array $params = []): int
    {
        return (int)DB::val('SELECT COUNT(*) ' . self::FROM . ($where !== '' ? ' AND ' . $where : ''), $params);
    }
    public static function shape(array $r): array
    {
        $cats = self::categoriesOf((string)$r['category_names']);
        $r['url'] = Text::urlFromPath((string)$r['path_raw']);
        $r['topic'] = $cats[0] ?? null;
        $r['topics'] = $cats;
        $r['date_iso'] = $r['date_flag'] ? null : self::iso((string)$r['source_date']);   // تاریخ و ساعتِ خودِ منبع؛ ساعت ساختگی افزوده نمی‌شود
        $r['date_fa'] = $r['date_iso'] ? self::jalali($r['date_iso']) : '';
        return $r;
    }
    public static function whereTopic(string $slug): array
    {
        $t = self::topicBySlug($slug);
        return ['EXISTS (SELECT 1 FROM {p}article_topics at WHERE at.article_id = a.id AND at.topic_id = ?)', [$t['id'] ?? 0]];
    }

    /** برش مقالات خانه: صفحه ۱ = ۹ مورد؛ از صفحه ۲ = ۱۲ مورد با offset برابر ۹ + ۱۲×(n−2) */
    public static function homeSlice(int $page): array
    {
        return $page <= 1 ? [self::HOME_FIRST, 0] : [self::PER_PAGE, self::HOME_FIRST + self::PER_PAGE * ($page - 2)];
    }
    public static function homePages(int $total): int { return 1 + (int)ceil(max(0, $total - self::HOME_FIRST) / self::PER_PAGE); }

    /** مقالهٔ شاخص صفحهٔ اصلی: تنظیم دستی (شناسه مقاله) یا تازه‌ترین آموزش؛ فقط جایگاه شاخص را عوض می‌کند، نه ترتیب آرشیو */
    public static function featured(): ?array
    {
        $id = (int)Settings::get('journal_featured_id', '0');
        if ($id) { $r = self::rows('a.id = ?', [$id], 1); if ($r) return $r[0]; }
        [$w, $p] = self::whereTopic('wood-industry-training');
        return self::rows($w . " AND a.image_url IS NOT NULL AND a.image_url <> ''", $p, 1)[0] ?? null;
    }

    // ───────────── جست‌وجو ─────────────
    /** @return array{0:string,1:array,2:array} [شرط، پارامترها، نرمال‌شدهٔ عبارت] */
    private static function searchWhere(string $q, string $topic): array
    {
        $terms = array_values(array_filter(array_map([Search::class, 'norm'], preg_split('/\s+/u', trim($q)) ?: []), fn($t) => $t !== ''));
        $joined = implode('', $terms);
        $esc = fn(string $t) => '%' . addcslashes($t, '%_\\') . '%';
        // عبارت پیوسته (فاصله/نیم‌فاصله بی‌اثر) یا همهٔ واژه‌ها به‌صورت جداگانه
        $w = "a.id IN (SELECT entity_id FROM {p}search_docs WHERE doc_type = 'article' AND ((title_norm LIKE ? OR body_norm LIKE ?)"; $par = [$esc($joined), $esc($joined)];
        if (count($terms) > 1) { $w .= ' OR (1=1'; foreach ($terms as $t) { $w .= ' AND (title_norm LIKE ? OR body_norm LIKE ?)'; $par[] = $esc($t); $par[] = $esc($t); } $w .= ')'; }
        $w .= '))';
        if ($topic !== '' && isset(self::topics()[$topic])) { [$tw, $tp] = self::whereTopic($topic); $w .= ' AND ' . $tw; $par = array_merge($par, $tp); }
        return [$w, $par, $terms];
    }
    /** نتیجهٔ جست‌وجو؛ عنوان‌محور مرتب می‌شود، سپس تاریخ و شناسه (ترتیب پایدار) */
    public static function search(string $q, string $topic, int $page): array
    {
        [$w, $par, $terms] = self::searchWhere($q, $topic);
        if (!$terms) return ['total' => 0, 'rows' => [], 'pages' => 0];
        $total = self::count($w, $par);
        $joined = implode('', $terms);
        $titleAll = '(sd.title_norm LIKE ?' . str_repeat(' OR sd.title_norm LIKE ?', 0) . ')';
        $tp = ['%' . addcslashes($joined, '%_\\') . '%'];
        $sql = 'SELECT ' . self::COLS . ", (CASE WHEN sd.title_norm = ? THEN 4 WHEN sd.title_norm LIKE ? THEN 3 WHEN $titleAll THEN 2 ELSE 1 END) AS rnk "
            . self::FROM . " AND $w"
            . " ORDER BY rnk DESC, (a.published_at IS NULL), a.published_at DESC, a.legacy_id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE);
        $sql = str_replace('FROM {p}articles a JOIN', "FROM {p}articles a JOIN {p}search_docs sd ON sd.doc_type = 'article' AND sd.entity_id = a.id JOIN", $sql);
        $rows = DB::all($sql, array_merge([$joined, addcslashes($joined, '%_\\') . '%'], $tp, $par));
        return ['total' => $total, 'rows' => array_map([self::class, 'shape'], $rows), 'pages' => (int)ceil($total / self::PER_PAGE)];
    }

    // ───────────── مرتبط‌ها ─────────────
    private static ?array $relCache = null;
    public static function related(array $a): array
    {
        self::$relCache ??= json_decode((string)@file_get_contents(ARIO_APP . '/seed/journal-related.json'), true) ?: [];
        $map = self::$relCache[(string)($a['legacy_id'] ?? '')] ?? ['products' => [], 'articles' => []];
        $arts = [];
        foreach ($map['articles'] as $lid) { $r = self::rows('a.legacy_id = ? AND a.id <> ?', [(int)$lid, (int)$a['id']], 1); if ($r) $arts[] = $r[0]; }
        if (count($arts) < 2 && ($t = self::categoriesOf((string)$a['category_names'])[0] ?? null)) {   // کمبود نگاشت: تازه‌ترین‌های همان موضوع
            [$w, $p] = self::whereTopic($t['slug']);
            $have = array_column($arts, 'id');
            foreach (self::rows($w . ' AND a.id <> ?', array_merge($p, [(int)$a['id']]), 6) as $r) { if (count($arts) >= 2) break; if (!in_array($r['id'], $have, true)) $arts[] = $r; }
        }
        $prods = [];
        $manual = array_values(array_filter(array_map('intval', explode(',', (string)($a['related_product_ids'] ?? '')))));
        foreach ($manual ?: $map['products'] as $lid) {
            $p = $manual ? DB::one("SELECT p.id, p.title FROM {p}products p WHERE p.id = ? AND p.status = 'published' AND p.deleted_at IS NULL", [(int)$lid])
                : DB::one("SELECT p.id, p.title FROM {p}products p WHERE p.legacy_id = ? AND p.status = 'published' AND p.deleted_at IS NULL", [(int)$lid]);
            if (!$p) continue;
            $url = Catalog::productUrl((int)$p['id']); $img = Catalog::mediaUrl(Catalog::cardImage((int)$p['id']));
            if (!$url) continue;
            $cat = DB::val('SELECT COALESCE(NULLIF(c.display_name, \'\'), c.name) FROM {p}product_category pc JOIN {p}categories c ON c.id = pc.category_id WHERE pc.product_id = ? ORDER BY pc.is_primary DESC, c.id LIMIT 1', [(int)$p['id']]);
            $prods[] = ['title' => $p['title'], 'url' => $url, 'image' => $img, 'category' => $cat ?: ''];
            if (count($prods) >= 3) break;
        }
        return ['articles' => $arts, 'products' => $prods];
    }

    // ───────────── دیدگاه‌ها (فقط تأییدشده عمومی است) ─────────────
    public static function comments(int $articleId): array
    {
        return DB::all("SELECT id, legacy_id, parent_legacy_id, author_name, body, rating, source_date, created_at FROM {p}comments WHERE target_type = 'article' AND target_id = ? AND status = 'approved' ORDER BY COALESCE(source_date, created_at), id", [$articleId]);
    }
    /** پربحث‌ترین‌ها: فقط از دیدگاه‌های تأییدشده؛ بدون دیدگاه، فهرست خالی می‌ماند */
    public static function mostDiscussed(int $limit = 5): array
    {
        $rows = DB::all("SELECT target_id id, COUNT(*) c FROM {p}comments WHERE target_type = 'article' AND status = 'approved' GROUP BY target_id ORDER BY c DESC, target_id DESC LIMIT " . ($limit * 3));
        $out = [];
        foreach ($rows as $r) { $x = self::rows('a.id = ?', [(int)$r['id']], 1); if ($x) { $x[0]['ccount'] = (int)$r['c']; $out[] = $x[0]; } if (count($out) >= $limit) break; }
        return $out;
    }

    // ───────────── قطعه‌های HTML مشترک ─────────────
    public static function icon(string $n, string $cls = 'zi'): string { return '<img alt="" class="' . $cls . '" src="/assets/media/action-' . $n . '.svg" width="18" height="18">'; }

    public static function meta(array $r): string
    {
        return ($r['topic'] ? e($r['topic']['name']) : '') . ($r['reading_min'] ? ' · ' . e(Text::faDigits((string)$r['reading_min'])) . ' دقیقه مطالعه' : '');
    }
    public static function img(array $r, string $cls = '', bool $eager = false): string
    {
        if (!$r['image_url']) return '';
        return '<img alt="" ' . ($cls ? 'class="' . $cls . '" ' : '') . ($eager ? 'fetchpriority="high" decoding="async" ' : 'loading="lazy" decoding="async" ') . 'width="640" height="360" src="' . e($r['image_url']) . '">';
    }
    /** کارت آرشیو (mag-card) */
    public static function card(array $r): string
    {
        $h = '<a class="mag-card" href="' . e($r['url']) . '"><span class="mag-thumb"><img alt="" src="/assets/media/action-book.svg" width="18" height="18">' . self::img($r, 'mag-real') . '</span><div class="mag-card-copy"><small>' . self::meta($r) . '</small><h3>' . e($r['title']) . '</h3>';
        $ex = Text::truncate(Text::plain((string)($r['excerpt'] ?: $r['body_head'])), 150);
        if ($ex !== '') $h .= '<p>' . e($ex) . '</p>';
        if ($r['date_iso']) $h .= '<small><time datetime="' . e($r['date_iso']) . '">' . e($r['date_fa']) . '</time></small>';
        return $h . '</div></a>';
    }
    /** کاشی عنوان‌روی‌تصویر (ztile) */
    public static function tile(array $r): string
    {
        return '<a class="ztile" href="' . e($r['url']) . '">' . self::img($r) . '<div><strong>' . e($r['title']) . '</strong><small>' . self::icon('history') . self::meta($r) . '</small></div></a>';
    }
    public static function tiles(string $title, array $rows, ?string $moreUrl, string $moreLabel = 'مشاهده همه'): string
    {
        if (!$rows) return '';
        $h = '<section class="zs"><div class="zs-head"><h2>' . self::icon('book') . e($title) . '</h2>' . ($moreUrl ? '<a href="' . e($moreUrl) . '">' . e($moreLabel) . '</a>' : '') . '</div><div class="zs-grid">';
        foreach ($rows as $r) $h .= self::tile($r);
        return $h . '</div></section>';
    }
    /** شمارهٔ صفحه‌ها: ۱ … صفحهٔ جاری ±۲ … آخر؛ href با تابع $url(n) */
    public static function pager(int $page, int $pages, callable $url, string $label = 'صفحات نوشته‌ها'): string
    {
        if ($pages < 2) return '';
        $h = '<nav aria-label="' . e($label) . '" class="mag-pager">'; $prev = 0;
        for ($i = 1; $i <= $pages; $i++) {
            if ($i !== 1 && $i !== $pages && abs($i - $page) > 2) continue;
            if ($prev && $i > $prev + 1) $h .= '<span aria-hidden="true">…</span>';
            $h .= '<a' . ($i === $page ? ' aria-current="page"' : '') . ' aria-label="صفحه ' . e(Text::faDigits((string)$i)) . '" href="' . e($url($i)) . '">' . e(Text::faDigits((string)$i)) . '</a>';
            $prev = $i;
        }
        return $h . '</nav>';
    }
    public static function nav(?string $current = null): string
    {
        $h = '<nav aria-label="موضوعات مجله" class="mag-topics"><a' . ($current === null ? ' aria-current="page"' : '') . ' href="' . self::BASE . '">همه موضوعات</a>';
        foreach (self::topics() as $t) $h .= '<a' . ($current === $t['slug'] ? ' aria-current="page"' : '') . ' href="' . e(self::topicUrl($t['slug'])) . '">' . e($t['name']) . '</a>';
        return $h . '<a href="' . self::BASE . 'search/">جست‌وجو در مجله</a></nav>';
    }
    public static function searchForm(string $q = '', string $topic = '', string $id = 'jq'): string
    {
        $h = '<form class="journal-search" method="get" action="/blog/search/" role="search"><label for="' . $id . '">جست‌وجو در عنوان و متن مقالات</label><div><svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><circle cx="10.5" cy="10.5" r="6.8"></circle><path d="m16 16 5 5"></path></svg>'
            . '<input autocomplete="off" id="' . $id . '" name="q" placeholder="نام دستگاه، مدل یا عبارت موردنظر…" type="search" value="' . e($q) . '" enterkeyhint="search">';
        if ($topic !== '') $h .= '<input type="hidden" name="topic" value="' . e($topic) . '">';
        return $h . '<button type="submit">جست‌وجو</button></div></form>';
    }

    // ───────────── اسکیما ─────────────
    public static function blogNode(): array
    {
        return ['@type' => 'Blog', '@id' => Seo::abs(self::BASE) . '#blog', 'name' => 'مجله آریو', 'url' => Seo::abs(self::BASE), 'inLanguage' => 'fa-IR', 'publisher' => ['@id' => Http::baseUrl() . '/#organization']];
    }
    public static function itemList(string $url, array $rows, int $firstPosition, string $name): array
    {
        $items = []; $i = $firstPosition;
        foreach ($rows as $r) $items[] = ['@type' => 'ListItem', 'position' => $i++, 'url' => Seo::abs($r['url']), 'name' => $r['title']];
        return ['@type' => 'ItemList', '@id' => $url . '#itemlist', 'name' => $name, 'itemListOrder' => 'https://schema.org/ItemListOrderDescending', 'numberOfItems' => count($items), 'itemListElement' => $items];
    }
    public static function authorNode(array $au): array
    {
        $url = Seo::abs(self::authorUrl($au['slug']));
        $n = ['@type' => $au['kind'] === 'organization' ? 'Organization' : 'Person', '@id' => $url . '#author', 'name' => $au['name'], 'url' => $url];
        if (!empty($au['photo'])) $n['image'] = Seo::mediaAbs($au['photo']);
        if (!empty($au['link_url'])) $n['sameAs'] = [$au['link_url']];
        return $n;
    }
    /** @graph واحد: Organization، WebSite، Blog، صفحه، ناوبری و گره‌های اضافه؛ بدون تکرار گره */
    public static function graph(string $type, string $name, string $url, string $desc, array $crumbs, array $pageExtra, array $nodes = [], bool $withBlog = true): array
    {
        $g = Seo::graph($type, $name, $url, $desc, $crumbs, $pageExtra);
        if ($withBlog) $g['@graph'][] = self::blogNode();
        $seen = [];
        foreach ($g['@graph'] as $n) $seen[$n['@id']] = true;
        foreach ($nodes as $n) { if (isset($n['@id']) && isset($seen[$n['@id']])) continue; $g['@graph'][] = $n; if (isset($n['@id'])) $seen[$n['@id']] = true; }
        return $g;
    }
    public static function description(string $s, int $len = 155): string { return Text::truncate(preg_replace('/\s+/u', ' ', Text::plain($s)) ?? '', $len); }
}
