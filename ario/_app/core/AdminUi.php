<?php
declare(strict_types=1);
namespace Ario;

/** پوستهٔ پنل (منوی کناری، جست‌وجوی سراسری، مسیر صفحه). منوها بر اساس مجوز نقش فیلتر می‌شوند. */
final class AdminUi
{
    /** [گروه => [[مسیر، عنوان، مجوز، آیکون]]] */
    public const MENU = [
        'میز کار' => [['', 'نمای کلی', 'inquiries.view', 'home'], ['inquiries', 'صندوق درخواست‌ها', 'inquiries.view', 'inbox'], ['forms', 'فرم‌ها', 'forms.view', 'form'], ['feedback', 'دیدگاه‌ها', 'comments', 'chat']],
        'کاتالوگ' => [['products', 'محصولات', 'products', 'box'], ['categories', 'دسته‌های محصول', 'products', 'grid'], ['brands', 'برندها', 'brands', 'tag'], ['catalog-docs', 'کاتالوگ و اسناد', 'blocks', 'file']],
        'انتشار محتوا' => [['pages', 'برگه‌ها', 'pages.edit', 'layout'], ['articles', 'مقالات', 'articles', 'pen'], ['topics', 'دسته‌های مقاله', 'articles', 'grid'], ['authors', 'نویسندگان', 'authors', 'user'], ['media', 'کتابخانه رسانه', 'media', 'image']],
        'طراحی سایت' => [['design', 'ویرایشگر سایت', 'design.page', 'layers'], ['landings', 'صفحه‌ساز (ورودی‌ها)', 'blocks', 'layout'], ['menus', 'منو و فوتر', 'blocks', 'menu'], ['blocks', 'بلوک‌های خانه', 'blocks', 'sliders']],
        'مدیریت' => [['redirects', 'تغییر مسیرها', 'settings', 'link'], ['users', 'کاربران و نقش‌ها', 'users', 'key'], ['settings', 'تنظیمات سایت', 'settings', 'sliders'], ['history', 'تاریخچه تغییرات', 'settings', 'clock'], ['backups', 'پشتیبان‌گیری', 'settings', 'save'], ['import', 'ورود داده', 'import', 'file'], ['migration', 'مهاجرت داده', 'settings', 'file'], ['review', 'موارد برای بازبینی', 'products', 'check']],
    ];
    private const ICONS = ['home' => 'M3 10l9-7 9 7v11h-7v-7h-4v7H3z', 'box' => 'M3 7l9-5 9 5v10l-9 5-9-5z M3 7l9 5 9-5 M12 12v10', 'inbox' => 'M3 14l3-10h12l3 10v6H3z M3 14h5l2 3h4l2-3h5', 'form' => 'M5 3h14v18H5z M8 8h8 M8 12h8 M8 16h4', 'chat' => 'M3 4h18v13H9l-6 4z M7 9h10 M7 12h6', 'grid' => 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z', 'tag' => 'M3 3h9l9 9-9 9-9-9z M7 7h1', 'sliders' => 'M3 6h7m4 0h7 M3 12h12m4 0h2 M3 18h3m4 0h11 M10 3v6m5 0v6m-9 0v6', 'file' => 'M5 2h9l5 5v15H5z M14 2v6h5 M8 12h8m-8 4h6', 'layout' => 'M3 4h18v16H3z M3 9h18 M15 9v11', 'pen' => 'M4 16L16 4l4 4L8 20l-5 1z M13 7l4 4', 'user' => 'M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0 M4 21v-2a8 7 0 0 1 16 0v2', 'image' => 'M3 4h18v16H3z M4 18l6-7 4 4 3-3 4 5 M16 8h1', 'layers' => 'M2 7l10-5 10 5-10 5z M2 12l10 5 10-5 M2 17l10 5 10-5', 'menu' => 'M3 6h18M3 12h18M3 18h18', 'search' => 'M17 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0 M15 15l6 6', 'link' => 'M9 15l6-6 M8 16l-1 1a3 3 0 0 1-4-4l4-4a3 3 0 0 1 4 0 M16 8l1-1a3 3 0 0 1 4 4l-4 4a3 3 0 0 1-4 0', 'key' => 'M13 8a5 5 0 1 1 4 5l-8 8H5v-4z', 'clock' => 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0 M12 6v6l4 2', 'save' => 'M4 3h13l4 4v14H3V3z M8 3v6h8V3 M7 21v-8h10v8', 'check' => 'M4 12l5 5L20 6'];

    public static function icon(string $n): string
    {
        return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round"><path d="' . (self::ICONS[$n] ?? self::ICONS['file']) . '"/></svg>';
    }

    public static function menu(string $path): string
    {
        $h = '';
        foreach (self::MENU as $group => $items) {
            $rows = '';
            foreach ($items as [$seg, $label, $perm, $ic]) {
                if (!Auth::can($perm)) continue;
                $active = $seg === '' ? ($path === '' || $path === 'dashboard') : ($path === $seg || str_starts_with($path, $seg . '/'));
                $rows .= '<a href="/admin/' . e($seg) . '"' . ($active ? ' class="active" aria-current="page"' : '') . '>' . self::icon($ic) . '<span>' . e($label) . '</span></a>';
            }
            if ($rows !== '') $h .= '<small>' . e($group) . '</small>' . $rows;
        }
        return $h;
    }

