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
        if (!$isPublished) { if (\Ario\Auth::user() && \Ario\Auth::can('pages.edit') && \Ario\Http::get('preview') === '1') $preview = true; else \Ario\App::notFound(); }
        header('Content-Type: text/html; charset=utf-8');
        if ($preview) header('Cache-Control: no-store');
        echo $this->render($page, $html, $canonicalPath, $preview);
    }

    /** نوع اسکیمای هر صفحه از کلید صفحه: درباره/تماس/خدمات/فهرست کاتالوگ؛ بقیه WebPage. خدمات گره Service با ارائه‌دهندهٔ سازمان دارد (بدون قیمت/امتیاز). */
    private static function ld(array $page, string $url, string $canon, string $desc, array $crumbs): array
    {
        $type = ['about' => 'AboutPage', 'contact' => 'ContactPage', 'catalog-library' => 'CollectionPage'][$page['page_key']] ?? 'WebPage';
        $name = (string)($page['seo_title'] ?: $page['title']);
        $g = Seo::graph($type, $name, Seo::abs($canon), $desc, $crumbs);
        if ($page['page_key'] === 'service') {
            $g['@graph'][] = ['@type' => 'Service', '@id' => Seo::abs($canon) . '#service', 'name' => (string)$page['title'], 'url' => Seo::abs($canon), 'inLanguage' => 'fa-IR', 'areaServed' => ['@type' => 'Country', 'name' => 'ایران'], 'provider' => ['@id' => \Ario\Http::baseUrl() . '/#organization']];
            $g['@graph'][2]['mainEntity'] = ['@id' => Seo::abs($canon) . '#service'];
        }
        return $g;
    }

    /** رندر کامل صفحه از یک HTML دلخواه (برای نمایش عمومی و پیش‌نمایش ذخیره‌نشده پنل) */
    public function render(array $page, string $html, string $canonicalPath, bool $preview = false): string
    {
        \Ario\Design::ctx(($page['template'] ?? 'page') === 'landing' ? 'landing' : (($page['page_key'] ?? '') === 'home' ? 'page' : 'page'), 'page:' . (int)($page['id'] ?? 0));
        $main = Tpl::fill($html);
        $url = Text::urlFromPath($canonicalPath);
        $robots = $preview || in_array($page['page_key'], self::NOINDEX, true) ? 'noindex,follow' : 'index,follow';
        $crumbs = [['name' => 'آریو', 'url' => '/'], ['name' => $page['title'], 'url' => $url]];
        if ($preview) $main = '<div class="preview-bar" style="background:#fff4d6;color:#5a4300;padding:8px 16px;text-align:center;font-size:.9rem">پیش‌نمایش خصوصی؛ این نسخه هنوز برای عموم منتشر نشده است.</div>' . $main;
        return Layout::page(['title' => ($page['seo_title'] ?: $page['title']) . ' | ' . Settings::get('site_name'), 'description' => (string)$page['seo_description'] ?: Text::truncate(Text::plain($main), 160), 'canonical' => Seo::canon($page['seo_canonical'] ?? null, $url), 'robots' => $robots,
            'jsonld' => [self::ld($page, $url, Seo::canon($page['seo_canonical'] ?? null, $url), (string)$page['seo_description'] ?: Text::truncate(Text::plain($main), 160), $crumbs)], 'css' => 'seven', 'js' => ['navigation', 'finish', 'page-motion', 'inquiry', 'search', 'seven']], $main);
    }
}
