<?php
declare(strict_types=1);
namespace Ario;

/**
 * لایهٔ طراحی: سه سطح اثر.
 *   global   (kind=site)   لوگو، متن دکمهٔ هدر، نوار تماس — همهٔ صفحه‌ها
 *   template (kind=banner|sections, target=کلید قالب)  همهٔ صفحه‌های یک نوع
 *   record   (target=page:12 / product:5 …)            فقط همان یک مورد
 * هر مورد دو حالت دارد: live (منتشرشده) و draft (پیش‌نویس طراحی؛ فقط در پیش‌نمایش مدیر دیده می‌شود). هر انتشار یک نسخه در design_versions می‌گذارد.
 */
final class Design
{
    public const TEMPLATES = [
        'home' => 'صفحهٔ اصلی', 'product' => 'تک‌محصول', 'category' => 'فهرست دسته و برند', 'landing' => 'صفحهٔ ورود صنعت/برند', 'page' => 'برگه‌های عمومی (درباره، خدمات …)',
        'journal' => 'خانهٔ مجله', 'journal-topic' => 'موضوع مجله', 'journal-author' => 'نویسندهٔ مجله', 'journal-search' => 'جست‌وجوی مجله', 'article' => 'تک‌مقاله', 'search' => 'جست‌وجوی سایت',
    ];
    public const SECTION_TYPES = ['hero' => 'قهرمان (عنوان و دکمه)', 'text' => 'متن آزاد', 'cta' => 'فراخوان (CTA)', 'image' => 'تصویر و متن', 'products' => 'محصولات (پویا)', 'articles' => 'مقالات (پویا)', 'faq' => 'پرسش و پاسخ'];
    public static string $tpl = '';
    public static string $rec = '';
    public static function ctx(string $tpl, string $rec = ''): void { self::$tpl = $tpl; self::$rec = $rec; }
    private static ?bool $preview = null;
    private static array $cache = [];

    /** پیش‌نمایش پیش‌نویس فقط برای مدیر واردشده و فقط با پارامتر صریح */
    public static function previewing(): bool
    {
        if (self::$preview === null) {
            self::$preview = (($_GET['ario_preview'] ?? '') === 'draft') && Auth::user() !== null && Auth::can('design.page');
            if (self::$preview) { header('Cache-Control: no-store'); header('X-Robots-Tag: noindex, nofollow'); }
        }
        return self::$preview;
    }

    public static function row(string $scope, string $target, string $kind, string $state): ?array
    {
        $k = "$scope|$target|$kind|$state";
        if (!array_key_exists($k, self::$cache)) {
            $r = DB::one('SELECT * FROM {p}design_items WHERE scope = ? AND target = ? AND kind = ? AND state = ?', [$scope, $target, $kind, $state]);
            self::$cache[$k] = $r ? ['data' => json_decode((string)$r['data'], true) ?: [], 'version' => (int)$r['version'], 'updated_at' => $r['updated_at']] : null;
        }
        return self::$cache[$k];
    }
    /** مقدار مؤثر برای رندر: در پیش‌نمایش، پیش‌نویس (اگر باشد) وگرنه منتشرشده */
    public static function effective(string $scope, string $target, string $kind): array
    {
        if (self::previewing() && ($d = self::row($scope, $target, $kind, 'draft'))) return $d['data'];
        return self::row($scope, $target, $kind, 'live')['data'] ?? [];
    }
    public static function hasDraft(string $scope, string $target, string $kind): bool { self::$cache = []; return self::row($scope, $target, $kind, 'draft') !== null; }

