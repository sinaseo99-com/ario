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
        if (($page['template'] ?? 'page') === 'landing') { (new LandingController())->industry($page, $canonicalPath); return; }
        $isPublished = $page['status'] === 'published';
        $preview = false;
        if (!$isPublished) { if (\Ario\Auth::user() && \Ario\Auth::can('settings') && \Ario\Http::get('preview') === '1') $preview = true; else \Ario\App::notFound(); }
        header('Content-Type: text/html; charset=utf-8');
        if ($preview) header('Cache-Control: no-store');
        echo $this->render($page, $html, $canonicalPath, $preview);
    }

    /** رندر کامل صفحه از یک HTML دلخواه (برای نمایش عمومی و پیش‌نمایش ذخیره‌نشده پنل) */
    public function render(array $page, string $html, string $canonicalPath, bool $preview = false): string
    {
        $main = Tpl::fill($html);
        $url = Text::urlFromPath($canonicalPath);
        $robots = $preview || in_array($page['page_key'], self::NOINDEX, true) ? 'noindex,follow' : 'index,follow';
        $crumbs = [['name' => 'آریو', 'url' => '/'], ['name' => $page['title'], 'url' => $url]];
        if ($preview) $main = '<div class="preview-bar" style="background:#fff4d6;color:#5a4300;padding:8px 16px;text-align:center;font-size:.9rem">پیش‌نمایش خصوصی؛ این نسخه هنوز برای عموم منتشر نشده است.</div>' . $main;
        return Layout::page(['title' => ($page['seo_title'] ?: $page['title']) . ' | ' . Settings::get('site_name'), 'description' => (string)$page['seo_description'] ?: Text::truncate(Text::plain($main), 160), 'canonical' => Seo::canon($page['seo_canonical'] ?? null, $url), 'robots' => $robots,
            'jsonld' => [Seo::organization(), Seo::breadcrumbs($crumbs)], 'css' => 'seven', 'js' => ['navigation', 'finish', 'page-motion', 'inquiry', 'search', 'seven']], $main);
    }
}
