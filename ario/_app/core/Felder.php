<?php
declare(strict_types=1);

namespace Ario;

/**
 * محتوای تکمیلی فلدر (فارسی‌شده از صفحهٔ رسمی سازنده) برای صفحهٔ محصول.
 * داده‌ها: _app/data/felder/index.json (کلید مدل ← شناسهٔ صفحه) و <pid>.json.
 * تصاویر تا زمانی که دانلود محلی نشده‌اند از نشانی رسمی سازنده نمایش داده می‌شوند.
 */
final class Felder
{
    private const DIR = __DIR__ . '/../data/felder/';

    public static function key(string $s): string
    {
        $s = strtolower(preg_replace('/^\s*felder\s+/i', '', $s));
        return preg_replace('/[^a-z0-9]/', '', $s) ?? '';
    }

    /** @return array<string,mixed>|null */
    public static function forProduct(array $d): ?array
    {
        $brand = (string)($d['brand']['name_latin'] ?? '') . ' ' . (string)($d['brand']['name_fa'] ?? '');
        if (stripos($brand, 'felder') === false && mb_strpos($brand, 'فلدر') === false) return null;
        $idx = self::json(self::DIR . 'index.json');
        if (!$idx) return null;
        $latin = (string)($d['latin'] ?? '');
        foreach ([$latin, (string)$d['p']['title']] as $cand) {
            $k = self::key($cand);
            if ($k !== '' && isset($idx[$k])) return self::json(self::DIR . preg_replace('/\D/', '', (string)$idx[$k]) . '.json');
            // کلید ممکن است «felderk945s» یا پسوند توضیحی (professional) داشته باشد
            foreach ($idx as $ik => $pid) if ($k !== '' && strlen((string)$ik) >= 3 && str_ends_with($k, (string)$ik)) return self::json(self::DIR . preg_replace('/\D/', '', (string)$pid) . '.json');
        }
        return null;
    }

