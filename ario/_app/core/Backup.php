<?php
declare(strict_types=1);
namespace Ario;

/**
 * بکاپ خصوصی روی همان هاست (DB + uploads + config)، فقط ۴ بکاپ سالم آخر؛ بازیابی؛ انتقال؛ به‌روزرسانی امضاشده با بازگشت.
 * همه در درخواست‌های کوتاه PHP؛ بدون SSH/Composer/صف دائمی. دامپ DB با {p} به‌جای پیشوند، پس بین نصب‌ها با پیشوند متفاوت هم قابل انتقال است.
 */
final class Backup
{
    private const SEP = "\n/*ARIO-END*/\n";
    private const KEEP = 4;
    private const SKIP_TABLES = ['backups', 'rate_limits', 'login_attempts'];

    public static function dir(): string { $d = ARIO_STORAGE . '/backups'; if (!is_dir($d)) @mkdir($d, 0750, true); return $d; }
    public static function cronToken(): string
    {
        $t = (string)Settings::get('cron_token', '');
        if (strlen($t) < 20) { $t = bin2hex(random_bytes(16)); Settings::set('cron_token', $t); }
        return $t;
    }

    /** @return array{ok:bool,file:string,detail:string,id:int} */
    public static function run(string $kind = 'manual'): array
    {
        if (!class_exists('ZipArchive')) return ['ok' => false, 'file' => '', 'detail' => 'افزونه zip فعال نیست', 'id' => 0];
        $name = $kind . '-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(2)) . '.zip';
        $path = self::dir() . '/' . $name;
        $id = DB::insert('backups', ['file' => $name, 'kind' => $kind, 'state' => 'running', 'created_at' => DB::now()]);
        $tmpSql = self::dir() . '/.dump-' . bin2hex(random_bytes(3)) . '.sql';
        try {
            $meta = self::dumpTo($tmpSql);
            if (Config::get('debug') && Settings::get('test_fail_backup') === '1') throw new \RuntimeException('خطای شبیه‌سازی‌شده (فقط حالت debug)');
            $zip = new \ZipArchive();
            if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::EXCL) !== true) throw new \RuntimeException('ساخت zip ناموفق');
            $zip->addFile($tmpSql, 'dump.sql');
            $zip->addFromString('meta.json', json_encode($meta + ['version' => ARIO_VERSION, 'created_at' => gmdate('c'), 'kind' => $kind], JSON_UNESCAPED_UNICODE));
            if (is_file(Config::path())) $zip->addFile(Config::path(), 'config.php');
            $n = 0;
            foreach (['uploads', 'wp-content/uploads'] as $rel) {
                $up = ARIO_ROOT . '/' . $rel;
                if (is_dir($up)) foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($up, \FilesystemIterator::SKIP_DOTS)) as $f) {
                    if ($f->isFile() && !in_array($f->getFilename(), ['.htaccess', 'index.html'], true)) { $zip->addFile($f->getPathname(), $rel . '/' . ltrim(substr($f->getPathname(), strlen($up)), '/')); $n++; }
                }
            }
            if (!$zip->close()) throw new \RuntimeException('نوشتن zip ناموفق (فضای دیسک؟)');
            @unlink($tmpSql);
            self::verify($path, $meta['tables']);                      // بکاپ جدید باید کامل و قابل‌خواندن باشد
            DB::update('backups', ['state' => 'ok', 'size_bytes' => (int)filesize($path), 'sha256' => hash_file('sha256', $path), 'detail' => $meta['tables'] . ' جدول، ' . $n . ' فایل رسانه'], 'id = ?', [$id]);
            self::retention();                                        // فقط پس از اعتبارسنجی موفق، قدیمی‌ها پاک می‌شوند
            return ['ok' => true, 'file' => $name, 'detail' => 'ok', 'id' => $id];
        } catch (\Throwable $e) {
            @unlink($tmpSql); @unlink($path);                         // ناموفق: فقط همین فایل ناقص حذف می‌شود؛ بکاپ‌های سالم دست‌نخورده
            DB::update('backups', ['state' => 'failed', 'detail' => mb_substr($e->getMessage(), 0, 480)], 'id = ?', [$id]);
            return ['ok' => false, 'file' => $name, 'detail' => $e->getMessage(), 'id' => $id];
        }
    }

    /** @return array{tables:int,rows:int} */
    private static function dumpTo(string $file): array
    {
        $pdo = DB::pdo(); $pfx = DB::$prefix; $fh = fopen($file, 'wb'); if (!$fh) throw new \RuntimeException('فایل موقت قابل‌نوشتن نیست');
        $tables = 0; $rows = 0;
        $list = array_column(DB::all('SELECT table_name t FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE ?', [str_replace('_', '\_', $pfx) . '%']), 't');
        sort($list);
        foreach ($list as $t) {
            $short = substr($t, strlen($pfx));
            if (in_array($short, self::SKIP_TABLES, true)) continue;
            $create = (string)$pdo->query('SHOW CREATE TABLE `' . $t . '`')->fetch(\PDO::FETCH_NUM)[1];
            fwrite($fh, 'DROP TABLE IF EXISTS `{p}' . $short . '`' . self::SEP . preg_replace('/^CREATE TABLE `' . preg_quote($t, '/') . '`/', 'CREATE TABLE `{p}' . $short . '`', $create) . self::SEP);
            $off = 0;
            do {
                $st = $pdo->query('SELECT * FROM `' . $t . '` LIMIT 400 OFFSET ' . $off); $chunk = $st->fetchAll(\PDO::FETCH_NUM); if (!$chunk) break;
                $vals = [];
                foreach ($chunk as $r) $vals[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r)) . ')';
                fwrite($fh, 'INSERT INTO `{p}' . $short . '` VALUES ' . implode(',', $vals) . self::SEP);
                $rows += count($chunk); $off += 400;
            } while (count($chunk) === 400);
            $tables++;
        }
        fclose($fh);
        return ['tables' => $tables, 'rows' => $rows];
    }

    private static function verify(string $path, int $tables): void
    {
        $z = new \ZipArchive();
        if ($z->open($path, \ZipArchive::CHECKCONS) !== true) throw new \RuntimeException('بکاپ ساخته‌شده خوانا نیست');
        $meta = json_decode((string)$z->getFromName('meta.json'), true);
        $dump = $z->getStream('dump.sql'); if (!$dump || !is_array($meta)) throw new \RuntimeException('بکاپ ناقص است');
        $c = 0; while (!feof($dump)) { $line = fgets($dump); if ($line !== false && str_starts_with($line, 'CREATE TABLE')) $c++; }
        fclose($dump); $z->close();
        if ($c !== $tables) throw new \RuntimeException('تعداد جدول‌های بکاپ با دیتابیس نمی‌خواند');
    }

    /** فقط بکاپ‌های سالم شمرده می‌شوند؛ پس از اعتبارسنجی جدید، قدیمی‌ترها (جز ۴ تای آخر) حذف می‌شوند */
    private static function retention(): void
    {
        $ok = DB::all("SELECT id, file FROM {p}backups WHERE state = 'ok' ORDER BY id DESC");
        foreach (array_slice($ok, self::KEEP) as $b) { @unlink(self::dir() . '/' . basename($b['file'])); DB::exec('DELETE FROM {p}backups WHERE id = ?', [$b['id']]); }
        foreach (DB::all("SELECT id, file FROM {p}backups WHERE state = 'failed' AND created_at < ?", [gmdate('Y-m-d H:i:s', time() - 30 * 86400)]) as $b) DB::exec('DELETE FROM {p}backups WHERE id = ?', [$b['id']]);
    }

    /** @return array{0:bool,1:string} */
    public static function restore(int $id): array
    {
        $b = DB::one("SELECT * FROM {p}backups WHERE id = ? AND state = 'ok'", [$id]);
        $file = $b ? self::dir() . '/' . basename($b['file']) : '';
        if (!$b || !is_file($file)) return [false, 'بکاپ پیدا نشد'];
        $pre = self::run('pre_restore');
        if (!$pre['ok']) return [false, 'بکاپ پیش‌از‌بازیابی ناموفق بود؛ بازیابی انجام نشد: ' . $pre['detail']];
        return self::restoreFile($file, 'بازیابی انجام شد از ' . $b['file'] . '؛ بکاپ پیش از آن: ' . $pre['file']);
    }

    /** @return array{0:bool,1:string} */
    public static function restoreFile(string $file, string $okMsg): array
    {
        $z = new \ZipArchive();
        if ($z->open($file) !== true) return [false, 'فایل بکاپ خوانا نیست'];
        $meta = json_decode((string)$z->getFromName('meta.json'), true);
        if (!is_array($meta) || $z->locateName('dump.sql') === false) return [false, 'ساختار بکاپ نامعتبر است'];
        $keepBackups = DB::all('SELECT * FROM {p}backups');                 // جدول بکاپ‌ها بازیابی نمی‌شود؛ بعد از بازیابی سر جایش می‌ماند
        $stream = $z->getStream('dump.sql'); $buf = ''; $n = 0;
        DB::pdo()->exec('SET FOREIGN_KEY_CHECKS = 0');
        while (!feof($stream)) {
            $buf .= (string)fread($stream, 65536);
            while (($p = strpos($buf, self::SEP)) !== false) {
                $stmt = substr($buf, 0, $p); $buf = substr($buf, $p + strlen(self::SEP));
                if (trim($stmt) !== '') { DB::pdo()->exec(str_replace('{p}', DB::$prefix, $stmt)); $n++; }
            }
        }
        fclose($stream);
        $files = 0;
        for ($i = 0; $i < $z->numFiles; $i++) {
            $name = (string)$z->getNameIndex($i);
            if (str_ends_with($name, '/') || str_contains($name, '..')) continue;
            if (!str_starts_with($name, 'uploads/') && !str_starts_with($name, 'wp-content/uploads/')) continue;
            $dest = ARIO_ROOT . '/' . $name; @mkdir(dirname($dest), 0755, true);
            if (preg_match('/\.(php[0-9]?|phtml|phar|htaccess)$/i', $dest)) continue;     // هرگز اجرایی بازیابی نمی‌شود
            file_put_contents($dest, (string)$z->getFromIndex($i)); $files++;
        }
        $z->close();
        Cache::bump();
        Search::reindex();
        return [true, $okMsg . ' (' . $n . ' دستور، ' . $files . ' فایل رسانه)'];
    }

    // ───────── به‌روزرسانی ─────────
    private const PROTECTED = ['_storage/', 'uploads/', 'install/', '.htaccess'];

    /** @return array{0:bool,1:string} */
    public static function update(string $zipPath): array
    {
        $z = new \ZipArchive();
        if ($z->open($zipPath) !== true) return [false, 'بسته zip معتبر نیست'];
        $manifestRaw = (string)$z->getFromName('manifest.json'); $sig = base64_decode((string)$z->getFromName('manifest.sig'), true);
        $manifest = json_decode($manifestRaw, true);
        if (!is_array($manifest) || !$sig) return [false, 'مانیفست یا امضا در بسته نیست'];
        // ۱) اصالت: امضای ed25519 با کلید عمومی داخل برنامه
        if (!function_exists('sodium_crypto_sign_verify_detached')) return [false, 'افزونه sodium برای بررسی امضا فعال نیست؛ به‌روزرسانی انجام نشد'];
        $pub = base64_decode(trim((string)@file_get_contents(ARIO_APP . '/seed/update-pubkey.b64')), true);
        if (!$pub || strlen($pub) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || !sodium_crypto_sign_verify_detached($sig, $manifestRaw, $pub)) return [false, 'امضای بسته معتبر نیست؛ رد شد'];
        // ۲) پیش‌بررسی نسخه، PHP و فضا
        $new = (string)($manifest['version'] ?? '');
        if (!preg_match('/^\d+\.\d+\.\d+(-[A-Za-z0-9.]+)?$/', $new) || version_compare($new, ARIO_VERSION, '<=')) return [false, 'نسخه بسته (' . $new . ') جدیدتر از نسخه نصب‌شده (' . ARIO_VERSION . ') نیست'];
        if (!empty($manifest['min_from']) && version_compare(ARIO_VERSION, (string)$manifest['min_from'], '<')) return [false, 'این بسته از نسخه ' . $manifest['min_from'] . ' به بالا قابل نصب است'];
        if (!empty($manifest['php_min']) && version_compare(PHP_VERSION, (string)$manifest['php_min'], '<')) return [false, 'PHP ' . $manifest['php_min'] . ' یا بالاتر لازم است'];
        $free = @disk_free_space(ARIO_STORAGE); $size = (int)filesize($zipPath);
        if ($free !== false && $free < $size * 4 + 20 * 1048576) return [false, 'فضای آزاد دیسک برای به‌روزرسانی کافی نیست'];
        foreach ($manifest['files'] ?? [] as $path => $hash) {
            if (!is_string($path) || str_contains($path, '..') || str_starts_with($path, '/') || !preg_match('/^[A-Za-z0-9_.\/\-]+$/', $path)) return [false, 'مسیر نامعتبر در بسته: ' . $path];
            foreach (self::PROTECTED as $pr) if (str_starts_with($path, $pr)) return [false, 'بسته نباید به مسیر محافظت‌شده بنویسد: ' . $path];
            $content = $z->getFromName('files/' . $path);
            if ($content === false || !hash_equals((string)$hash, hash('sha256', $content))) return [false, 'خلاصه فایل با مانیفست نمی‌خواند: ' . $path];   // تمام فایل‌ها پیش از هر تغییر بررسی می‌شوند
        }
        // ۳) بکاپ پیش از تغییر (اجباری)
        $pre = self::run('pre_update');
        if (!$pre['ok']) return [false, 'بکاپ پیش از ارتقا ناموفق بود؛ ارتقا انجام نشد: ' . $pre['detail']];
        // ۴) نسخه پشتیبان فایل‌هایی که جایگزین می‌شوند
        $rb = self::dir() . '/files-' . gmdate('Ymd-His') . '.zip'; $rz = new \ZipArchive(); $rz->open($rb, \ZipArchive::CREATE);
        $added = [];
        foreach ($manifest['files'] as $path => $_) { $abs = ARIO_ROOT . '/' . $path; if (is_file($abs)) $rz->addFile($abs, $path); else $added[] = $path; }
        $rz->addFromString('added.json', json_encode($added)); $rz->close();
        try {
            foreach ($manifest['files'] as $path => $_) { $abs = ARIO_ROOT . '/' . $path; @mkdir(dirname($abs), 0755, true); if (file_put_contents($abs, (string)$z->getFromName('files/' . $path)) === false) throw new \RuntimeException('نوشتن ناموفق: ' . $path); }
            $applied = Migrator::run();
            if (function_exists('opcache_reset')) @opcache_reset();
            Cache::bump();
            Auth::audit('update.ok', 'system', $new, 'از ' . ARIO_VERSION . ' با مهاجرت‌های ' . implode(',', $applied));
            return [true, 'به‌روزرسانی به نسخه ' . $new . ' انجام شد' . ($applied ? ' (مهاجرت: ' . implode(', ', $applied) . ')' : '')];
        } catch (\Throwable $e) {
            // ۵) بازگشت: فایل‌های قبلی + حذف فایل‌های تازه + دیتابیس از بکاپ پیش از ارتقا
            $rz = new \ZipArchive(); if ($rz->open($rb) === true) {
                for ($i = 0; $i < $rz->numFiles; $i++) { $n = (string)$rz->getNameIndex($i); if ($n !== 'added.json') file_put_contents(ARIO_ROOT . '/' . $n, (string)$rz->getFromIndex($i)); }
                foreach (json_decode((string)$rz->getFromName('added.json'), true) ?: [] as $a) @unlink(ARIO_ROOT . '/' . $a);
                $rz->close();
            }
            $db = self::restoreFile(self::dir() . '/' . $pre['file'], 'دیتابیس برگشت');
            if (function_exists('opcache_reset')) @opcache_reset();
            return [false, 'به‌روزرسانی شکست خورد و به نسخه قبلی برگشت داده شد (' . $e->getMessage() . '); ' . $db[1]];
        }
    }

    /** اجرای cron: انتشار زمان‌بندی‌شده + بکاپ هفتگی */
    public static function cron(): array
    {
        $out = ['published' => 0, 'backup' => null];
        foreach (DB::all("SELECT id FROM {p}pages WHERE status = 'scheduled' AND publish_at IS NOT NULL AND publish_at <= ?", [DB::now()]) as $r) { DB::update('pages', ['status' => 'published'], 'id = ?', [$r['id']]); $out['published']++; }
        if ($out['published']) { Cache::bump(); Search::reindex(); }
        $last = DB::val("SELECT MAX(created_at) FROM {p}backups WHERE state = 'ok' AND kind = 'weekly'");
        if (!$last || strtotime($last . ' UTC') < time() - 7 * 86400) { $r = self::run('weekly'); $out['backup'] = $r['ok'] ? $r['file'] : 'FAILED: ' . $r['detail']; }
        return $out;
    }
}
