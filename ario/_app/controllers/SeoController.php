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
        $x = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        $x .= '<url><loc>' . e($b . '/') . '</loc></url>';
        $rows = DB::all("SELECT pl.path_raw, p.updated_at FROM {p}products p JOIN {p}permalinks pl ON pl.target_id = p.id AND pl.target_type = 'product' AND pl.is_canonical = 1 WHERE " . Catalog::LIST_WHERE . ' ORDER BY p.id');
        foreach ($rows as $r) $x .= '<url><loc>' . e($b . Text::urlFromPath($r['path_raw'])) . '</loc><lastmod>' . substr(str_replace(' ', 'T', $r['updated_at']), 0, 10) . '</lastmod></url>';
        $x .= '</urlset>';
        Http::text($x, 'application/xml');
    }
}
