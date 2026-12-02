<?php
declare(strict_types=1);
namespace Ario;

/** اسکلت مشترک صفحات عمومی: head، هدر، فوتر، دیالوگ‌ها و اسکریپت‌ها (از طراحی تولید شده‌اند). */
final class Layout
{
    /**
     * @param array{title:string,description?:string,canonical?:string,robots?:string,og_image?:?string,og_type?:string,jsonld?:array,css?:array,js?:array,body_class?:string} $m
     */
    public static function page(array $m, string $main): string
    {
        $robotsGlobal = Settings::get('robots_index') === '1';
        $robots = $m['robots'] ?? ($robotsGlobal ? 'index,follow' : 'noindex,nofollow');
        if (!$robotsGlobal) $robots = 'noindex,nofollow';                    // پیش‌نمایش: هیچ صفحه‌ای ایندکس نمی‌شود
        $css = $m['css'] ?? ['design', 'studio', 'collection', 'editorial', 'finish', 'modern'];
        $js = $m['js'] ?? ['navigation', 'finish'];
        $title = e($m['title']);
        $desc = e($m['description'] ?? '');
        $canon = !empty($m['canonical']) ? Seo::abs($m['canonical']) : '';
        $og = !empty($m['og_image']) ? Seo::abs($m['og_image']) : Seo::abs((string)Settings::get('default_og_image'));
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
        foreach ($css as $c) $h .= '<link rel="stylesheet" href="/assets/' . $c . '.css?v=' . ARIO_VERSION . '">';
        foreach ($m['jsonld'] ?? [] as $g) $h .= Seo::ldScript($g);
        $h .= '</head><body class="' . e($m['body_class'] ?? 'v1') . '">';
        $h .= Tpl::generated('utility.html') . Tpl::generated('header.html');
        $h .= $main;
        $h .= Tpl::generated('footer.html') . Tpl::generated('menu_dialog.html') . Tpl::generated('inline_menu.js.html') . Tpl::generated('credential_dialog.html');
        foreach ($js as $j) $h .= '<script defer src="/assets/' . $j . '.js?v=' . ARIO_VERSION . '"></script>';
        return $h . '</body></html>';
    }
}
