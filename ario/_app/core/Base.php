<?php
declare(strict_types=1);
namespace Ario;

/**
 * مسیر پایه نصب (مثلاً «/sina»). تنها نقطهٔ مدیریت پیشوند:
 *  - داده و مسیرهای اصلی همیشه بدون پیشوند ذخیره می‌شوند (انتقال بعدی به ریشهٔ دامنه فقط با خالی‌کردن base_path).
 *  - ورودی: Http::path() پیشوند را برمی‌دارد.  خروجی: فیلتر HTML/JSON/Location پیشوند را به پیوندهای ریشه‌ای می‌افزاید.
 *  - پیوند مطلق به دامنهٔ اصلی (ario.co) در حالت آزمایشی به همین نصب هدایت می‌شود تا بازدیدکننده ناخواسته به سایت اصلی نرود.
 */
final class Base
{
    private static ?string $prefix = null;

    /** '' یا '/sina' (بدون اسلش پایانی) */
    public static function prefix(): string
    {
        if (self::$prefix !== null) return self::$prefix;
        return self::$prefix = Config::exists() ? self::clean((string)Config::get('base_path', '')) : self::detect();
    }
    public static function clean(string $p): string
    {
        $p = '/' . trim($p, '/');
        return ($p === '/' || !preg_match('#^/[A-Za-z0-9._\-/]+$#', $p) || str_contains($p, '..')) ? '' : $p;
    }
    /** پیشوند را از آدرس اجرای فعلی حدس می‌زند (نصب‌کننده): /sina/install/index.php → /sina */
    public static function detect(): string
    {
        $s = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $s = preg_replace('#/(install/)?index\.php$#', '', $s) ?? '';
        return self::clean($s);
    }
    public static function reset(): void { self::$prefix = null; }

    /** مسیر درخواست بدون پیشوند */
    public static function strip(string $path): string
    {
        $p = self::prefix();
        if ($p === '') return $path;
        if ($path === $p) return '/';
        return str_starts_with($path, $p . '/') ? substr($path, strlen($p)) : $path;
    }
    /** پیوند ریشه‌ای ('/x') ← با پیشوند. مطلق، نسبی، # و mailto دست‌نخورده. */
    public static function url(string $u): string
    {
        $p = self::prefix();
        if ($p === '' || $u === '' || $u[0] !== '/' || str_starts_with($u, '//')) return $u;
        if ($u === $p || str_starts_with($u, $p . '/') || str_starts_with($u, $p . '?')) return $u;
        return $p . $u;
    }

    private const ATTR = 'href|src|action|poster|formaction|data-src|data-href|data-url|data-pdf|data-image|data-poster|data-video|data-open|data-link';

    public static function start(): void
    {
        if (self::prefix() === '' && !self::hosts()) return;
        ob_start([self::class, 'flush']);
    }
    public static function flush(string $buf): string
    {
        $type = '';
        foreach (headers_list() as $h) if (stripos($h, 'content-type:') === 0) $type = strtolower($h);
        if ($type !== '' && !str_contains($type, 'text/html')) return $buf;
        return self::html($buf);
    }

    /** میزبان‌های سایت اصلی که در حالت آزمایشی به همین نصب تبدیل می‌شوند (config: localize_hosts) */
    public static function hosts(): array
    {
        $h = (string)Config::get('localize_hosts', '');
        return $h === '' ? [] : array_values(array_filter(array_map('trim', explode(',', strtolower($h)))));
    }

    public static function html(string $h): string
    {
        $p = self::prefix();
        if ($hosts = self::hosts()) {
            $re = '#(["\'(=\s])https?://(?:www\.)?(?:' . implode('|', array_map('preg_quote', $hosts)) . ')(?=[/?\\#"\')\s<]|$)(/[^"\'\s<>)]*)?#iu';
            $h = preg_replace_callback($re, static function ($m) {
                $path = ($m[2] ?? '') === '' ? '/' : $m[2];
                // فایل‌های uploads که روی همین نصب کپی نشده‌اند به آدرس اصلی می‌مانند (نه تصویر شکسته، نه جایگزین نادرست)
                if (str_starts_with($path, '/wp-content/uploads/') && !is_file(ARIO_ROOT . rawurldecode((string)strtok($path, '?')))) return $m[0];
                if (!Links::served($path)) return $m[0];                  // مسیری که این نصب سرو نمی‌کند (مثلا بخش‌های وردپرس) به سایت اصلی می‌ماند
                return $m[1] . self::url($path);
            }, $h) ?? $h;
        }
        if ($p === '') return $h;
        if (!str_contains($h, 'window.ARIO_BASE')) $h = preg_replace('#<head([^>]*)>#i', '<head$1><script>window.ARIO_BASE=' . json_encode($p) . '</script>', $h, 1) ?? $h;
        $h = preg_replace_callback('#(\s(?:' . self::ATTR . ')=)(["\'])(/(?!/)[^"\']*)\2#i', static fn($m) => $m[1] . $m[2] . self::url(html_entity_decode($m[3], ENT_QUOTES)) . $m[2], $h) ?? $h;
        $h = preg_replace_callback('#(\s(?:srcset|imagesrcset)=)(["\'])([^"\']*)\2#i', static function ($m) {
            $parts = array_map(static fn($s) => preg_replace_callback('#^(\s*)(/(?!/)\S*)#', static fn($x) => $x[1] . self::url($x[2]), $s), explode(',', $m[3]));
            return $m[1] . $m[2] . implode(',', $parts) . $m[2];
        }, $h) ?? $h;
        $h = preg_replace_callback('#url\(\s*(["\']?)(/(?!/)[^)"\']*)\1\s*\)#', static fn($m) => 'url(' . $m[1] . self::url($m[2]) . $m[1] . ')', $h) ?? $h;
        $h = preg_replace_callback('#(<script(?![^>]*\ssrc=)[^>]*>)(.*?)(</script>)#is', static function ($m) {
            if (stripos($m[1], 'ld+json') !== false) return $m[0];
            $js = preg_replace('#(["\'`])/(admin|search|compare|inquiry|service-request|feedback|assets|product|cron|install|wp-content|category|brand|blog|all-posts)(?=[/?"\'`\\#]|$)#', '$1' . self::prefix() . '/$2', $m[2]);
            return $m[1] . $js . $m[3];
        }, $h) ?? $h;
        $h = preg_replace_callback('#(<meta[^>]+http-equiv=["\']refresh["\'][^>]+content=["\'][^"\']*url=)(/(?!/)[^"\']*)#i', static fn($m) => $m[1] . self::url($m[2]), $h) ?? $h;
        return $h;
    }

    /** مقادیر مسیر در JSON */
    public static function json(mixed $v, ?string $key = null): mixed
    {
        if (self::prefix() === '') return $v;
        if (is_array($v)) { foreach ($v as $k => $x) $v[$k] = self::json($x, is_string($k) ? $k : $key); return $v; }
        if (is_string($v) && $key !== null && in_array($key, ['url', 'href', 'image', 'img', 'redirect', 'location', 'action', 'thanks', 'next', 'prev', 'back', 'src'], true)) return self::url($v);
        return $v;
    }
}
