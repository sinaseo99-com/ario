<?php
declare(strict_types=1);
namespace Ario;

/** اجزای مشترک صفحه‌های طرح تازه که از کنترلرها (۴۰۴، جست‌وجو) ساخته می‌شوند. متن و ترتیب از طرح گرفته شده است. */
final class Pages
{
    private const K945S = 'https://ario.co/woodmain/sliding-table-saw/%D8%AF%D8%B3%D8%AA%DA%AF%D8%A7%D9%87-%D8%AF%D9%88%D8%B1%DA%A9%D9%86-felder-k945s/';

    /** @param list<array{0:string,1:string,2:string,3:string}> $items href, تصویر، عنوان، توضیح */
    public static function strip(string $title, array $items): string
    {
        $h = '<section class="atlas-strip"><h2>' . e($title) . '</h2><div>';
        foreach ($items as [$href, $img, $t, $sub]) $h .= '<a href="' . e($href) . '"><img alt="" loading="lazy" src="' . e($img) . '"><span><strong>' . e($t) . '</strong><small>' . e($sub) . '</small></span><i>←</i></a>';
        return Links::localize($h . '</div></section>');
    }

    public static function industryItems(bool $contact = false, bool $k945 = true): array
    {
        $i = [['/wood/', '/assets/media/wood-detail.webp', 'ماشین‌آلات چوب', 'برش، سوراخ‌کاری و پرداخت'], ['/metal/', '/assets/media/metal-detail.webp', 'صنعت فلز', 'مشاوره ماشین‌آلات فلز']];
        if ($contact) $i[] = [self::pagePath('contact', '/ارتباط-با-ما/'), '/assets/media/8878607ae7f6.webp', 'شوروم آریو', 'نشانی، ساعات بازدید و تماس'];
        elseif ($k945) $i[] = [self::K945S, '/assets/media/92521b7ea799.webp', 'دورکن فلدر K945S', 'مشخصات و تجهیزات دستگاه'];
        return $i;
    }

    /** مسیر عمومی صفحه CMS با کلید مشخص (از جدول permalinks)، با مقدار پیش‌فرض */
    public static function pagePath(string $key, string $default): string
    {
        try { $p = DB::val("SELECT pl.path_raw FROM {p}permalinks pl JOIN {p}pages pg ON pg.id = pl.target_id AND pl.target_type = 'page' WHERE pg.page_key = ? AND pl.is_canonical = 1 LIMIT 1", [$key]); } catch (\Throwable) { $p = null; }
        return $p ? Text::urlFromPath((string)$p) : $default;
    }

    public static function crumb(string $label): string { return '<nav aria-label="مسیر صفحه" class="crumb"><a href="/">آریو</a> ‹ ' . e($label) . '</nav>'; }

    /** فرم جست‌وجوی مدل (۴۰۴ و صفحه نتایج)؛ یک مقصد برای همه: /?s= */
    public static function findForm(string $value = '', string $cls = 'atlas-find'): string
    {
        return '<form action="/" class="' . $cls . '" method="get" role="search"><label>نام یا کد مدل<input name="s" placeholder="مثلاً K945S" required type="search" autocomplete="off" value="' . e($value) . '"></label><button>جست‌وجو</button></form>';
    }

    public static function notFoundMain(): string
    {
        return '<main class="publication seven" data-page="404">' . self::crumb('صفحه پیدا نشد')
            . '<header class="seven-hero"><div><h1>این صفحه پیدا نشد</h1><p>برای پیدا کردن یک دستگاه، نام مدل را جست‌وجو کنید یا به فهرست محصولات برگردید.</p><nav class="seven-links"><a class="seven-link" href="/">صفحه اصلی<span aria-hidden="true">←</span></a><a class="seven-link" href="/product/">همه محصولات<span aria-hidden="true">←</span></a></nav></div></header>'
            . self::findForm() . self::strip('مسیرهای پیشنهادی', self::industryItems(true)) . '</main>';
    }
}
