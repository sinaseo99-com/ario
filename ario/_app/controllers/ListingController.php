<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{Catalog, DB, Dialogs, Http, Layout, Plp, Search, Seo, Settings, Text};

/** PLP: /product/ (همه یا ?filter_brand=)، صفحه دسته‌های دارای مسیر معتبر. ۱۰ محصول در هر صفحه، فیلتر سمت سرور. */
final class ListingController
{
    public function products(): void
    {
        $brandParam = Http::get('filter_brand');
        $scope = null; $title = 'فهرست محصولات آریو'; $lead = 'ماشین‌آلات، قطعات، ابزار و چسب را بر اساس کاربرد و مشخصات فنی پیدا کنید.'; $crumb = [['آریو', '/'], ['محصولات', null]];
        $canonical = '/product/'; $code = 200;
        if ($brandParam !== '') {
            $brand = DB::one('SELECT * FROM {p}brands WHERE filter_value = ? OR slug = ?', [$brandParam, $brandParam]);
            if (!$brand) { $this->notFoundBrand(); return; }
            $ids = array_column(DB::all('SELECT id FROM {p}brands WHERE id = ? OR parent_id = ?', [$brand['id'], $brand['id']]), 'id');
            $scope = array_map('intval', array_column(DB::all('SELECT id FROM {p}products p WHERE ' . Catalog::LIST_WHERE . ' AND p.brand_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids), 'id'));
            $title = 'محصولات ' . $brand['name_fa']; $lead = $brand['intro'] ? Text::truncate(Text::plain((string)$brand['intro']), 200) : '';
            $crumb = [['آریو', '/'], ['محصولات', '/product/'], [$brand['name_fa'], null]];
            $canonical = '/product/?filter_brand=' . rawurlencode($brandParam);
        }
        $this->render($title, $lead, $crumb, $scope, '/product/' . ($brandParam !== '' ? '?filter_brand=' . rawurlencode($brandParam) : ''), $canonical, $brandParam !== '' ? ['filter_brand' => $brandParam] : []);
    }

    public function category(array $cat): void
    {
        // همه اعضای خانواده (نو و کارکرده)؛ شمارش از همین مجموعه است
        $label0 = Plp::familyLabel($cat);
        $scope = array_keys(array_filter(Plp::index(), fn($r) => $r['family'] === $label0));
        $label = Plp::familyLabel($cat);
        $path = '/' . trim($cat['public_path'], '/') . '/';
        $this->render($label, '', [['آریو', '/'], ['محصولات', '/product/'], [$label, null]], $scope, $path, $path, []);
    }

    private function notFoundBrand(): void
    {
        http_response_code(404);
        $this->page('برندی با این نام پیدا نشد', '<main class="catalogpage catalog-guide"><nav class="crumb"><a href="/">آریو</a> ‹ <a href="/product/">محصولات</a></nav><div class="catalog-mast"><h1>برندی با این نام پیدا نشد</h1><p><a href="/product/">مشاهده همه محصولات ←</a></p></div></main>', 'noindex,follow');
    }

    private function page(string $title, string $main, string $robots, string $canonical = ''): void
    {
        header('Content-Type: text/html; charset=utf-8');
        echo Layout::page(['title' => $title . ' | ' . Settings::get('site_name'), 'robots' => $robots, 'canonical' => $canonical ?: null, 'css' => 'plp', 'js' => ['navigation', 'finish', 'page-motion', 'plp', 'inquiry', 'search']], $main);
    }

    private function render(string $title, string $lead, array $crumb, ?array $scope, string $action, string $canonical, array $keep): void
    {
        $base = strtok($action, '?');
        $res = Plp::run($scope, ['f' => $_GET['f'] ?? [], 'r' => $_GET['r'] ?? [], 'q' => Http::get('q'), 'sort' => Http::get('sort'), 'page' => (int)Http::get('page', '1')]);
        $filtered = !empty($_GET['f']) || !empty($_GET['r']) || Http::get('q') !== '' || Http::get('sort') !== '' || (int)Http::get('page', '1') > 1;
        $h = '<main class="catalogpage catalog-guide guide-category"><nav class="crumb" aria-label="مسیر صفحه">';
        foreach ($crumb as $i => [$t, $u]) $h .= ($i ? ' ‹ ' : '') . ($u ? '<a href="' . e($u) . '">' . e($t) . '</a>' : '<span aria-current="page">' . e($t) . '</span>');
        $h .= '</nav><div class="catalog-mast"><h1>' . e($title) . '</h1>' . ($lead !== '' ? '<p>' . e($lead) . '</p>' : '') . '</div>';
        $h .= '<section class="shop-list" id="results"><div class="line"><h2 tabindex="-1">محصولات</h2><output aria-live="polite" class="count">' . e(Text::faDigits((string)$res['total'])) . ' محصول</output></div>';
        $h .= '<div class="catalog-layout"><div class="sidebar-slot"><aside aria-labelledby="facet-title" class="facet-sidebar"><div class="facet-heading"><h3 id="facet-title">فیلتر محصولات</h3></div>';
        $h .= '<div class="facets" data-facets>' . Plp::facetsHtml($res, $base) . '</div>' . Plp::chipsHtml($res, $base) . '</aside></div>';
        $h .= '<div class="catalog-results"><form class="tools" method="get" action="' . e($base) . '" role="search">';
        foreach ($keep as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
        foreach ((array)($_GET['f'] ?? []) as $fk => $fv) foreach ((array)$fv as $x) if (is_string($x)) $h .= '<input type="hidden" name="f[' . e((string)$fk) . '][]" value="' . e($x) . '">';
        foreach ((array)($_GET['r'] ?? []) as $rk => $rv) if (is_string($rv)) $h .= '<input type="hidden" name="r[' . e((string)$rk) . ']" value="' . e($rv) . '">';
        $h .= '<button aria-controls="mobile-filters" aria-haspopup="dialog" class="open-filters" type="button" data-open-filters>فیلتر محصولات</button>'
            . '<label>جست‌وجوی مدل<input class="search" name="q" placeholder="نام یا کد مدل" type="search" value="' . e($res['q']) . '"></label>'
            . '<label>ترتیب نمایش<select class="sort" name="sort"><option value="">ترتیب کاتالوگ</option><option value="az"' . (Http::get('sort') === 'az' ? ' selected' : '') . '>نام محصول</option></select></label>'
            . '<noscript><button class="action" type="submit">اعمال</button></noscript></form>';
        $h .= '<div class="compare-bar" hidden data-compare-bar><button class="compare" type="button" disabled data-compare-open>' . Plp::icon('compare') . 'مقایسه مدل‌ها</button><output aria-live="polite" class="selection" data-compare-status></output><button type="button" class="clear-choices" data-compare-clear>پاک کردن انتخاب‌ها</button></div>';
        if ($res['ids']) {
            $h .= '<div class="units">';
            foreach ($res['ids'] as $id) $h .= Plp::card($res['rows'][$id]);
            $h .= '</div>';
        } else {
            $h .= '<p class="empty">محصولی با این مشخصات پیدا نشد. <a class="reset" href="' . e($base . ($keep ? '?' . http_build_query($keep) : '')) . '">پاک کردن فیلترها</a> · <a href="tel:' . e(preg_replace('/[^0-9+]/', '', (string)Settings::get('phone_tel'))) . '">مشاوره با آریو</a></p>';
        }
        $h .= Plp::pagerHtml($res, $base) . '</div></div>';
        $h .= '<dialog aria-label="فیلتر محصولات" class="filter-drawer" id="mobile-filters"><button aria-label="بستن" class="icon-dismiss" data-close-filters title="بستن" type="button">' . Plp::icon('close') . '</button><div class="drawer-slot"></div><button class="apply-filters" data-close-filters type="button">مشاهده نتایج</button></dialog></section>';
        $h .= '<dialog aria-labelledby="comparison-title" class="choice-dialog" id="comparison"><header><h2 id="comparison-title">مقایسه محصولات</h2><button aria-label="بستن" class="icon-dismiss" data-close title="بستن" type="button">' . Plp::icon('close') . '</button></header><label class="diff-toggle"><input id="differences" type="checkbox"> فقط تفاوت‌ها</label><div class="table-wrap" data-compare-body></div></dialog>';
        $h .= Dialogs::inquiry();
        $h .= '<section class="shop-faq"><h2>سؤالات متداول</h2><details><summary>چطور چند مدل را کنار هم ببینم؟</summary><p>گزینهٔ مقایسه را روی دو یا سه کارت انتخاب کنید. در جدول می‌توانید فقط مشخصاتی را ببینید که بین مدل‌ها فرق دارند.</p></details><details><summary>اگر یک مشخصه ثبت نشده باشد چه می‌شود؟</summary><p>در مقایسه عبارت «اعلام نشده» می‌آید. برای تأیید آن مشخصه، استعلام همان مدل را باز کنید.</p></details></section></main>';
        // فهرست‌های فیلترشده/صفحه‌بندی‌شده ایندکس نمی‌شوند؛ صفحه اول بدون فیلتر canonical خودش است
        $robots = $filtered ? 'noindex,follow' : 'index,follow';
        $prevNext = '';
        $this->page($title . ($res['page'] > 1 ? ' — صفحه ' . Text::faDigits((string)$res['page']) : ''), $h, $robots, $canonical);
    }
}
