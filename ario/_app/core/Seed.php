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
        $labels += ['section10' => 'اخبار و رویدادها', 'catalog-panel' => 'پرسش‌های متداول خریداران', 'catalog-panel-2' => 'پنل راهنما (۲)', 'catalog-panel-3' => 'پنل راهنما (۳)', 'catalog-panel-4' => 'پنل راهنما (۴)'];
        $keys = [];
        foreach (json_decode((string)file_get_contents(ARIO_APP . '/seed/home-blocks.json'), true) as $i => $b) {
            $keys[] = $b['key'];
            $data = json_encode(['file' => $b['file']], JSON_UNESCAPED_UNICODE);
            $id = DB::val('SELECT id FROM {p}page_blocks WHERE page_id = ? AND block_key = ?', [$pid, $b['key']]);
            if ($id) { DB::update('page_blocks', ['position' => $i * 10, 'data' => $data], 'id = ?', [$id]); continue; }   // همگام‌سازی ترتیب و فایل با طرح
            DB::insert('page_blocks', ['page_id' => $pid, 'position' => $i * 10, 'block_key' => $b['key'], 'type' => $b['type'], 'label' => $labels[$b['key']] ?? $b['key'], 'enabled' => 1, 'data' => $data, 'schema_version' => 1]);
        }
        // بلوک‌های قدیمی طرح که دیگر در مانیفست نیستند (مثلا section8) غیرفعال می‌شوند، نه حذف
        foreach (DB::all("SELECT id, block_key FROM {p}page_blocks WHERE page_id = ? AND type = 'html_static'", [$pid]) as $r)
            if (!in_array($r['block_key'], $keys, true) && $r['block_key'] !== 'content') DB::update('page_blocks', ['enabled' => 0], 'id = ?', [$r['id']]);
    }

    /** صفحه‌های شرکتی/خدماتی از seed (محتوای HTML طرح)؛ مسیر = Custom URI رکورد وردپرس، و Permalink متفاوت به‌عنوان نام دیگر (بدون ریدایرکت) */
    public static function pages(): int
    {
        $n = 0;
        foreach (json_decode((string)file_get_contents(ARIO_APP . '/seed/pages.json'), true) ?: [] as $pg) {
            $row = DB::one("SELECT id FROM {p}pages WHERE page_key = ? AND locale = 'fa'", [$pg['key']]);
            $data = ['title' => $pg['title'], 'seo_title' => $pg['seo_title'] ?: null, 'status' => $pg['status'] === 'publish' ? 'published' : 'draft', 'template' => 'page', 'source_legacy_id' => $pg['legacy_id'], 'updated_at' => DB::now()];
            if ($row) { $id = (int)$row['id']; } else { $id = DB::insert('pages', $data + ['page_key' => $pg['key'], 'locale' => 'fa']); $n++; }
            if (!DB::val('SELECT id FROM {p}page_blocks WHERE page_id = ?', [$id]))
                DB::insert('page_blocks', ['page_id' => $id, 'position' => 0, 'block_key' => 'content', 'type' => 'html_static', 'label' => 'محتوای صفحه', 'enabled' => 1, 'data' => json_encode(['html' => $pg['html']], JSON_UNESCAPED_UNICODE), 'schema_version' => 1]);
            if ($pg['key'] === 'history') self::historyFlags();
            foreach ([[$pg['path_raw'], 1], [trim(rawurldecode((string)parse_url($pg['permalink_raw'], PHP_URL_PATH)), '/'), 0]] as [$raw, $canon]) {
                if ($raw === '' || str_contains($pg['permalink_raw'], '?page_id=') && !$canon) continue;
                $h = Text::pathHash($raw);
                if (!DB::val('SELECT id FROM {p}permalinks WHERE path_hash = ?', [$h]))
                    DB::insert('permalinks', ['path_hash' => $h, 'path_key' => Text::pathKey($raw), 'path_raw' => $raw, 'target_type' => 'page', 'target_id' => $id, 'is_canonical' => $canon, 'created_at' => DB::now()]);
            }
        }
        return $n;
    }

    /** تاریخچه: متن و تصاویر آرشیوی با ابهام انتساب (آریو یا سازنده خارجی) برای بازبینی انسانی علامت می‌خورند؛ متن اصلی تغییر نمی‌کند. */
    public static function historyFlags(): void
    {
        foreach ([
            ['history_attribution', 'تصاویر «geschichte-unternehmen-1956/1960-feldergroup» تاریخچهٔ گروه فلدر (سازندهٔ خارجی) است، اما در بخش آرشیوی زیر عنوان «سال تاسیس شرکت آریو» آمده؛ پیش از انتشار، مرجع/مجوز تصویر و انتساب تأیید شود.'],
            ['history_year_order', 'بخش آرشیوی «۱۹۵۶ – ۱۹۶۰» پس از «۱۴۰۰ – ۱۴۰۲» آمده و متنش به سال‌های ۱۳۸۵–۱۳۸۶ آریو اشاره می‌کند؛ ترتیب سال‌ها و تقویم (میلادی/شمسی) تأیید شود. روایت شش‌دوره‌ای بالای صفحه ترتیب صعودی دارد.'],
            ['history_duplicate_text', 'در بخش آرشیوی سه عنوان تکراری یا با غلط تایپی («سال تاسیش رکت») و چند بلوک تصویر تکراری وجود دارد؛ نیازمند بازبینی و حذف تکرار توسط تحریریه.'],
        ] as [$code, $detail]) DB::exec('INSERT INTO {p}review_flags (entity_type, entity_id, code, detail, created_at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE detail = VALUES(detail)', ['page', 'history', $code, $detail, DB::now()]);
    }

    /** صفحه‌های ورود صنعت/برند/دسته از seed. idempotent؛ صفحه‌ای که قبلاً هست (و شاید ویرایش شده) بازنویسی نمی‌شود. */
    public static function landings(): int
    {
        $n = 0;
        foreach (json_decode((string)file_get_contents(ARIO_APP . '/seed/landings.json'), true) ?: [] as $key => $L) {
            if (DB::val("SELECT id FROM {p}pages WHERE page_key = ? AND locale = 'fa'", [$key])) continue;
            $ownerType = $L['owner_type'] ?? null; $ownerId = null;
            if ($ownerType === 'brand') $ownerId = DB::val('SELECT id FROM {p}brands WHERE slug = ?', [$L['owner']]);
            if ($ownerType === 'category') $ownerId = DB::val('SELECT id FROM {p}categories WHERE public_path = ?', [$L['owner_path']]);
            if ($ownerType && !$ownerId) continue;                          // مالک هنوز ساخته نشده؛ بعد از import دوباره اجرا می‌شود
            $pid = DB::insert('pages', ['page_key' => $key, 'locale' => 'fa', 'template' => 'landing', 'industry' => $L['industry'] ?? 'wood', 'owner_type' => $ownerType, 'owner_id' => $ownerId ?: null,
                'title' => $L['title'], 'seo_title' => $L['seo_title'] ?? null, 'seo_description' => $L['seo_description'] ?? null, 'status' => 'published', 'updated_at' => DB::now()]);
            foreach ($L['blocks'] as $i => $b) DB::insert('page_blocks', ['page_id' => $pid, 'position' => ($i + 1) * 10, 'block_key' => $b['type'] . '-' . ($i + 1), 'type' => $b['type'], 'label' => Landing::SCHEMA[$b['type']][0], 'enabled' => 1,
                'data' => json_encode($b['data'], JSON_UNESCAPED_UNICODE), 'schema_version' => 1]);
            if (!empty($L['path'])) DB::insert('permalinks', ['path_hash' => Text::pathHash($L['path']), 'path_key' => Text::pathKey($L['path']), 'path_raw' => $L['path'], 'target_type' => 'page', 'target_id' => $pid, 'is_canonical' => 1, 'created_at' => DB::now()]);
            Revisions::snapshot($pid, 'نسخه اولیه از طرح');
            $n++;
        }
        return $n;
    }

    /** نوع بلوک‌های تازهٔ طراحی اطلس؛ فقط اگر صفحهٔ ورود آن‌ها را ندارد اضافه می‌شوند (بلوک‌های ویرایش‌شدهٔ مدیر دست‌نخورده می‌ماند) */
    private const ATLAS_TYPES = ['tiles', 'paths', 'famrail', 'branddir', 'quicktable'];

    public static function syncLandings(): int
    {
        $n = 0;
        foreach (json_decode((string)file_get_contents(ARIO_APP . '/seed/landings.json'), true) ?: [] as $key => $L) {
            $pid = (int)DB::val("SELECT id FROM {p}pages WHERE page_key = ? AND locale = 'fa'", [$key]);
            if (!$pid) continue;
            $have = [];
            foreach (DB::all('SELECT id, type, data FROM {p}page_blocks WHERE page_id = ?', [$pid]) as $r) $have[$r['type'] . '|' . (json_decode((string)$r['data'], true)['anchor'] ?? '')] = (int)$r['id'];
            $added = 0;
            foreach ($L['blocks'] as $i => $b) {
                $sig = $b['type'] . '|' . ($b['data']['anchor'] ?? '');
                if (isset($have[$sig])) { DB::update('page_blocks', ['position' => ($i + 1) * 10], 'id = ?', [$have[$sig]]); continue; }
                if (!in_array($b['type'], self::ATLAS_TYPES, true)) continue;
                DB::insert('page_blocks', ['page_id' => $pid, 'position' => ($i + 1) * 10, 'block_key' => $b['type'] . '-' . ($i + 1), 'type' => $b['type'], 'label' => Landing::SCHEMA[$b['type']][0], 'enabled' => 1,
                    'data' => json_encode($b['data'], JSON_UNESCAPED_UNICODE), 'schema_version' => 1]); $added++;
            }
            if ($added) { Revisions::snapshot($pid, 'افزودن بلوک‌های طراحی اطلس'); $n += $added; }
        }
        return $n;
    }

    /** متن صفحه‌های شرکتی فقط وقتی با نسخهٔ قبلی seed یکی است (ویرایش دستی نشده) با نسخهٔ طرح تازه جایگزین می‌شود @param array<string,string> $oldHashes */
    public static function syncPages(array $oldHashes): int
    {
        $n = 0;
        foreach (json_decode((string)file_get_contents(ARIO_APP . '/seed/pages.json'), true) ?: [] as $pg) {
            $pid = (int)DB::val("SELECT id FROM {p}pages WHERE page_key = ? AND locale = 'fa'", [$pg['key']]);
            if (!$pid) continue;
            $blk = DB::one("SELECT id, data FROM {p}page_blocks WHERE page_id = ? AND block_key = 'content'", [$pid]);
            if (!$blk) continue;
            $cur = (string)(json_decode((string)$blk['data'], true)['html'] ?? '');
            if (!isset($oldHashes[$pg['key']]) || sha1($cur) !== $oldHashes[$pg['key']]) continue;       // ویرایش‌شده یا ناشناخته: دست نمی‌زنیم
            DB::update('page_blocks', ['data' => json_encode(['html' => $pg['html']], JSON_UNESCAPED_UNICODE)], 'id = ?', [$blk['id']]); $n++;
        }
        return $n;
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
        $pid = DB::tx(function () use ($d, $imp, $brand) {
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
        Rich::applyFile($pid, ARIO_APP . '/seed/product-41802-rich.json');
        return $pid;
    }
}
