<?php
declare(strict_types=1);
namespace Ario;

/** منوی اصلی، نوار بالا و ستون‌های فوتر از جدول menu_items؛ نشانه‌گذاری دقیقاً همان طرح تحویلی است. */
final class Nav
{
    public const MENUS = ['header' => 'منوی اصلی (سربرگ)', 'utility' => 'نوار بالای سایت', 'footer' => 'ستون‌های پیوند فوتر'];

    public static function seedIfEmpty(): void
    {
        if ((int)DB::val('SELECT COUNT(*) FROM {p}menu_items') > 0) return;
        foreach (json_decode((string)file_get_contents(ARIO_APP . '/seed/menu-items.json'), true) ?: [] as $i)
            DB::insert('menu_items', ['menu' => $i['menu'], 'section' => $i['section'], 'subgroup' => $i['subgroup'], 'kind' => $i['kind'], 'title' => $i['title'], 'url' => $i['url'], 'badge' => $i['badge'], 'image' => $i['image'], 'position' => $i['position'], 'visible' => 1]);
    }

    /** @return list<array<string,mixed>> */
    public static function items(string $menu, bool $onlyVisible = true): array
    {
        return Cache::remember('nav:' . $menu . ($onlyVisible ? ':v' : ':a'), 600, function () use ($menu, $onlyVisible) {
            self::seedIfEmpty();
            return DB::all('SELECT * FROM {p}menu_items WHERE menu = ?' . ($onlyVisible ? ' AND visible = 1' : '') . ' ORDER BY position, id', [$menu]);
        });
    }

    /** نشانی‌ها فقط http(s)، مسیر نسبی، #، tel: و mailto: و توکن تنظیمات */
    public static function safeUrl(string $u): bool { return (bool)preg_match('~^(https?://|/|#|tel:|mailto:|\{\{[a-z0-9_]+\}\})~i', $u) && !preg_match('~^\s*javascript:~i', $u); }

    private static function a(array $i, string $cls = ''): string
    {
        $u = self::safeUrl((string)$i['url']) ? $i['url'] : '#';
        return '<a' . ($cls !== '' ? ' class="' . $cls . '"' : '') . ' href="' . e($u) . '">' . e($i['title']) . ($i['badge'] !== '' ? ' <small class="nav-badge">' . e($i['badge']) . '</small>' : '') . '</a>';
    }

    private static function groupBySection(array $items): array
    {
        $g = [];
        foreach ($items as $i) $g[$i['section']][] = $i;
        return $g;
    }

    public static function header(): string
    {
        $h = '';
        foreach (self::groupBySection(self::items('header')) as $sec => $items) {
            $h .= '<details class="disclosure" name="primary-menu"><summary>' . e((string)$sec) . '</summary><div class="mega">';
            $subs = [];
            foreach ($items as $i) if ($i['kind'] === 'link') $subs[$i['subgroup']][] = $i;
            foreach ($subs as $sub => $links) { $h .= '<div class="nav-group">' . ($sub !== '' ? '<h3>' . e((string)$sub) . '</h3>' : ''); foreach ($links as $l) $h .= self::a($l); $h .= '</div>'; }
            foreach ($items as $i) if ($i['kind'] === 'feature') {
                $u = self::safeUrl((string)$i['url']) ? $i['url'] : '#';
                $h .= '<a class="nav-feature" href="' . e($u) . '">' . ($i['image'] !== '' ? '<img alt="" loading="lazy" src="' . e($i['image']) . '">' : '') . '<b>' . e($i['title']) . '</b>' . ($i['badge'] !== '' ? '<small class="nav-badge">' . e($i['badge']) . '</small>' : '') . '</a>';
            }
            $h .= '</div></details>';
        }
        return $h;
    }

    public static function utility(): string { return implode('', array_map(fn($i) => self::a($i), self::items('utility'))); }

    public static function footerCols(): string
    {
        $h = '';
        foreach (self::groupBySection(self::items('footer')) as $sec => $items) $h .= '<div><h3>' . e((string)$sec) . '</h3>' . implode('', array_map(fn($i) => self::a($i), $items)) . '</div>';
        return $h;
    }
}
