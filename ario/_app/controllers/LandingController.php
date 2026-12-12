<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{Auth, Cache, DB, Dialogs, Http, Landing, Layout, Plp, Seo, Settings, Text};

/** صنعت چوب/فلز، صفحه اختصاصی برند و دسته. محتوا از بلوک‌های پنل؛ برای برند/دسته‌ای که صفحه ندارد، قالب پیش‌فرض مرتب ساخته می‌شود. */
final class LandingController
{
    /** @return list<array{id:int,type:string,data:array,position:int}> */
    public static function blocks(int $pageId): array
    {
        return array_map(fn($b) => ['id' => (int)$b['id'], 'type' => $b['type'], 'position' => (int)$b['position'], 'data' => (json_decode((string)$b['data'], true) ?: []) + Landing::defaultData($b['type'])],
            DB::all("SELECT * FROM {p}page_blocks WHERE page_id = ? AND enabled = 1 AND type <> 'html_static' ORDER BY position, id", [$pageId]));
    }

    /** وضعیت انتشار با زمان‌بندی: scheduled با publish_at گذشته منتشر می‌شود */
    public static function isLive(array $page): bool
    {
        if ($page['status'] === 'scheduled' && $page['publish_at'] && $page['publish_at'] <= DB::now()) {
            DB::update('pages', ['status' => 'published'], 'id = ?', [$page['id']]); Cache::bump(); return true;
        }
        return $page['status'] === 'published';
    }

    private function canPreview(): bool { return Auth::user() && Auth::can('blocks') && Http::get('preview') === '1'; }

    public function industry(array $page, string $canonicalPath): void
    {
        $preview = false;
        if (!self::isLive($page)) { if ($this->canPreview()) $preview = true; else \Ario\App::notFound(); }
        $ind = $page['industry'] ?: 'wood';
        $this->out($page, self::blocks((int)$page['id']), ['scope' => null, 'base' => Text::urlFromPath($canonicalPath), 'keep' => []], $ind === 'metal' ? 'guide-metal' : 'guide-wood',
            [['آریو', '/'], [$page['title'], null]], Text::urlFromPath($canonicalPath), $preview);
    }

