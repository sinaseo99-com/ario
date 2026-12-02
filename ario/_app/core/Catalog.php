<?php
declare(strict_types=1);
namespace Ario;

/** خواندن محصول/برند/دسته از دیتابیس. کارت، صفحه محصول و اسکیما همگی از همین رکورد تغذیه می‌شوند. */
final class Catalog
{
    public const PUBLIC_WHERE = "p.status = 'published' AND p.deleted_at IS NULL";
    public const LIST_WHERE = "p.status = 'published' AND p.deleted_at IS NULL AND p.catalog_visibility = 'visible'";

    /** تصویر خراب/مسدود → جانشین متنی (تصویر ماشین دیگر جایگزین نمی‌شود) */
    public const ONERROR = "this.onerror=null;this.replaceWith(Object.assign(document.createElement('span'),{className:'photo-fallback',textContent:'تصویر در دسترس نیست'}))";

    public static function mediaUrl(?array $m): ?string
    {
        if (!$m) return null;
        // فایل هنوز دانلود نشده: همان آدرس اصلی سایت آریو (مثل طرح تحویلی)؛ در سایت نهایی همان دامنه است
        if (empty($m['path'])) return (!empty($m['source_url']) && str_starts_with($m['source_url'], 'https://ario.co/')) ? $m['source_url'] : null;
        return ($m['storage'] === 'assets' ? '/assets/' : ($m['storage'] === 'legacy' ? '/wp-content/uploads/' : '/uploads/')) . ltrim($m['path'], '/');
    }
    public static function productUrl(int $productId): ?string
    {
        $raw = DB::val("SELECT path_raw FROM {p}permalinks WHERE target_type = 'product' AND target_id = ? AND is_canonical = 1 LIMIT 1", [$productId]);
        return $raw === null ? null : Text::urlFromPath((string)$raw);
    }
    public static function byPath(string $requestPath): ?array
    {
        $hash = Text::pathHash($requestPath);
        $link = DB::one("SELECT target_id, path_raw FROM {p}permalinks WHERE path_hash = ? AND target_type = 'product'", [$hash]);
        if (!$link) return null;
        $p = DB::one('SELECT * FROM {p}products WHERE id = ? AND deleted_at IS NULL', [$link['target_id']]);
        if (!$p) return null;
        $p['_path_raw'] = $link['path_raw'];
        return $p;
    }
    public static function brand(?int $id): ?array
    {
        if (!$id) return null;
        $b = DB::one('SELECT * FROM {p}brands WHERE id = ?', [$id]);
        if ($b) $b['logo_url'] = self::mediaUrl($b['logo_media_id'] ? DB::one('SELECT * FROM {p}media WHERE id = ?', [$b['logo_media_id']]) : null);
        return $b;
    }
    public static function brandUrl(array $b): ?string
    {
        $v = $b['filter_value'] ?? null;
        return $v ? '/product/?filter_brand=' . rawurlencode($v) : null;   // فقط اگر مقدار فیلتر قدیم شاهد دارد
    }
    public static function mainImage(int $productId): ?array
    {
        return DB::one("SELECT m.* FROM {p}product_media pm JOIN {p}media m ON m.id = pm.media_id WHERE pm.product_id = ? AND pm.role = 'main' ORDER BY pm.position LIMIT 1", [$productId]);
    }
    /** تصویر کارت: نقش card، وگرنه تصویر اصلی؛ فقط اگر فایل واقعاً روی سرور باشد */
    public static function cardImage(int $productId): ?array
    {
        $m = DB::one("SELECT m.* FROM {p}product_media pm JOIN {p}media m ON m.id = pm.media_id WHERE pm.product_id = ? AND pm.role = 'card' AND (m.path IS NOT NULL OR m.source_url IS NOT NULL) LIMIT 1", [$productId]);
        if ($m) return $m;
        $m = self::mainImage($productId);
        return $m && self::mediaUrl($m) ? $m : null;
    }
    public static function gallery(int $productId): array
    {
        return DB::all("SELECT m.* FROM {p}product_media pm JOIN {p}media m ON m.id = pm.media_id WHERE pm.product_id = ? AND pm.role = 'gallery' AND (m.path IS NOT NULL OR m.source_url IS NOT NULL) ORDER BY pm.position", [$productId]);
    }
    public static function attributes(int $productId): array
    {
        return DB::all('SELECT * FROM {p}product_attributes WHERE product_id = ? AND is_visible = 1 ORDER BY position, id', [$productId]);
    }
    public static function primaryCategory(int $productId): ?array
    {
        return DB::one('SELECT c.* FROM {p}product_category pc JOIN {p}categories c ON c.id = pc.category_id WHERE pc.product_id = ? ORDER BY pc.is_primary DESC, c.id LIMIT 1', [$productId]);
    }
    /** کارت‌های ویترین خانه */
    public static function showcase(): array
    {
        return DB::all('SELECT p.* FROM {p}products p WHERE ' . self::LIST_WHERE . ' AND p.home_showcase = 1 ORDER BY p.home_order, p.id');
    }
    public static function listing(array $where, array $params, int $limit, int $offset): array
    {
        $sql = 'FROM {p}products p ' . ($where['join'] ?? '') . ' WHERE ' . self::LIST_WHERE . ($where['sql'] ?? '');
        $total = (int)DB::val('SELECT COUNT(DISTINCT p.id) ' . $sql, $params);
        $rows = DB::all('SELECT DISTINCT p.* ' . $sql . ' ORDER BY p.id DESC LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset, $params);
        return [$rows, $total];
    }
    /** HTML کارت (همان ساختار طراحی) از رکورد محصول */
    public static function cardHtml(array $p): string
    {
        $url = self::productUrl((int)$p['id']) ?? '#';
        $img = self::cardImage((int)$p['id']);
        $src = self::mediaUrl($img);
        $brand = self::brand($p['brand_id'] ? (int)$p['brand_id'] : null);
        $fam = e((string)($p['home_family'] ?: 'other'));
        $h = '<article class="product" data-family="' . $fam . '"><a class="packshot" href="' . e($url) . '">';
        $h .= $src ? '<img alt="' . e($p['title']) . '" loading="lazy"' . ($img['width'] ? ' width="' . (int)$img['width'] . '" height="' . (int)$img['height'] . '"' : '') . ' src="' . e($src) . '" onerror="' . self::ONERROR . '">'
                   : '<span class="noimage" role="img" aria-label="' . e($p['title']) . '"></span>';
        $h .= '</a><div class="pdata">';
        if ($brand && $brand['logo_url']) {
            $bu = self::brandUrl($brand);
            $logo = '<img alt="' . e($brand['name_fa']) . '" loading="lazy" src="' . e($brand['logo_url']) . '">';
            $h .= $bu ? '<a href="' . e($bu) . '">' . $logo . '</a>' : $logo;
        } else {
            $h .= '<span class="brandspace" aria-hidden="true"></span>';     // جای ثابت لوگو؛ لوگو یا لینک ساختگی ساخته نمی‌شود
        }
        $h .= '<h3><a href="' . e($url) . '">' . e($p['title']) . '</a></h3><a class="quote" href="' . e($url) . '">' . e((string)Settings::get('inquiry_button')) . ' ←</a></div></article>';
        return $h;
    }
}
