<?php
declare(strict_types=1);
namespace Ario;

/**
 * کش فایل‌محور (بدون Redis/Memcached). همه کلیدها شماره نسخه سراسری دارند؛
 * هر تغییر محتوا (ویرایش محصول، import، انتشار، تنظیمات) Cache::bump() می‌زند و کل کش بی‌اعتبار می‌شود.
 */
final class Cache
{
    private static ?string $ver = null;

    private static function version(): string
    {
        if (self::$ver === null) self::$ver = (string)(Settings::get('cache_version', '1'));
        return self::$ver;
    }
    private static function file(string $key): string
    {
        return ARIO_STORAGE . '/cache/' . self::version() . '-' . sha1($key) . '.php';
    }
    public static function remember(string $key, int $ttl, callable $build): mixed
    {
        $f = self::file($key);
        if (is_file($f) && filemtime($f) > time() - $ttl) {
            $d = @include $f;
            if (is_array($d) && array_key_exists('v', $d)) return $d['v'];
        }
        $v = $build();
        $dir = ARIO_STORAGE . '/cache';
        if (is_dir($dir) && is_writable($dir)) {
            $tmp = $f . '.' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, '<?php return ' . var_export(['v' => $v], true) . ';', LOCK_EX) !== false) @rename($tmp, $f);
        }
        return $v;
    }
    /** نسخه جدید = همه کش‌های قبلی بی‌اعتبار؛ فایل‌های قدیمی حذف می‌شوند */
    public static function bump(): void
    {
        $new = (string)((int)self::version() + 1);
        Settings::set('cache_version', $new);
        $old = self::$ver; self::$ver = $new;
        foreach (glob(ARIO_STORAGE . '/cache/' . $old . '-*.php') ?: [] as $f) @unlink($f);
    }
}
