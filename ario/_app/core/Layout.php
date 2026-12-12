<?php
declare(strict_types=1);
namespace Ario;

/** اسکلت مشترک صفحات عمومی: head، هدر، فوتر، دیالوگ‌ها و اسکریپت‌ها (از طراحی تولید شده‌اند). */
final class Layout
{
    private const BASE_CSS = ['design', 'studio', 'collection', 'editorial', 'finish', 'modern', 'motion'];
    /** بسته‌های CSS هر نوع صفحه (ترتیب مطابق HTML طرح)؛ ario.css همیشه آخر است */
    public static function css(array|string $kind): array
    {
        if (is_array($kind)) return $kind;
        $extra = match ($kind) {
            'plp' => ['catalog', 'catalog-guides', 'catalog-choices', 'catalog-icons', 'publication'],
            'pdp' => ['catalog', 'catalog-choices', 'catalog-icons', 'pdp', 'publication', 'pdp-plus'],
            'landing' => ['catalog', 'catalog-guides', 'catalog-choices', 'industries', 'catalog-icons', 'publication', 'atlas', 'industry-edition'],
            'publication' => ['catalog-guides', 'industries', 'catalog-icons', 'publication'],
            'seven' => ['catalog', 'catalog-guides', 'industries', 'catalog-icons', 'publication', 'seven', 'company-edition'],
            'home' => ['catalog-icons', 'publication', 'atlas'],
            'journal' => ['catalog-guides', 'industries', 'catalog-icons', 'publication', 'magazine', 'journal-edition', 'journal-layout', 'journal-discovery', 'journal-site'],
            default => [],
        };
        return array_merge(self::BASE_CSS, $extra, ['shared-navigation', 'ario']);
    }
    /**
     * @param array{title:string,description?:string,canonical?:string,robots?:string,og_image?:?string,og_type?:string,jsonld?:array,css?:array,js?:array,body_class?:string} $m
     */
    /** نسخهٔ دارایی = نسخه سایت + زمان ویرایش فایل؛ با جایگزینی فایل‌ها، مرورگر/کش هاست نسخه قدیمی را نگه نمی‌دارد */
    private static function ver(string $file): string
    {
        $t = @filemtime(ARIO_ROOT . '/assets/' . $file);
        return ARIO_VERSION . ($t ? '.' . base_convert((string)$t, 10, 36) : '');
    }
    /** حالت ضبط: به‌جای ساخت HTML، فقط JSON-LD همان صفحه را برمی‌گرداند (پیش‌نمایش پنل با همان سازندهٔ عمومی) */
    public static bool $capture = false; public static ?array $captured = null;
    public static function page(array $m, string $main): string
    {
        if (self::$capture) { self::$captured = $m['jsonld'] ?? []; throw new \RuntimeException('ARIO_LD_CAPTURED'); }
        $robotsGlobal = Settings::get('robots_index') === '1';
        $robots = $m['robots'] ?? ($robotsGlobal ? 'index,follow' : 'noindex,nofollow');
        if (!$robotsGlobal) $robots = 'noindex,nofollow';                    // پیش‌نمایش: هیچ صفحه‌ای ایندکس نمی‌شود
        $css = self::css($m['css'] ?? 'base');
        $js = $m['js'] ?? ['navigation', 'finish', 'page-motion', 'search'];
        if (is_string($js)) $js = [$js];
        // لایهٔ طراحی پنل: بنرها و بخش‌ها بر پایهٔ قالب (tpl) و مورد (rec) همین صفحه
        $tpl = (string)($m['tpl'] ?? Design::$tpl); $rec = (string)($m['rec'] ?? Design::$rec);
        $ban = Design::banners($tpl, $rec); $faq = [];
        $secHtml = ($tpl !== '' ? Design::sectionsHtml(Design::sections('template', $tpl), $faq, 'template') : '') . ($rec !== '' ? Design::sectionsHtml(Design::sections('record', $rec), $faq, 'record') : '');
        if ($ban['top'] . $ban['before_footer'] . $secHtml !== '') $css[] = 'design-site';
        if ($faq) { $m['jsonld'] = array_merge($m['jsonld'] ?? [], [['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']]], $faq)]]); }
        if (Design::previewing()) $robots = 'noindex,nofollow';
        $title = e($m['title']);
        $desc = e($m['description'] ?? '');
        $canon = !empty($m['canonical']) ? Seo::abs($m['canonical']) : '';
        $og = !empty($m['og_image']) ? Seo::mediaAbs($m['og_image']) : Seo::abs((string)Settings::get('default_og_image'));
        $h = '<!DOCTYPE html><html dir="rtl" lang="fa"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
        $h .= '<title>' . $title . '</title>';
        if ($desc !== '') $h .= '<meta name="description" content="' . $desc . '">';
        $h .= '<meta name="robots" content="' . e($robots) . '">';
        if ($canon !== '') $h .= '<link rel="canonical" href="' . e($canon) . '">';
        $h .= '<meta property="og:locale" content="fa_IR"><meta property="og:site_name" content="' . e((string)Settings::get('site_name')) . '">';
        $h .= '<meta property="og:type" content="' . e($m['og_type'] ?? 'website') . '"><meta property="og:title" content="' . $title . '">';
        if ($desc !== '') $h .= '<meta property="og:description" content="' . $desc . '">';
        if ($canon !== '') $h .= '<meta property="og:url" content="' . e($canon) . '">';
        $h .= '<meta property="og:image" content="' . e($og) . '"><meta name="twitter:card" content="summary_large_image">';
        $h .= '<link rel="preload" href="/assets/media/fa.woff2" as="font" type="font/woff2" crossorigin>';
        foreach ($css as $c) $h .= '<link rel="stylesheet" href="/assets/' . $c . '.css?v=' . self::ver($c . '.css') . '">';
        foreach ($m['jsonld'] ?? [] as $g) $h .= Seo::ldScript($g);
        $h .= '</head><body class="' . e($m['body_class'] ?? 'v1') . '">';
        $h .= (Design::showUtility() ? Tpl::generated('utility.html') : '') . Tpl::generated('header.html') . $ban['top'];
        $h .= $main . $secHtml . $ban['before_footer'];
        $h .= Tpl::generated('footer.html') . Tpl::generated('menu_dialog.html') . Tpl::generated('inline_menu.js.html') . Tpl::generated('credential_dialog.html');
        if (Design::previewing() && ($_GET['ario_edit'] ?? '') === '1') $h .= '<link rel="stylesheet" href="/assets/design-pick.css?v=' . self::ver('design-pick.css') . '"><script>window.ARIO_PICK=' . json_encode(['tpl' => $tpl, 'rec' => $rec], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';</script><script defer src="/assets/design-pick.js?v=' . self::ver('design-pick.js') . '"></script>';
        foreach ($js as $j) $h .= '<script defer src="/assets/' . $j . '.js?v=' . self::ver($j . '.js') . '"></script>';
        return $h . '</body></html>';
    }
}