    public static function shell(string $title, string $body, string $flash, string $token): string
    {
        $u = Auth::user();
        $base = Base::prefix();
        $path = trim((string)preg_replace('#^' . preg_quote(trim($base, '/'), '#') . '/admin/?#', '', parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: ''), '/');
        $side = $u ? '<aside id="side" aria-label="منوی پنل"><div class="identity"><img alt="آریو" src="/assets/media/ario.png"><b>پنل مدیریت</b></div><nav>' . self::menu($path) . '</nav>'
            . '<div class="foot"><span class="avatar" aria-hidden="true">' . e(mb_substr((string)($u['display_name'] ?: $u['username']), 0, 1)) . '</span><div><b>' . e((string)($u['display_name'] ?: $u['username'])) . '</b><small>' . e(self::roleLabel((string)$u['role'])) . '</small></div>'
            . '<form method="post" action="/admin/logout">' . $token . '<button type="submit" class="plain" aria-label="خروج از پنل">خروج</button></form></div></aside>' : '';
        $bar = $u ? '<header id="bar"><form class="find" action="/admin/search" method="get" role="search">' . self::icon('search') . '<input name="q" type="search" placeholder="جست‌وجو در پنل: محصول، مقاله، برگه، مدل…" aria-label="جست‌وجو در پنل" autocomplete="off"></form><span class="bar-actions"><a class="ghost-btn" href="/" target="_blank" rel="noopener">مشاهدهٔ سایت ↗</a></span><button type="button" class="menu-toggle" aria-label="باز و بسته کردن منو" data-menu-toggle>☰</button></header>' : '';
        return '<!doctype html><html dir="rtl" lang="fa"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . e($title) . ' | پنل آریو</title><link rel="stylesheet" href="/assets/admin.css?v=' . ARIO_VERSION . '"><link rel="stylesheet" href="/assets/admin-shell.css?v=' . ARIO_VERSION . '"><link rel="stylesheet" href="/assets/admin-ws.css?v=' . ARIO_VERSION . '"></head><body class="' . ($u ? 'with-side' : 'bare') . '">'
            . $side . '<div class="shell">' . $bar . '<main class="adm" id="main"><div class="title"><div>' . self::crumbHtml($path, $title) . '<h1>' . e($title) . '</h1></div>' . (self::$actions !== '' ? '<div class="actions">' . self::$actions . '</div>' : '') . '</div>' . $flash . $body . '</main></div><script src="/assets/admin.js?v=' . ARIO_VERSION . '" defer></script><script src="/assets/admin-shell.js?v=' . ARIO_VERSION . '" defer></script><script src="/assets/admin-ws.js?v=' . ARIO_VERSION . '" defer></script></body></html>';
    }

    /** دکمهٔ اقدام اصلی صفحه (در نوار عنوان) و مسیر راهنما؛ کنترلر پیش از page() مقدار می‌دهد */
    public static string $actions = '';
    public static ?array $crumbs = null;

    /** سطر هویت: عنوان، نشانی/نامک کوتاه (LTR)، تصویر یا حرف اول */
    public static function identity(string $title, string $href, string $sub = '', ?string $img = null): string
    {
        $pic = $img ? '<img class="record-photo" alt="" loading="lazy" src="' . e($img) . '">' : '<span class="record-initial" aria-hidden="true">' . e(mb_substr(trim($title) !== '' ? trim($title) : '؟', 0, 1)) . '</span>';
        return '<a class="record" href="' . e($href) . '">' . $pic . '<span><b>' . e($title !== '' ? $title : '(بدون عنوان)') . '</b>' . ($sub !== '' ? '<small><bdi dir="ltr">' . e($sub) . '</bdi></small>' : '') . '</span></a>';
    }

    /** نشان وضعیت متنی (نقطهٔ رنگی + متن؛ رنگ تنها معنا نمی‌رساند) */
    public static function badge(string $text, string $tone = ''): string
    {
        return '<span class="badge ' . e($tone) . '">' . e($text) . '</span>';
    }

    private static function crumbHtml(string $path, string $title): string
    {
        $c = self::$crumbs;
        if ($c === null) {
            $c = []; $first = explode('/', $path)[0] ?? '';
            foreach (self::MENU as $group => $items) foreach ($items as [$seg, $label]) {
                if ($seg !== '' && $seg === $first) { $c = [['پنل', '/admin'], [$group, null], [$label, str_contains($path, '/') ? '/admin/' . $seg . '?back=1' : null]]; }
            }
            if (!$c) $c = [['پنل', '/admin']];
        }
        $h = '<nav class="location" aria-label="مسیر صفحه">';
        foreach ($c as $i => [$t, $href]) $h .= ($i ? '<span aria-hidden="true">/</span>' : '') . ($href ? '<a href="' . e($href) . '">' . e($t) . '</a>' : '<span>' . e($t) . '</span>');
        return $h . '</nav>';
    }

    public static function roleLabel(string $r): string { return ['admin' => 'مدیر', 'editor' => 'ویراستار', 'sales' => 'کارشناس فروش'][$r] ?? $r; }

    /** برچسب دامنهٔ اثر: نشان می‌دهد ذخیره چه چیزی را در سایت تغییر می‌دهد */
    public static function scope(string $kind, string $text, array $links = []): string
    {
        $lab = ['global' => 'سراسری سایت', 'template' => 'همهٔ صفحه‌های این قالب', 'record' => 'فقط همین مورد'][$kind] ?? $kind;
        $l = '';
        foreach ($links as $x) $l .= ' <a class="scope-link" href="' . e((string)$x[1]) . '"' . (!empty($x[2]) ? ' target="_blank" rel="noopener"' : '') . '>' . e((string)$x[0]) . (!empty($x[2]) ? ' ↗' : ' ←') . '</a>';
        return '<p class="scope scope-' . e($kind) . '" role="note"><b>دامنهٔ اثر: ' . e($lab) . '</b> ' . e($text) . $l . '</p>';
    }
}
