<?php
declare(strict_types=1);
namespace Ario;

/**
 * پیوندهای مطلق ario.co فقط وقتی به مسیر نسبی تبدیل می‌شوند که همین سایت واقعاً آن مسیر را سرو می‌کند.
 * بقیه دست‌نخورده می‌مانند (نه 404 محلی، نه ریدایرکت حدسی).
 */
final class Links
{
    private static ?array $known = null;
    public const FIXED = ['', 'product'];

    private static function known(): array
    {
        if (self::$known !== null) return self::$known;
        self::$known = array_fill_keys(array_map(fn($p) => Text::pathKey($p), self::FIXED), true);
        try {
            foreach (DB::all("SELECT pl.path_key FROM {p}permalinks pl JOIN {p}products pr ON pr.id = pl.target_id AND pl.target_type = 'product' WHERE pr.status = 'published' AND pr.deleted_at IS NULL") as $r) self::$known[$r['path_key']] = true;
            foreach (DB::all("SELECT pl.path_key FROM {p}permalinks pl JOIN {p}pages pg ON pg.id = pl.target_id AND pl.target_type = 'page' WHERE pg.status IN ('published','scheduled')") as $r) self::$known[$r['path_key']] = true;
            foreach (DB::all("SELECT pl.path_key FROM {p}permalinks pl JOIN {p}articles a ON a.id = pl.target_id AND pl.target_type = 'article' WHERE a.status = 'published'") as $r) self::$known[$r['path_key']] = true;
            self::$known[Text::pathKey('blog')] = true; self::$known[Text::pathKey('all-posts')] = true;
            foreach (DB::all("SELECT public_path FROM {p}categories WHERE public_path IS NOT NULL") as $r) self::$known[Text::pathKey($r['public_path'])] = true;
        } catch (\Throwable) {}
        return self::$known;
    }

    /** آیا این نصب همین مسیر را واقعاً سرو می‌کند؟ (برای حالت آزمایشی: بقیهٔ پیوندها به سایت اصلی می‌مانند، نه 404 محلی) */
    public static function served(string $path): bool
    {
        $raw = $path; $path = '/' . ltrim((string)strtok($path, '?#'), '/');
        if (preg_match('#^/product/?$#', $path) && preg_match('#[?&]filter_brand=([^&\#]*)#', $raw, $bm)) {
            $v = rawurldecode($bm[1]);
            return (bool)DB::val('SELECT id FROM {p}brands WHERE filter_value = ? OR slug = ? OR name_fa = ? OR name_latin = ?', [$v, $v, $v, $v]);
        }
        if (preg_match('#^/(assets|uploads|wp-content|admin|install|search|compare|feedback|service-request|brand|blog|cat|author|all-posts|sitemap\.xml|robots\.txt)(/|$)#', $path) || preg_match('#^/product/?$#', $path)) return true;
        $k = self::known();
        return isset($k[Text::pathKey(preg_replace('#/{2,}#', '/', rawurldecode($path)))]) || isset($k[Text::pathKey(preg_replace('#/{2,}#', '/', $path))]);
    }

    public static function localize(string $html): string
    {
        $known = self::known();
        return preg_replace_callback('#href="https?://(?:www\.)?ario\.co(/[^"\#?]*)?((?:\?[^"\#]*)?(?:\#[^"]*)?)"#u', static function ($m) use ($known) {
            $path = $m[1] ?? '/';
            $query = html_entity_decode($m[2] ?? '');
            $key = Text::pathKey(preg_replace('#/{2,}#', '/', $path));
            if ($key === '' && $query === '') return 'href="/"';
            if (isset($known[$key]) && ($key !== 'product' || $query === '' || (str_starts_with($query, '?filter_brand=') && self::served('/product/' . $query)) || str_starts_with($query, '?orderby='))) {
                return 'href="' . ($key === '' ? '/' : preg_replace('#/{2,}#', '/', $path)) . $m[2] . '"';
            }
            return $m[0];
        }, $html) ?? $html;
    }
}
