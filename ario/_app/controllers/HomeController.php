<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{Catalog, DB, Layout, Seo, Settings, Tpl, Text};

final class HomeController
{
    public function index(): void
    {
        \Ario\Design::ctx('home');
        $page = DB::one("SELECT * FROM {p}pages WHERE page_key = 'home' AND locale = 'fa' AND status = 'published'");
        if (!$page) \Ario\App::notFound();
        $blocks = DB::all('SELECT * FROM {p}page_blocks WHERE page_id = ? AND enabled = 1 ORDER BY position, id', [$page['id']]);
        $main = '<main>';
        foreach ($blocks as $b) {
            $d = json_decode((string)$b['data'], true) ?: [];
            $file = basename((string)($d['file'] ?? ''));
            if ($b['type'] === 'html_static' && $file !== '') $main .= Tpl::generated($file);
            elseif ($b['type'] === 'product_showcase') $main .= $this->showcase($file);
        }
        $main .= '</main>';
        header('Content-Type: text/html; charset=utf-8');
        echo Layout::page([
            'title' => $page['seo_title'] ?: $page['title'], 'description' => (string)$page['seo_description'], 'canonical' => '/',
            'jsonld' => [Seo::graph('WebPage', (string)($page['seo_title'] ?: $page['title']), \Ario\Http::baseUrl() . '/', (string)$page['seo_description'])],
            'css' => 'home', 'body_class' => 'v1 atlas-index',
            'js' => ['studio', 'collection', 'navigation', 'finish', 'page-motion', 'model-rails', 'search'],
        ], $main);
    }

    /** ویترین: کارت‌ها از رکوردهای واقعی دیتابیس؛ فیلتر خانواده همان رفتار طراحی را دارد */
    private function showcase(string $file): string
    {
        $items = Catalog::showcase();
        $first = ''; $rest = '';
        foreach ($items as $i => $p) { if ($i < 4) $first .= Catalog::cardHtml($p); else $rest .= Catalog::cardHtml($p); }
        $more = $rest !== '' ? '<details><summary>مشاهده سایر دستگاه‌ها</summary><div class="products">' . $rest . '</div></details>' : '';
        $n = count($items);
        $label = $n ? Text::faDigits((string)$n) . ' دستگاه' : 'هنوز دستگاهی برای ویترین انتخاب نشده';
        $html = Tpl::generated($file, ['cards_first' => $first, 'more' => $more, 'count_label' => e($label)]);
        return $html;
    }
}
