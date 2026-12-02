<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{Catalog, DB, Http, Layout, Settings, Text};

/**
 * فهرست موقت برای کامل بودن مسیر خانه ← دسته ← محصول ← برند.
 * قالب نهایی دسته/برند (فیلتر فنی، مرتب‌سازی، FAQ) مرحله بعد است؛ اینجا فقط اعضای واقعی و صفحه‌بندی سمت سرور.
 */
final class ListingController
{
    private const PER_PAGE = 24;

    public function products(): void
    {
        $brandParam = Http::get('filter_brand');
        $where = ['sql' => '', 'join' => '']; $params = [];
        $title = 'همه محصولات'; $brand = null;
        if ($brandParam !== '') {
            $brand = DB::one('SELECT * FROM {p}brands WHERE filter_value = ? OR slug = ?', [$brandParam, $brandParam]);
            if (!$brand) { $this->render('برندی با این نام پیدا نشد', [], 0, 1, '/product/', true, 404); return; }
            $ids = array_column(DB::all('SELECT id FROM {p}brands WHERE id = ? OR parent_id = ?', [$brand['id'], $brand['id']]), 'id');   // چتر گروه شامل برندهای زیرمجموعه می‌شود
            $where['sql'] = ' AND p.brand_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'; $params = $ids;
            $title = 'محصولات ' . $brand['name_fa'];
        }
        $this->paged($title, $where, $params, $brandParam !== '' ? '/product/?filter_brand=' . rawurlencode($brandParam) : '/product/', $brandParam !== '');
    }

    public function category(array $cat): void
    {
        $ids = array_column(DB::all('SELECT id FROM {p}categories WHERE id = ? OR parent_id = ?', [$cat['id'], $cat['id']]), 'id');
        $where = ['join' => ' JOIN {p}product_category pc ON pc.product_id = p.id', 'sql' => ' AND pc.category_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'];
        $this->paged((string)($cat['display_name'] ?: $cat['name']), $where, $ids, '/' . trim($cat['public_path'], '/') . '/', false);
    }

    private function paged(string $title, array $where, array $params, string $base, bool $noindex): void
    {
        $page = max(1, (int)Http::get('page', '1'));
        [$rows, $total] = Catalog::listing($where, $params, self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        $this->render($title, $rows, $total, $page, $base, $noindex);
    }

    private function render(string $title, array $rows, int $total, int $page, string $base, bool $noindex, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: text/html; charset=utf-8');
        $pages = max(1, (int)ceil($total / self::PER_PAGE));
        $sep = str_contains($base, '?') ? '&' : '?';
        $h = '<main class="catalogpage"><nav aria-label="مسیر صفحه" class="crumb"><a href="/">آریو</a> <i>‹</i> <span aria-current="page">' . e($title) . '</span></nav>'
           . '<section class="listing"><div class="sectionhead"><h1>' . e($title) . '</h1><output>' . e(Text::faDigits((string)$total)) . ' دستگاه</output></div>';
        if ($rows) { $h .= '<div class="products">'; foreach ($rows as $p) $h .= Catalog::cardHtml($p); $h .= '</div>'; }
        else $h .= '<p class="empty">محصولی برای نمایش وجود ندارد.</p>';
        if ($pages > 1) {
            $h .= '<nav class="pager" aria-label="صفحه‌بندی">';
            for ($i = 1; $i <= $pages; $i++) $h .= $i === $page ? '<span aria-current="page">' . e(Text::faDigits((string)$i)) . '</span>' : '<a href="' . e($base . ($i > 1 ? $sep . 'page=' . $i : '')) . '">' . e(Text::faDigits((string)$i)) . '</a>';
            $h .= '</nav>';
        }
        $h .= '</section></main>';
        echo Layout::page(['title' => $title . ' | ' . Settings::get('site_name'), 'canonical' => $base, 'robots' => ($noindex || $code !== 200) ? 'noindex,follow' : ($page > 1 ? 'noindex,follow' : 'index,follow'),
            'css' => ['design', 'studio', 'collection', 'editorial', 'finish', 'modern', 'catalog', 'ario']], $h);
    }
}