    public static function saveDraft(string $scope, string $target, string $kind, array $data): void
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        DB::exec('INSERT INTO {p}design_items (scope, target, kind, state, data, version, updated_by, updated_at) VALUES (?,?,?,?,?,1,?,?) ON DUPLICATE KEY UPDATE data = VALUES(data), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
            [$scope, $target, $kind, 'draft', $json, Auth::user()['id'] ?? null, DB::now()]);
        self::$cache = [];
    }
    public static function discardDraft(string $scope, string $target, string $kind): void { DB::exec("DELETE FROM {p}design_items WHERE scope = ? AND target = ? AND kind = ? AND state = 'draft'", [$scope, $target, $kind]); self::$cache = []; }

    /** انتشار: پیش‌نویس (یا داده‌ای که می‌دهید) → live؛ نسخهٔ قبلی live در تاریخچه می‌ماند. @return int شمارهٔ نسخهٔ تازه */
    public static function publish(string $scope, string $target, string $kind, ?array $data = null, string $note = ''): int
    {
        self::$cache = [];
        $d = $data ?? (self::row($scope, $target, $kind, 'draft')['data'] ?? null);
        if ($d === null) return 0;
        $ver = (int)DB::val('SELECT COALESCE(MAX(version),0)+1 FROM {p}design_versions WHERE scope = ? AND target = ? AND kind = ?', [$scope, $target, $kind]);
        DB::tx(function () use ($scope, $target, $kind, $d, $ver, $note) {
            $json = json_encode($d, JSON_UNESCAPED_UNICODE);
            DB::insert('design_versions', ['scope' => $scope, 'target' => $target, 'kind' => $kind, 'version' => $ver, 'data' => $json, 'note' => mb_substr($note, 0, 200), 'user_id' => Auth::user()['id'] ?? null, 'created_at' => DB::now()]);
            DB::exec('INSERT INTO {p}design_items (scope, target, kind, state, data, version, updated_by, updated_at) VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE data = VALUES(data), version = VALUES(version), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
                [$scope, $target, $kind, 'live', $json, $ver, Auth::user()['id'] ?? null, DB::now()]);
            DB::exec("DELETE FROM {p}design_items WHERE scope = ? AND target = ? AND kind = ? AND state = 'draft'", [$scope, $target, $kind]);
            DB::exec('DELETE FROM {p}design_versions WHERE scope = ? AND target = ? AND kind = ? AND version <= ?', [$scope, $target, $kind, $ver - 40]);
        });
        self::$cache = []; Cache::bump();
        return $ver;
    }
    public static function versions(string $scope, string $target, string $kind): array
    {
        return DB::all('SELECT v.version, v.note, v.created_at, u.username FROM {p}design_versions v LEFT JOIN {p}users u ON u.id = v.user_id WHERE v.scope = ? AND v.target = ? AND v.kind = ? ORDER BY v.version DESC LIMIT 15', [$scope, $target, $kind]);
    }
    /** بازگردانی نسخهٔ قبلی = انتشار دوبارهٔ داده‌های آن نسخه به‌عنوان نسخهٔ تازه */
    public static function restore(string $scope, string $target, string $kind, int $version): bool
    {
        $r = DB::one('SELECT data FROM {p}design_versions WHERE scope = ? AND target = ? AND kind = ? AND version = ?', [$scope, $target, $kind, $version]);
        if (!$r) return false;
        self::publish($scope, $target, $kind, json_decode((string)$r['data'], true) ?: [], 'بازگردانی نسخه ' . $version);
        return true;
    }

    // ───────── سطح سراسری: لوگو و هدر ─────────
    public const SITE_DEFAULTS = ['logo_media' => 0, 'logo_w' => 0, 'cta_label' => 'مشاوره خرید', 'show_utility' => 1];
    public static function site(): array { return self::effective('global', '', 'site') + self::SITE_DEFAULTS; }
    public static function siteTokens(): array
    {
        $s = self::site(); $src = '/assets/media/ario.png';
        if ((int)$s['logo_media'] > 0 && ($m = DB::one('SELECT * FROM {p}media WHERE id = ?', [(int)$s['logo_media']])) && ($u = Catalog::mediaUrl($m))) $src = $u;
        $w = (int)$s['logo_w'];
        return ['logo_src' => e($src), 'logo_style' => $w >= 40 && $w <= 320 ? ' style="width:min(' . $w . 'px,max(62px,14vw));height:auto"' : '', 'cta_label' => e((string)($s['cta_label'] ?: 'مشاوره خرید'))];
    }
    public static function showUtility(): bool { return (int)self::site()['show_utility'] === 1; }

    // ───────── بنر ─────────
    public const BANNER_DEFAULTS = ['enabled' => 0, 'pos' => 'top', 'title' => '', 'text' => '', 'cta_label' => '', 'cta_url' => '', 'media' => 0, 'theme' => 'blue', 'hide_mobile' => 0, 'hide_desktop' => 0];
    public static function bannerHtml(array $b, string $slot): string
    {
        $b += self::BANNER_DEFAULTS;
        if ((int)$b['enabled'] !== 1 || ($b['title'] === '' && $b['text'] === '')) return '';
        $img = ''; if ((int)$b['media'] > 0 && ($m = DB::one('SELECT * FROM {p}media WHERE id = ?', [(int)$b['media']])) && ($u = Catalog::mediaUrl($m))) $img = '<img alt="' . e((string)$m['alt']) . '" loading="lazy" src="' . e($u) . '">';
        $cls = 'dz-banner dz-' . (in_array($b['theme'], ['blue', 'cream', 'dark'], true) ? $b['theme'] : 'blue') . ((int)$b['hide_mobile'] ? ' dz-nomobile' : '') . ((int)$b['hide_desktop'] ? ' dz-nodesktop' : '');
        $url = Landing::cleanUrl((string)$b['cta_url']);
        return '<aside class="' . $cls . '" data-design="' . e($slot) . '">' . $img . '<div><strong>' . e((string)$b['title']) . '</strong>' . ($b['text'] !== '' ? '<p>' . e((string)$b['text']) . '</p>' : '') . '</div>'
            . ($b['cta_label'] !== '' && $url !== '' ? '<a class="dz-cta" href="' . e($url) . '">' . e((string)$b['cta_label']) . '</a>' : '') . '</aside>';
    }
    /** بنرهای قابل اعمال بر صفحه: سراسری ← قالب ← همین مورد؛ هر کدام فقط در دامنهٔ خود. @return array{top:string,before_footer:string} */
    public static function banners(string $tpl, string $rec): array
    {
        $out = ['top' => '', 'before_footer' => ''];
        $slots = [['global', '', 'سراسری'], ['template', $tpl, 'قالب'], ['record', $rec, 'مورد']];
        foreach ($slots as [$scope, $target, $lab]) {
            if (($scope !== 'global' && $target === '')) continue;
            $d = self::effective($scope, $target, 'banner'); if (!$d) continue;
            $pos = ($d['pos'] ?? 'top') === 'before_footer' ? 'before_footer' : 'top';
            $out[$pos] .= self::bannerHtml($d, $scope);
        }
        return $out;
    }

    // ───────── بخش‌های صفحه‌ساز (برگه یا قالب) ─────────
    public const SECTION_DEFAULTS = ['title' => '', 'text' => '', 'html' => '', 'cta_label' => '', 'cta_url' => '', 'media' => 0, 'theme' => 'cream', 'align' => 'right', 'width' => 'normal', 'pad' => 'md', 'radius' => 'md', 'hidden' => 0, 'hide_mobile' => 0, 'hide_desktop' => 0,
        'source' => 'manual', 'brand_slug' => '', 'manual_ids' => '', 'topic' => '', 'limit' => 4, 'faq' => []];
    public static function sections(string $scope, string $target): array { $d = self::effective($scope, $target, 'sections'); return array_values(array_filter((array)($d['items'] ?? []), 'is_array')); }

    public static function sanitizeSection(array $in): array
    {
        $o = self::SECTION_DEFAULTS;
        $t = (string)($in['type'] ?? 'text'); $o['type'] = isset(self::SECTION_TYPES[$t]) ? $t : 'text';
        $o['id'] = preg_match('/^[a-z0-9]{6,16}$/', (string)($in['id'] ?? '')) ? $in['id'] : substr(bin2hex(random_bytes(6)), 0, 10);
        foreach (['title' => 200, 'text' => 800, 'cta_label' => 60, 'brand_slug' => 80, 'manual_ids' => 120, 'topic' => 80] as $k => $n) $o[$k] = mb_substr(trim((string)($in[$k] ?? '')), 0, $n);
        $o['html'] = \Ario\Controllers\AdminController::cleanPageHtml((string)($in['html'] ?? ''));
        $o['cta_url'] = Landing::cleanUrl((string)($in['cta_url'] ?? ''));
        $o['media'] = max(0, (int)($in['media'] ?? 0));
        foreach (['theme' => ['cream', 'blue', 'dark', 'white'], 'align' => ['right', 'center', 'left'], 'width' => ['normal', 'wide', 'narrow'], 'pad' => ['sm', 'md', 'lg'], 'radius' => ['none', 'md', 'lg'], 'source' => ['manual', 'brand', 'showcase', 'topic', 'latest']] as $k => $allow) $o[$k] = in_array($in[$k] ?? '', $allow, true) ? $in[$k] : self::SECTION_DEFAULTS[$k];
        foreach (['hidden', 'hide_mobile', 'hide_desktop'] as $k) $o[$k] = empty($in[$k]) ? 0 : 1;
        $o['limit'] = max(1, min(12, (int)($in['limit'] ?? 4)));
        $faq = [];
        foreach ((array)($in['faq'] ?? []) as $q) { $qq = trim((string)($q['q'] ?? '')); $aa = trim((string)($q['a'] ?? '')); if ($qq !== '' && $aa !== '') $faq[] = ['q' => mb_substr($qq, 0, 250), 'a' => mb_substr($aa, 0, 1200)]; }
        $o['faq'] = array_slice($faq, 0, 12);
        return $o;
    }

    public static function sectionsHtml(array $items, ?array &$faqOut = null, string $scope = ''): string
    {
        $h = '';
        foreach ($items as $s) {
            $s += self::SECTION_DEFAULTS; if ((int)$s['hidden'] === 1) continue;
            $cls = 'dz-sec dz-t-' . $s['type'] . ' dz-th-' . $s['theme'] . ' dz-al-' . $s['align'] . ' dz-w-' . $s['width'] . ' dz-p-' . $s['pad'] . ' dz-r-' . $s['radius'] . ((int)$s['hide_mobile'] ? ' dz-nomobile' : '') . ((int)$s['hide_desktop'] ? ' dz-nodesktop' : '');
            $img = ''; if ((int)$s['media'] > 0 && ($m = DB::one('SELECT * FROM {p}media WHERE id = ?', [(int)$s['media']])) && ($u = Catalog::mediaUrl($m))) $img = '<img alt="' . e((string)$m['alt']) . '" loading="lazy" src="' . e($u) . '">';
            $url = Landing::cleanUrl((string)$s['cta_url']);
            $cta = ($s['cta_label'] !== '' && $url !== '') ? '<a class="dz-cta" href="' . e($url) . '">' . e((string)$s['cta_label']) . '</a>' : '';
            $head = ($s['title'] !== '' ? '<h2>' . e((string)$s['title']) . '</h2>' : '') . ($s['text'] !== '' ? '<p>' . e((string)$s['text']) . '</p>' : '');
            $inner = match ($s['type']) {
                'hero' => '<div class="dz-in">' . ($s['title'] !== '' ? '<h2>' . e((string)$s['title']) . '</h2>' : '') . ($s['text'] !== '' ? '<p>' . e((string)$s['text']) . '</p>' : '') . $cta . '</div>' . $img,
                'text' => '<div class="dz-in">' . $head . ($s['html'] !== '' ? '<div class="dz-rich">' . Links::localize(Tpl::fill($s['html'])) . '</div>' : '') . '</div>',
                'cta' => '<div class="dz-in">' . $head . $cta . '</div>',
                'image' => '<div class="dz-in">' . $head . $cta . '</div>' . $img,
                'products' => self::productsHtml($s),
                'articles' => self::articlesHtml($s),
                'faq' => self::faqHtml($s, $faqOut),
                default => '',
            };
            if (trim($inner) === '') continue;
            $h .= '<section class="' . $cls . '" id="dz-' . e((string)$s['id']) . '" data-design="section"' . ($scope !== '' ? ' data-scope="' . e($scope) . '"' : '') . '>' . $inner . '</section>';
        }
        return $h;
    }
    private static function productsHtml(array $s): string
    {
        $d = ['limit' => $s['limit'], 'source' => $s['source'] === 'topic' || $s['source'] === 'latest' ? 'showcase' : $s['source'], 'brand_slug' => $s['brand_slug'], 'manual_ids' => $s['manual_ids'], 'industry' => ''];
        if ($d['source'] === 'showcase') { $ids = array_map('intval', array_column(DB::all('SELECT p.id FROM {p}products p WHERE ' . Catalog::LIST_WHERE . ' AND p.home_showcase = 1 ORDER BY p.home_order, p.id LIMIT ' . (int)$s['limit']), 'id')); }
        else $ids = Landing::productIds($d);
        $cards = '';
        foreach ($ids as $id) { $p = DB::one('SELECT p.* FROM {p}products p WHERE p.id = ? AND ' . Catalog::LIST_WHERE, [$id]); if ($p) $cards .= Catalog::cardHtml($p); }
        if ($cards === '') return '';
        return '<div class="dz-in">' . ($s['title'] !== '' ? '<h2>' . e((string)$s['title']) . '</h2>' : '') . '</div><div class="dz-cards">' . $cards . '</div>';
    }
    private static function articlesHtml(array $s): string
    {
        $rows = [];
        if ($s['source'] === 'topic' && $s['topic'] !== '') { [$w, $p] = Journal::whereTopic((string)$s['topic']); $rows = Journal::rows($w, $p, (int)$s['limit']); }
        elseif ($s['source'] === 'manual') { $ids = array_values(array_filter(array_map('intval', explode(',', (string)$s['manual_ids'])))); foreach (array_slice($ids, 0, (int)$s['limit']) as $i) { $r = Journal::rows('a.id = ?', [$i], 1); if ($r) $rows[] = $r[0]; } }
        else $rows = Journal::rows('', [], (int)$s['limit']);
        if (!$rows) return '';
        $h = ''; foreach ($rows as $r) $h .= Journal::card($r);
        return '<div class="dz-in">' . ($s['title'] !== '' ? '<h2>' . e((string)$s['title']) . '</h2>' : '') . '</div><div class="dz-cards dz-articles">' . $h . '</div>';
    }
    private static function faqHtml(array $s, ?array &$faqOut): string
    {
        if (!$s['faq']) return '';
        $h = '<div class="dz-in">' . ($s['title'] !== '' ? '<h2>' . e((string)$s['title']) . '</h2>' : '');
        foreach ($s['faq'] as $f) { $h .= '<details><summary>' . e((string)$f['q']) . '</summary><p>' . e((string)$f['a']) . '</p></details>'; if ($faqOut !== null) $faqOut[] = $f; }
        return $h . '</div>';
    }

    /** برچسب شمار صفحه‌های اثرپذیر برای هشدار دامنهٔ اثر */
    public static function impact(string $scope, string $target): string
    {
        if ($scope === 'global') return 'همهٔ صفحه‌های سایت (محصول، مجله، برگه‌ها و …)';
        if ($scope === 'record') return 'فقط همین یک صفحه یا مورد';
        $n = match ($target) {
            'product' => (int)DB::val("SELECT COUNT(*) FROM {p}products WHERE status='published' AND deleted_at IS NULL"),
            'article' => (int)DB::val("SELECT COUNT(*) FROM {p}articles WHERE status='published'"),
            'page' => (int)DB::val("SELECT COUNT(*) FROM {p}pages WHERE template='page' AND status='published'"),
            'category' => (int)DB::val('SELECT COUNT(*) FROM {p}categories WHERE public_path IS NOT NULL'),
            default => 0,
        };
        return 'همهٔ صفحه‌های قالب «' . (self::TEMPLATES[$target] ?? $target) . '»' . ($n ? ' (حدود ' . Text::faDigits((string)$n) . ' صفحه)' : '');
    }
}
