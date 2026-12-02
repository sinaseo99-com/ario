<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{DB, Layout, Seo, Settings, Text, Tpl};

/** صفحه‌های شرکتی/خدماتی CMS (درباره، تماس، خدمات، تاریخچه، قوانین، کاتالوگ، سبد/تسویه غیرفعال …) با محتوای قابل‌ویرایش در پنل */
final class PageController
{
    private const NOINDEX = ['cart', 'checkout', 'account', 'account-security', 'proforma'];

    public function show(array $page, string $requestPath, string $canonicalPath): void
    {
        $block = DB::one("SELECT data FROM {p}page_blocks WHERE page_id = ? AND enabled = 1 AND type = 'html_static' ORDER BY position LIMIT 1", [$page['id']]);
        $html = (string)(json_decode((string)($block['data'] ?? ''), true)['html'] ?? '');
        $main = Tpl::fill($html);
        if (($page['template'] ?? 'page') === 'landing') { (new LandingController())->industry($page, $canonicalPath); return; }
        $isPublished = $page['status'] === 'published';
        if (!$isPublished) \Ario\App::notFound();
        $url = Text::urlFromPath($canonicalPath);
        $robots = in_array($page['page_key'], self::NOINDEX, true) ? 'noindex,follow' : 'index,follow';
        $crumbs = [['name' => 'آریو', 'url' => '/'], ['name' => $page['title'], 'url' => $url]];
        header('Content-Type: text/html; charset=utf-8');
        echo Layout::page(['title' => ($page['seo_title'] ?: $page['title']) . ' | ' . Settings::get('site_name'), 'description' => (string)$page['seo_description'] ?: Text::truncate(Text::plain($main), 160), 'canonical' => $url, 'robots' => $robots,
            'jsonld' => [Seo::organization(), Seo::breadcrumbs($crumbs)], 'css' => 'publication', 'js' => ['navigation', 'finish', 'page-motion', 'inquiry', 'search']], $main);
    }
}