    /** @return array<string,mixed>|null */
    private static function json(string $f): ?array
    {
        static $cache = [];
        if (!isset($cache[$f])) $cache[$f] = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: null) : null;
        return $cache[$f];
    }

    /** نشانی تصویر: نسخهٔ محلی اگر دانلود شده باشد، وگرنه نشانی سازنده */
    public static function img(string $url): string
    {
        if ($url === '') return '';
        $name = substr(sha1($url), 0, 16) . '.' . (pathinfo(parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION) ?: 'png');
        $local = dirname(__DIR__, 2) . '/uploads/felder/' . $name;
        return is_file($local) ? '/uploads/felder/' . $name : $url;
    }

    private static function ico(string $n): string { return Plp::icon($n); }

    private static function head(string $icon, string $title, string $sub = ''): string
    {
        return '<div class="sec-head"><span class="sec-ico">' . self::ico($icon) . '</span><div><h2>' . e($title) . '</h2>' . ($sub !== '' ? '<p>' . e($sub) . '</p>' : '') . '</div></div>';
    }

    private static function blocks(array $bl, string $cls = ''): string
    {
        $h = '';
        foreach ($bl as $b) {
            if (isset($b['ul'])) { $h .= '<ul class="fx-list">'; foreach ($b['ul'] as $li) $h .= '<li><span>' . self::ico('check') . '</span>' . e($li) . '</li>'; $h .= '</ul>'; }
            elseif (isset($b['p'])) $h .= '<p' . (!empty($b['strong']) ? ' class="fx-strong"' : '') . '>' . e($b['p']) . '</p>';
        }
        return $h === '' ? '' : '<div class="fx-rich ' . $cls . '">' . $h . '</div>';
    }

    /** خلاصهٔ کوتاه: فقط اولین پاراگراف، حداکثر ~۱۸۰ نویسه */
    private static function teaser(array $bl): string
    {
        foreach ($bl as $b) if (isset($b['p']) && mb_strlen($b['p']) > 25) return '<p class="fx-tz">' . e(Text::truncate($b['p'], 180)) . '</p>';
        return '';
    }

    private static function figure(string $url, string $alt, bool $eager = false): string
    {
        return $url === '' ? '' : '<img alt="' . e($alt) . '" ' . ($eager ? '' : 'loading="lazy" ') . 'decoding="async" src="' . e(self::img($url)) . '" onerror="this.closest(\'figure\')&&this.closest(\'figure\').remove()">';
    }

    private static function player(string $id, string $title): string
    {
        $embed = Controllers\ProductController::embed('https://www.youtube.com/watch?v=' . $id, true);
        if (!$embed) return '';
        return '<div class="player fx-player" data-embed="' . e($embed) . '" data-title="' . e($title) . '"><button class="watch" type="button"><img alt="" loading="lazy" src="https://i.ytimg.com/vi/' . e($id) . '/hqdefault.jpg" onerror="this.remove()"><strong>▶ پخش ویدئو</strong></button></div>';
    }

    /** بخش‌های اضافه: [id, عنوان تب، آیکن، html] */
    public static function sections(array $d, array $f): array
    {
        $out = [];
        if ($f['highlights'] ?? null) $out[] = ['fx-highlights', 'ویژگی‌های برجسته', 'star', self::highlights($d, $f)];
        if (count($f['variants'] ?? []) > 1) $out[] = ['fx-variants', 'مدل‌ها و پکیج‌ها', 'compare', self::variants($d, $f)];
        if ($f['details'] ?? null) $out[] = ['fx-details', 'جزئیات و امکانات', 'gear', self::details($d, $f)];
        if (!empty($f['sheet']['sections'])) $out[] = ['fx-sheet', 'تجهیزات و آپشن‌ها', 'tool', self::sheet($d, $f)];
        return $out;
    }

    /** معرفی سازنده؛ زیر توضیحات کالا */
    public static function overviewExtra(array $f): string
    {
        $bl = $f['description'] ?? [];
        if (!$bl) return '';
        return '<div class="fx-maker"><h3><span>' . self::ico('shield') . '</span>معرفی دستگاه از دید سازنده</h3>' . self::blocks($bl) . '<small class="fx-credit">ترجمهٔ فارسی از صفحهٔ رسمی سازنده؛ مشخصات دقیق هر سفارش با استعلام تأیید می‌شود.</small></div>';
    }

    private static function highlights(array $d, array $f): string
    {
        $byTitle = [];
        foreach ($f['details'] ?? [] as $x) $byTitle[$x['title']] = $x;
        $h = '<section class="info-panel fx-sec" id="fx-highlights">' . self::head('star', 'ویژگی‌های برجستهٔ این مدل', 'مهم‌ترین مزیت‌های فنی این دستگاه، به‌روایت سازنده');
        $h .= '<div class="fx-cards">';
        foreach ($f['highlights'] as $i => $c) {
            $x = $byTitle[$c['title']] ?? null;
            $h .= '<article class="fx-card"><figure>' . self::figure($c['image'], $c['title']) . '<span class="fx-num">' . Text::faDigits((string)($i + 1)) . '</span></figure><div><h3>' . e($c['title']) . '</h3>'
                . self::teaser($x['body'] ?? ($c['body'] ?? [])) . '<a class="fx-more" href="#fx-details">جزئیات بیشتر ←</a></div></article>';
        }
        $h .= '</div>';
        if (!empty($f['usp']['points'])) {
            $h .= '<div class="fx-usp"><h3>' . e($f['usp']['title']) . '</h3><ul>';
            foreach ($f['usp']['points'] as $u) $h .= '<li><span>' . self::ico('check') . '</span>' . e($u) . '</li>';
            $h .= '</ul></div>';
        }
        return $h . '</section>';
    }

    private static function variants(array $d, array $f): string
    {
        $h = '<section class="info-panel fx-sec" id="fx-variants">' . self::head('compare', 'مدل‌ها و پکیج‌های موجود', 'تفاوت پیکربندی‌های این دستگاه در یک نگاه');
        $h .= '<div class="fx-variants">';
        foreach ($f['variants'] as $v) {
            $h .= '<article class="fx-var"><figure>' . self::figure($v['image'], $v['name']) . '</figure><h3>' . e($v['name']) . '</h3><ul>';
            foreach ($v['points'] as $p) $h .= '<li><span>' . self::ico('check') . '</span>' . e($p) . '</li>';
            $h .= '</ul><button class="action fx-quote" type="button" data-inquire data-product="' . (int)$d['id'] . '" data-title="' . e($d['p']['title'] . ' — ' . $v['name']) . '" data-brand="' . e((string)($d['brand']['name_fa'] ?? '')) . '">' . self::ico('quote') . 'استعلام این پکیج</button></article>';
        }
        return $h . '</div></section>';
    }

    private static function details(array $d, array $f): string
    {
        $h = '<section class="info-panel fx-sec" id="fx-details">' . self::head('gear', 'جزئیات فنی و امکانات', 'تک‌تک اجزا و قابلیت‌های دستگاه همراه با تصویر');
        $groups = [];
        foreach ($f['details'] as $x) $groups[$x['group'] ?: 'جزئیات'][] = $x;
        foreach ($groups as $g => $items) {
            $h .= '<div class="fx-group"><h3 class="fx-gh">' . e($g) . '<small>' . Text::faDigits((string)count($items)) . ' مورد</small></h3><div class="fx-items">';
            foreach ($items as $i => $x) {
                $img = $x['images'][0] ?? $x['thumb'] ?? '';
                $h .= '<details class="fx-item"' . ($i === 0 ? ' open' : '') . '><summary><span class="fx-th"><figure>' . self::figure($x['thumb'] ?: $img, $x['title']) . '</figure></span><b>' . e($x['title']) . '</b><span class="fold-chev">' . self::ico('chev') . '</span></summary><div class="fx-body">';
                $h .= '<div class="fx-txt">' . self::blocks($x['body']) . '</div>';
                if ($img) $h .= '<figure class="fx-big">' . self::figure($img, $x['title']) . '</figure>';
                foreach ($x['videos'] ?? [] as $vid) $h .= self::player($vid, $x['title']);
                $h .= '</div></details>';
            }
            $h .= '</div></div>';
        }
        return $h . '</section>';
    }

    private static function sheet(array $d, array $f): string
    {
        $sh = $f['sheet']; $vars = $sh['variants'] ?: [];
        $h = '<section class="info-panel fx-sec" id="fx-sheet">' . self::head('tool', 'تجهیزات استاندارد و اختیاری', 'مشخصات و تجهیزات هر پکیج؛ «استاندارد» همراه دستگاه است و «اختیاری» با سفارش اضافه می‌شود');
        $h .= '<ul class="fx-legend"><li><i class="b s">' . self::ico('check') . '</i>استاندارد</li><li><i class="b o">+</i>اختیاری (آپشن)</li><li><i class="b w">≈</i>انتخابی</li><li><i class="b n">–</i>موجود نیست</li></ul>';
        $h .= '<div class="fx-filter"><input type="search" placeholder="جست‌وجو در تجهیزات…" aria-label="جست‌وجو در تجهیزات" data-fx-filter></div>';
        foreach ($sh['sections'] as $i => $s) {
            $h .= '<details class="fx-sheet" open data-fx-sec><summary><b>' . e($s['heading']) . '</b><small>' . Text::faDigits((string)count($s['rows'])) . ' ردیف</small><span class="fold-chev">' . self::ico('chev') . '</span></summary><div class="fx-tbl" role="table" style="--fxv:' . max(1, count($vars)) . '">';
            $h .= '<div class="fx-tr fx-th" role="row"><span class="fx-c">کد</span><span class="fx-l">شرح</span>';
            foreach ($vars as $v) $h .= '<span class="fx-v">' . e($v) . '</span>';
            $h .= '</div>';
            foreach ($s['rows'] as $r) {
                $h .= '<div class="fx-tr" role="row" data-fx-row><span class="fx-c">' . e($r['code'] !== '' ? Text::faDigits($r['code']) : '—') . '</span><span class="fx-l">' . e($r['label']) . '</span>';
                foreach ($r['vals'] as $v) {
                    [$cls, $in] = match ($v) { 'S' => ['s', self::ico('check')], 'O' => ['o', '+'], 'W' => ['w', '≈'], default => ['n', '–'] };
                    $h .= '<span class="fx-v"><i class="b ' . $cls . '" title="' . e(match ($cls) { 's' => 'استاندارد', 'o' => 'اختیاری', 'w' => 'انتخابی', default => 'موجود نیست' }) . '">' . $in . '</i></span>';
                }
                $h .= '</div>';
            }
            $h .= '</div></details>';
        }
        return $h . '<p class="fx-credit">منبع: صفحهٔ رسمی سازنده؛ برای دقت نهایی هر مورد، هنگام استعلام با کارشناسان آریو هماهنگ شود.</p></section>';
    }
}
