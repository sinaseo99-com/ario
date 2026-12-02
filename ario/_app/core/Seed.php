<?php
declare(strict_types=1);
namespace Ario;

final class Seed
{
    public static function homePage(): void
    {
        $pid = (int)(DB::val("SELECT id FROM {p}pages WHERE page_key = 'home' AND locale = 'fa'") ?: 0);
        if (!$pid) $pid = DB::insert('pages', ['page_key' => 'home', 'locale' => 'fa', 'title' => 'ماشین‌آلات صنعت چوب و فلز | گروه صنعتی آریو', 'seo_title' => 'چوب و فلز، در یک نگاه | آریو',
            'seo_description' => 'گروه صنعتی آریو: ماشین‌آلات صنعت چوب و فلز، ابزار و قطعات، خدمات فروش و پس از فروش و ثبت استعلام قیمت.', 'status' => 'published', 'updated_at' => DB::now()]);
        $labels = ['hero' => 'هیرو دو صنعت', 'wood' => 'دسته‌بندی و میان‌برها (چوب)', 'products' => 'ویترین محصولات (پویا)', 'metal' => 'صنعت فلز و فروش ویژه', 'showroom' => 'شوروم و کاتالوگ',
            'makers' => 'برندها و سازندگان', 'services' => 'خدمات', 'screening' => 'ویدئوها', 'section8' => 'مقالات'];
        foreach (json_decode((string)file_get_contents(ARIO_APP . '/seed/home-blocks.json'), true) as $i => $b) {
            if (DB::val('SELECT id FROM {p}page_blocks WHERE page_id = ? AND block_key = ?', [$pid, $b['key']])) continue;
            DB::insert('page_blocks', ['page_id' => $pid, 'position' => $i * 10, 'block_key' => $b['key'], 'type' => $b['type'], 'label' => $labels[$b['key']] ?? $b['key'], 'enabled' => 1,
                'data' => json_encode(['file' => $b['file']], JSON_UNESCAPED_UNICODE), 'schema_version' => 1]);
        }
    }

    /**
     * محصول نمونه برای نصب بدون CSV. داده عمومی همان رکورد 41802 است (بدون هیچ داده شخصی)؛
     * ورود CSV بعدی با legacy_id یکسان همین رکورد را به‌روز می‌کند و دومی نمی‌سازد.
     */
    public static function demoProduct(): int
    {
        $d = json_decode((string)file_get_contents(ARIO_APP . '/seed/product-41802.json'), true);
        $imp = new Importer();
        $brand = (int)DB::val("SELECT id FROM {p}brands WHERE slug = 'felder'");
        $existing = DB::val('SELECT id FROM {p}products WHERE legacy_id = 41802');
        if ($existing) return (int)$existing;
        return DB::tx(function () use ($d, $imp, $brand) {
            $pid = DB::insert('products', ['legacy_id' => 41802, 'title' => $d['title'], 'model' => $d['model'], 'kind' => 'machine', 'industry' => 'wood', 'brand_id' => $brand, 'status' => 'published',
                'source_status' => '1', 'catalog_visibility' => 'visible', 'summary' => $d['summary'], 'body_html' => Sanitizer::clean($d['body_html']), 'home_showcase' => 1, 'home_order' => 1, 'home_family' => 'cut',
                'created_at' => DB::now(), 'updated_at' => DB::now(), 'published_at' => DB::now()]);
            $raw = $d['path'];
            DB::insert('permalinks', ['path_hash' => Text::pathHash($raw), 'path_key' => Text::pathKey($raw), 'path_raw' => $raw, 'target_type' => 'product', 'target_id' => $pid, 'is_canonical' => 1, 'created_at' => DB::now()]);
            foreach ($d['attributes'] as $i => $a) {
                $num = Units::parse($a['value']);
                DB::insert('product_attributes', ['product_id' => $pid, 'position' => $i, 'name' => $a['name'], 'short_label' => $a['label'] ?? null, 'raw_value' => $a['value'], 'is_visible' => 1, 'is_highlight' => !empty($a['label']) ? 1 : 0,
                    'num_min' => $num['min'] ?? null, 'num_max' => $num['max'] ?? null, 'unit' => $num['unit'] ?? null, 'base_min' => $num['base_min'] ?? null, 'base_max' => $num['base_max'] ?? null, 'dimension' => $num['dimension'] ?? null]);
            }
            $rootName = $d['category']['root'];
            $root = (int)(DB::val('SELECT id FROM {p}categories WHERE path_hash = ?', [sha1($rootName)]) ?: DB::insert('categories', ['name' => $rootName, 'name_path' => $rootName, 'path_hash' => sha1($rootName), 'created_at' => DB::now()]));
            $cat = (int)(DB::val('SELECT id FROM {p}categories WHERE path_hash = ?', [sha1($d['category']['name_path'])]) ?: DB::insert('categories', ['parent_id' => $root, 'name' => $d['category']['name'], 'name_path' => $d['category']['name_path'], 'path_hash' => sha1($d['category']['name_path']), 'display_name' => $d['category']['display'],
                'public_path' => $d['category']['public_path'], 'path_status' => 'inferred_from_product_uri', 'created_at' => DB::now()]));
            DB::insert('product_category', ['product_id' => $pid, 'category_id' => $cat, 'is_primary' => 1]);
            DB::insert('product_media', ['product_id' => $pid, 'media_id' => $imp->assetMedia('media/k945s-detail.webp', 'دورکن فلدر مدل K945S'), 'role' => 'main', 'position' => 0]);
            DB::insert('product_media', ['product_id' => $pid, 'media_id' => $imp->assetMedia('media/92521b7ea799.webp', $d['title']), 'role' => 'card', 'position' => 0]);
            return $pid;
        });
    }
}