    public function brand(array $brand): void
    {
        \Ario\Design::ctx('landing', 'brand:' . (int)$brand['id']);
        $page = DB::one("SELECT * FROM {p}pages WHERE owner_type = 'brand' AND owner_id = ?", [$brand['id']]);
        $preview = false;
        if ($page && !self::isLive($page)) { if ($this->canPreview()) $preview = true; else $page = null; }
        $ids = array_column(DB::all('SELECT id FROM {p}brands WHERE id = ? OR parent_id = ?', [$brand['id'], $brand['id']]), 'id');
        $scope = array_map('intval', array_column(DB::all('SELECT id FROM {p}products p WHERE ' . \Ario\Catalog::LIST_WHERE . ' AND p.brand_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids), 'id'));
        $url = $brand['filter_value'] ? '/product/?filter_brand=' . rawurlencode($brand['filter_value']) : '/brand/' . $brand['slug'] . '/';
        $base = strtok($url, '?');
        $keep = $brand['filter_value'] ? ['filter_brand' => $brand['filter_value']] : [];
        $blocks = $page ? self::blocks((int)$page['id']) : self::defaultBrandBlocks($brand);
        if (!$page) $page = ['id' => 0, 'title' => 'محصولات ' . $brand['name_fa'], 'seo_title' => null, 'seo_description' => $brand['intro'] ? Text::truncate(Text::plain((string)$brand['intro']), 160) : null, 'og_image' => null, 'robots' => null, 'industry' => 'wood'];
        $this->out($page, $blocks, ['scope' => $scope, 'base' => $base, 'keep' => $keep, 'family_links' => true], 'guide-brand', [['آریو', '/'], ['محصولات', '/product/'], [$brand['name_fa'], null]], $url, $preview);
    }

    public function category(array $cat): void
    {
        \Ario\Design::ctx('landing', 'category:' . (int)$cat['id']);
        $page = DB::one("SELECT * FROM {p}pages WHERE owner_type = 'category' AND owner_id = ?", [$cat['id']]);
        $preview = false;
        if ($page && !self::isLive($page)) { if ($this->canPreview()) $preview = true; else $page = null; }
        $label = Plp::familyLabel($cat);
        $scope = array_keys(array_filter(Plp::index(), fn($r) => $r['family'] === $label));
        $path = '/' . trim($cat['public_path'], '/') . '/';
        $blocks = $page ? self::blocks((int)$page['id']) : self::defaultCategoryBlocks($label);
        if (!$page) $page = ['id' => 0, 'title' => $label, 'seo_title' => null, 'seo_description' => null, 'og_image' => null, 'robots' => null, 'industry' => 'wood'];
        $this->out($page, $blocks, ['scope' => $scope, 'base' => $path, 'keep' => [], 'category_id' => (int)$cat['id']], 'guide-category', [['آریو', '/'], ['صنعت چوب', '/wood/'], [$label, null]], $path, $preview);
    }

    /** قالب پیش‌فرض مرتب برای برند کم‌داده: لوگو/معرفی فقط اگر هست؛ هیچ متن یا رابطه ساختگی نمی‌سازد */
    public static function defaultBrandBlocks(array $brand): array
    {
        $b = \Ario\Catalog::brand((int)$brand['id']); $n = 0;
        $mk = fn(string $type, array $data) => ['id' => --$n, 'type' => $type, 'position' => -$n, 'data' => $data + Landing::defaultData($type)];
        return [
            $mk('folio', ['variant' => 'brand', 'kicker' => 'برندهای آریو', 'title' => $brand['name_fa'], 'title_latin' => $brand['name_latin'], 'text' => $brand['intro'] ? Text::truncate(Text::plain((string)$brand['intro']), 200) : 'محصولات ' . $brand['name_fa'] . ' در کاتالوگ آریو.', 'brandmark' => '', 'image' => '']),
            $mk('jumps', []),
            $mk('plp', ['title' => 'محصولات ' . $brand['name_fa'], 'anchor' => 'products', 'jump' => 'محصولات']),
            $mk('faq', ['title' => 'سؤالات متداول', 'items' => [['q' => 'چطور چند مدل را کنار هم ببینم؟', 'a' => 'گزینهٔ مقایسه را روی دو یا سه کارت انتخاب کنید. در جدول می‌توانید فقط مشخصاتی را ببینید که بین مدل‌ها فرق دارند.'], ['q' => 'اگر یک مشخصه ثبت نشده باشد چه می‌شود؟', 'a' => 'در مقایسه عبارت «اعلام نشده» می‌آید. برای تأیید آن مشخصه، استعلام همان مدل را باز کنید.']]]),
        ];
    }
    public static function defaultCategoryBlocks(string $label): array
    {
        $n = 0; $mk = fn(string $type, array $data) => ['id' => --$n, 'type' => $type, 'position' => -$n, 'data' => $data + Landing::defaultData($type)];
        return [
            $mk('folio', ['variant' => 'wood', 'kicker' => 'ماشین‌آلات', 'title' => $label, 'text' => 'مدل‌های ' . $label . ' را بر اساس برند، وضعیت و مشخصات فنی بررسی و مقایسه کنید.', 'image' => 'assets/media/wood-detail.webp']),
            $mk('jumps', []), $mk('subcategories', ['title' => 'زیردسته‌ها']),
            $mk('plp', ['title' => $label, 'anchor' => 'machines', 'jump' => 'محصولات']),
            $mk('faq', ['title' => 'سؤالات متداول', 'items' => [['q' => 'مشخصات هر مدل را کجا ببینم؟', 'a' => 'صفحه دستگاه را باز کنید و جدول مشخصات فنی آن را ببینید.'], ['q' => 'چگونه قیمت بگیرم؟', 'a' => 'در صفحه مدل موردنظر، استعلام قیمت را انتخاب کنید.']]]),
        ];
    }

    private function out(array $page, array $blocks, array $ctx, string $bodyClass, array $crumb, string $canonical, bool $preview): void
    {
        if (\Ario\Design::$rec === '') \Ario\Design::ctx('landing', 'page:' . (int)$page['id']);
        $h = '<main class="catalogpage catalog-guide ' . e($bodyClass) . '">';
        if ($preview) $h .= '<p class="ario-preview" role="status">پیش‌نمایش خصوصی — این صفحه برای بازدیدکنندگان منتشر نشده است.</p>';
        $h .= '<nav aria-label="مسیر صفحه" class="crumb">';
        foreach ($crumb as $i => [$t, $u]) $h .= ($i ? ' <i>‹</i> ' : '') . ($u ? '<a href="' . e($u) . '">' . e($t) . '</a>' : '<span aria-current="page">' . e($t) . '</span>');
        $h .= '</nav>' . Landing::render($blocks, $ctx + ['page' => $page]) . '</main>';
        $h .= Plp::compareDialog() . Dialogs::inquiry();
        $filtered = \Ario\Plp::isFiltered(); $res = \Ario\Plp::$last; $pageNo = $res['page'] ?? 1;
        $robots = $page['robots'] ?: (($filtered || $preview) ? 'noindex,follow' : 'index,follow');
        $title = ($page['seo_title'] ?: $page['title']);
        header('Content-Type: text/html; charset=utf-8');
        if ($preview) header('X-Robots-Tag: noindex');
        $crumbLd = array_map(fn($c) => ['name' => $c[0], 'url' => $c[1] ?? $canonical], $crumb);
        echo Layout::page(['title' => $title . ' | ' . Settings::get('site_name'), 'description' => (string)($page['seo_description'] ?? ''), 'canonical' => \Ario\Plp::pageCanonical($canonical, (int)$pageNo), 'robots' => $robots, 'og_image' => $page['og_image'] ?: null,
            'jsonld' => $res ? \Ario\Plp::listGraph($res, $title, $canonical, $crumb, ($ctx['brand_name'] ?? null)) : [Seo::graph('CollectionPage', $title, Seo::abs($canonical), (string)($page['seo_description'] ?? ''), $crumbLd)], 'css' => 'landing', 'body_class' => 'v1 ' . (['guide-brand' => 'atlas-brand', 'guide-category' => 'atlas-category'][$bodyClass] ?? ('industry-' . ($bodyClass === 'guide-metal' ? 'metal' : 'wood'))), 'js' => ['navigation', 'finish', 'page-motion', 'model-rails', 'catalog-guides', 'plp', 'inquiry', 'search']], $h);
    }
}
