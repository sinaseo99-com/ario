<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{Catalog, DB, Http, Settings, Text};

final class SeoController
{
    public function robots(): void
    {
        $index = Settings::get('robots_index') === '1';
        $b = Http::baseUrl();
        $body = $index
            ? "User-agent: *\nDisallow: /admin/\nDisallow: /inquiry\nDisallow: /?s=\nDisallow: /product/?orderby=\nSitemap: $b/sitemap.xml\n"
            : "User-agent: *\nDisallow: /\n# پیش‌نمایش: ایندکس خاموش است (تنظیمات ← ایندکس موتورهای جست‌وجو)\n";
        Http::text($body);
    }

    /** فقط محتوای منتشرشده و قابل‌مشاهده در کاتالوگ؛ پیش‌نویس و hidden نمی‌آید */
    public function sitemap(): void
    {
        $b = Http::baseUrl();
        if (Settings::get('robots_index') !== '1') Http::text('<?xml version="1.0" encoding="UTF-8"?><!-- پیش‌نمایش: ایندکس خاموش؛ نقشهٔ سایت خالی است --><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>', 'application/xml');
        $x = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        $x .= '<url><loc>' . e($b . '/') . '</loc></url>';
        $rows = DB::all("SELECT pl.path_raw, p.updated_at FROM {p}products p JOIN {p}permalinks pl ON pl.target_id = p.id AND pl.target_type = 'product' AND pl.is_canonical = 1 WHERE " . Catalog::LIST_WHERE . ' ORDER BY p.id');
        foreach ($rows as $r) $x .= '<url><loc>' . e($b . Text::urlFromPath($r['path_raw'])) . '</loc><lastmod>' . substr(str_replace(' ', 'T', $r['updated_at']), 0, 10) . '</lastmod></url>';
        $noindex = ['cart', 'checkout', 'account', 'account-security', 'proforma'];
        foreach (DB::all("SELECT pl.path_raw, pg.updated_at FROM {p}pages pg JOIN {p}permalinks pl ON pl.target_type = 'page' AND pl.target_id = pg.id AND pl.is_canonical = 1 WHERE pg.status = 'published' AND pg.template = 'page' AND pg.page_key NOT IN ('" . implode("','", $noindex) . "') ORDER BY pg.id") as $r)
            $x .= '<url><loc>' . e($b . Text::urlFromPath($r['path_raw'])) . '</loc><lastmod>' . substr(str_replace(' ', 'T', $r['updated_at']), 0, 10) . '</lastmod></url>';
        // مجله: خانه، موضوع‌ها و نویسنده‌ها (صفحهٔ ۱) و مقاله‌ها؛ lastmod فقط از تاریخ واقعی منبع (به‌روزرسانی، وگرنه انتشار)، وگرنه حذف می‌شود
        $x .= '<url><loc>' . e($b . '/blog/') . '</loc></url>';
        foreach (array_keys(\Ario\Journal::TOPICS) as $slug) $x .= '<url><loc>' . e($b . \Ario\Journal::topicUrl($slug)) . '</loc></url>';
        foreach (DB::all("SELECT slug FROM {p}authors a WHERE EXISTS (SELECT 1 FROM {p}articles x WHERE x.author_id = a.id AND x.status = 'published')") as $r) $x .= '<url><loc>' . e($b . \Ario\Journal::authorUrl($r['slug'])) . '</loc></url>';
        foreach (DB::all("SELECT pl.path_raw, a.modified_source, a.published_at, a.body_html FROM {p}articles a JOIN {p}permalinks pl ON pl.target_type = 'article' AND pl.target_id = a.id AND pl.is_canonical = 1 WHERE a.status = 'published' ORDER BY a.id") as $r) {
            if (mb_strlen(trim(Text::plain((string)$r['body_html']))) < 40) continue;      // بدنهٔ خالی: noindex است و در نقشه نمی‌آید
            $lm = \Ario\Journal::iso((string)($r['modified_source'] ?: $r['published_at']));
            $x .= '<url><loc>' . e($b . Text::urlFromPath($r['path_raw'])) . '</loc>' . ($lm ? '<lastmod>' . substr($lm, 0, 10) . '</lastmod>' : '') . '</url>';
        }
        $x .= '</urlset>';
        Http::text($x, 'application/xml');
    }
}
