<?php
declare(strict_types=1);
namespace Ario;

/** مسیر عمومی محتوای ساخته‌شده در پنل (مقاله/برگه): نامک فارسی، بررسی تعارض، تغییر مسیر با ریدایرکت ۳۰۱ و کنترل حلقه. */
final class Pathing
{
    private const RESERVED = ['admin', 'blog', 'cat', 'author', 'product', 'brand', 'assets', 'uploads', 'install', 'wp-content', 'wp-admin', 'wp-json', 'sitemap.xml', 'robots.txt', 'all-posts', 'inquiry', 'feedback', 'compare', 'search', '_ario', '_app', '_storage', 'api'];

    public static function slugify(string $s): string
    {
        $s = Text::nfc(trim($s));
        $s = preg_replace('/[\x{200c}]+/u', '-', $s) ?? $s;
        $s = preg_replace('/[^\p{L}\p{N}\-]+/u', '-', $s) ?? $s;
        $s = preg_replace('/-{2,}/', '-', $s) ?? $s;
        return mb_strtolower(trim($s, '-'));
    }

    /** @return string|null پیام خطا یا null اگر مسیر آزاد و معتبر است */
    public static function check(string $raw, ?string $type = null, ?int $id = null): ?string
    {
        $raw = trim(rawurldecode($raw), '/');
        if ($raw === '' || mb_strlen($raw) > 180) return 'نامک خالی یا بیش از حد بلند است.';
        if (preg_match('/[\s?#<>"\\\\]/u', $raw)) return 'نامک نباید فاصله یا نویسه‌های ویژه داشته باشد.';
        if (in_array(mb_strtolower(explode('/', $raw)[0]), self::RESERVED, true)) return 'این نامک برای بخش‌های سیستم رزرو است.';
        $h = Text::pathHash($raw);
        $pl = DB::one('SELECT target_type, target_id FROM {p}permalinks WHERE path_hash = ?', [$h]);
        if ($pl && !($pl['target_type'] === $type && (int)$pl['target_id'] === $id)) return 'این نشانی قبلاً برای محتوای دیگری استفاده شده است.';
        if (DB::val('SELECT id FROM {p}redirects WHERE from_hash = ? AND enabled = 1', [$h])) return 'این نشانی ریدایرکت فعال دارد؛ ابتدا آن را در «تغییر مسیرها» حذف کنید.';
        if (DB::val("SELECT id FROM {p}categories WHERE public_path IS NOT NULL AND public_path = ?", [$raw])) return 'این نشانی مسیر یک دستهٔ محصول است.';
        return null;
    }

    public static function canonical(string $type, int $id): ?string
    {
        $r = DB::val('SELECT path_raw FROM {p}permalinks WHERE target_type = ? AND target_id = ? AND is_canonical = 1 LIMIT 1', [$type, $id]);
        return $r === null ? null : (string)$r;
    }

    public static function create(string $type, int $id, string $raw): void
    {
        $raw = trim(rawurldecode($raw), '/');
        if (($e = self::check($raw, $type, $id)) !== null) throw new \RuntimeException($e);
        DB::insert('permalinks', ['path_hash' => Text::pathHash($raw), 'path_key' => Text::pathKey($raw), 'path_raw' => $raw, 'target_type' => $type, 'target_id' => $id, 'is_canonical' => 1, 'created_at' => DB::now()]);
    }

    /** تغییر نامک: مسیر قدیم به جدید ریدایرکت ۳۰۱ می‌شود (فقط اگر منتشرشده بوده)، حلقه و زنجیره بررسی می‌شود. */
    public static function move(string $type, int $id, string $newRaw, bool $redirectOld): void
    {
        $newRaw = trim(rawurldecode($newRaw), '/');
        $old = self::canonical($type, $id);
        if ($old === null) { self::create($type, $id, $newRaw); return; }
        if (Text::pathHash($old) === Text::pathHash($newRaw)) { if ($old !== $newRaw) DB::exec('UPDATE {p}permalinks SET path_raw = ?, path_key = ? WHERE target_type = ? AND target_id = ? AND is_canonical = 1', [$newRaw, Text::pathKey($newRaw), $type, $id]); return; }
        if (($e = self::check($newRaw, $type, $id)) !== null) throw new \RuntimeException($e);
        DB::tx(function () use ($type, $id, $old, $newRaw, $redirectOld) {
            DB::exec('DELETE FROM {p}permalinks WHERE target_type = ? AND target_id = ? AND is_canonical = 1', [$type, $id]);
            DB::insert('permalinks', ['path_hash' => Text::pathHash($newRaw), 'path_key' => Text::pathKey($newRaw), 'path_raw' => $newRaw, 'target_type' => $type, 'target_id' => $id, 'is_canonical' => 1, 'created_at' => DB::now()]);
            // ریدایرکت‌هایی که به مسیر قدیم می‌رفتند مستقیم به مسیر جدید بروند (بدون زنجیره)
            $oldUrl = Text::urlFromPath($old); $newUrl = Text::urlFromPath($newRaw);
            DB::exec('UPDATE {p}redirects SET to_path = ? WHERE to_path = ?', [$newUrl, $oldUrl]);
            DB::exec('DELETE FROM {p}redirects WHERE from_hash = ?', [Text::pathHash($newRaw)]);
            if ($redirectOld) DB::exec('INSERT INTO {p}redirects (from_hash, from_path, to_path, code, enabled, note, created_at) VALUES (?,?,?,?,1,?,?) ON DUPLICATE KEY UPDATE to_path = VALUES(to_path), enabled = 1', [Text::pathHash($old), mb_substr($oldUrl, 0, 700), mb_substr($newUrl, 0, 700), 301, 'تغییر نامک از پنل', DB::now()]);
        });
        Cache::bump();
    }
}
