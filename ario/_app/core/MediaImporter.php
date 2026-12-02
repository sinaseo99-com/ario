<?php
declare(strict_types=1);
namespace Ario;

/**
 * انتقال مرحله‌ای رسانه‌های محصول از سایت قدیم به فضای محلی: wp-content/uploads/<مسیر اصلی> (همان URL پس از انتقال دامنه معتبر می‌ماند).
 * قابل توقف/ادامه (cursor)، تلاش مجدد، تشخیص تکراری با sha256، فقط میزبان مجاز، فقط تصویر، خطا برای هر فایل ثبت می‌شود.
 */
final class MediaImporter
{
    public static function hosts(): array { return array_filter(array_map('trim', explode(',', (string)Settings::get('media_hosts', 'ario.co')))); }
    public static function legacyDir(): string { return ARIO_ROOT . '/wp-content/uploads'; }

    public static function pending(): int { return (int)DB::val("SELECT COUNT(*) FROM {p}media WHERE path IS NULL AND source_url IS NOT NULL"); }

    public static function start(?int $userId = null): int
    {
        return DB::insert('import_runs', ['source' => 'media', 'file_name' => 'wp-content/uploads', 'mode' => 'real', 'state' => 'pending', 'total_rows' => self::pending(), 'user_id' => $userId, 'started_at' => DB::now()]);
    }

    /** @return array{processed:int,done:bool,counts:array<string,int>,remaining:int} */
    public static function runChunk(int $runId, int $limit = 6): array
    {
        $run = DB::one('SELECT * FROM {p}import_runs WHERE id = ?', [$runId]);
        DB::update('import_runs', ['state' => 'running'], 'id = ?', [$runId]);
        $rows = DB::all("SELECT * FROM {p}media WHERE path IS NULL AND source_url IS NOT NULL AND id > ? ORDER BY id LIMIT " . (int)$limit, [(int)$run['cursor_pos']]);
        $counts = []; $last = (int)$run['cursor_pos'];
        foreach ($rows as $m) {
            $last = (int)$m['id'];
            try { [$act, $msg] = self::one($m); } catch (\Throwable $e) { $act = 'error'; $msg = mb_substr($e->getMessage(), 0, 480); }
            DB::insert('import_rows', ['run_id' => $runId, 'legacy_id' => (string)$m['id'], 'action' => $act, 'entity_id' => (int)$m['id'], 'message' => $msg]);
            $counts[$act] = ($counts[$act] ?? 0) + 1;
        }
        $remaining = (int)DB::val("SELECT COUNT(*) FROM {p}media WHERE path IS NULL AND source_url IS NOT NULL AND id > ?", [$last]);
        $done = $remaining === 0;
        DB::update('import_runs', ['cursor_pos' => $last, 'state' => $done ? 'done' : 'running', 'finished_at' => $done ? DB::now() : null], 'id = ?', [$runId]);
        if ($done) {
            $sum = DB::all('SELECT action, COUNT(*) c FROM {p}import_rows WHERE run_id = ? GROUP BY action', [$runId]);
            DB::update('import_runs', ['summary' => json_encode(array_column($sum, 'c', 'action'), JSON_UNESCAPED_UNICODE)], 'id = ?', [$runId]);
            Cache::bump(); Search::reindex();
        }
        return ['processed' => count($rows), 'done' => $done, 'counts' => $counts, 'remaining' => $remaining];
    }

    /** تلاش مجدد برای خطاها: cursor صفر می‌شود (فایل‌های موفق path دارند و دوباره دانلود نمی‌شوند) */
    public static function retry(int $runId): void { DB::update('import_runs', ['cursor_pos' => 0, 'state' => 'pending'], 'id = ?', [$runId]); }

    /** @return array{0:string,1:string} */
    private static function one(array $m): array
    {
        $url = (string)$m['source_url']; $u = parse_url($url);
        $host = strtolower((string)($u['host'] ?? ''));
        if (!in_array($host, self::hosts(), true)) throw new \RuntimeException('میزبان مجاز نیست: ' . $host);
        $pathPart = rawurldecode((string)($u['path'] ?? ''));
        $rel = preg_match('#/wp-content/uploads/(.+)$#', $pathPart, $mm) ? $mm[1] : 'imported/' . basename($pathPart);
        if (str_contains($rel, '..') || !preg_match('#^[^\0]+\.(jpe?g|png|webp|gif)$#i', $rel)) throw new \RuntimeException('مسیر/پسوند فایل مجاز نیست: ' . $rel);
        $body = self::fetch($url);
        $tmp = tempnam(sys_get_temp_dir(), 'ario'); file_put_contents($tmp, $body);
        try {
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp); $info = @getimagesize($tmp);
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true) || !$info) throw new \RuntimeException('فایل تصویر معتبر نیست (' . $mime . ')');
            if (preg_match('/<\?(php|=)|<script/i', substr($body, 0, 65536))) throw new \RuntimeException('فایل شامل کد اجرایی است');
            $sha = hash('sha256', $body);
            if ($dup = DB::one("SELECT path, storage FROM {p}media WHERE sha256 = ? AND path IS NOT NULL AND id <> ? LIMIT 1", [$sha, $m['id']])) {      // تکراری: همان فایل، بدون نوشتن دوباره
                DB::update('media', ['path' => $dup['path'], 'storage' => $dup['storage'], 'mime' => $mime, 'width' => $info[0], 'height' => $info[1], 'sha256' => $sha], 'id = ?', [$m['id']]);
                return ['duplicate', 'همان فایل قبلاً موجود بود'];
            }
            $dest = self::legacyDir() . '/' . $rel;
            if (!is_dir(dirname($dest)) && !@mkdir(dirname($dest), 0755, true)) throw new \RuntimeException('پوشه wp-content/uploads قابل نوشتن نیست');
            self::guard();
            if (file_put_contents($dest, $body) === false) throw new \RuntimeException('نوشتن فایل ناموفق');
            DB::update('media', ['path' => $rel, 'storage' => 'legacy', 'mime' => $mime, 'width' => $info[0], 'height' => $info[1], 'sha256' => $sha], 'id = ?', [$m['id']]);
            return ['downloaded', $rel];
        } finally { @unlink($tmp); }
    }
    private static function guard(): void
    {
        $h = self::legacyDir() . '/.htaccess';
        if (!is_file($h) && is_dir(self::legacyDir())) file_put_contents($h, file_get_contents(ARIO_ROOT . '/uploads/.htaccess'));
    }
    private static function fetch(string $url): string
    {
        if (function_exists('curl_init')) {
            $c = curl_init($url); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXFILESIZE => 8388608, CURLOPT_USERAGENT => 'AriaCMS-media-import']);
            $b = curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); $err = curl_error($c); curl_close($c);
            if ($b === false || $code !== 200) throw new \RuntimeException('دریافت ناموفق (HTTP ' . $code . ($err ? ' ' . $err : '') . ')');
            return (string)$b;
        }
        $ctx = stream_context_create(['http' => ['timeout' => 20, 'follow_location' => 0, 'ignore_errors' => true, 'header' => "User-Agent: AriaCMS-media-import\r\n"]]);
        $b = @file_get_contents($url, false, $ctx);
        if ($b === false || !str_contains((string)($http_response_header[0] ?? ''), '200')) throw new \RuntimeException('دریافت ناموفق');
        return $b;
    }
}
