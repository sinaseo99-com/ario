<?php
declare(strict_types=1);
namespace Ario;

final class Installer
{
    /** @return list<array{key:string,label:string,ok:bool,level:string,detail:string,hint:string}> level: required|recommended */
    public static function preflight(): array
    {
        $r = [];
        $add = function (string $key, string $label, bool $ok, string $level, string $detail, string $hint = '') use (&$r) {
            $r[] = ['key' => $key, 'label' => $label, 'ok' => $ok, 'level' => $level, 'detail' => $detail, 'hint' => $hint];
        };
        $add('php', 'نسخه PHP ≥ 8.1', PHP_VERSION_ID >= 80100, 'required', PHP_VERSION, 'از پنل هاست نسخه PHP را روی 8.1 یا 8.3 بگذارید.');
        foreach (['pdo_mysql' => 'اتصال MySQL/MariaDB', 'mbstring' => 'متن فارسی (mbstring)', 'json' => 'JSON', 'dom' => 'پاک‌سازی HTML (dom)', 'fileinfo' => 'تشخیص نوع فایل', 'hash' => 'hash', 'session' => 'نشست'] as $ext => $lbl)
            $add('ext_' . $ext, 'افزونه ' . $ext . ' — ' . $lbl, extension_loaded($ext), 'required', extension_loaded($ext) ? 'فعال' : 'غیرفعال', 'در پنل هاست (Select PHP Version → Extensions) فعال کنید.');
        $add('ext_gd', 'افزونه gd یا imagick — پردازش تصویر', extension_loaded('gd') || extension_loaded('imagick'), 'recommended', extension_loaded('gd') ? 'gd' : (extension_loaded('imagick') ? 'imagick' : 'ندارد'), 'بدون آن آپلود تصویر ابعاد را بررسی نمی‌کند.');
        $add('ext_intl', 'افزونه intl — نرمال‌سازی یونیکد', extension_loaded('intl'), 'recommended', extension_loaded('intl') ? 'فعال' : 'غیرفعال', 'بدون آن تطبیق مسیرهای فارسی NFC انجام نمی‌شود.');
        $add('ext_zip', 'افزونه zip — به‌روزرسانی/بکاپ آینده', extension_loaded('zip'), 'recommended', extension_loaded('zip') ? 'فعال' : 'غیرفعال');
        foreach (['_storage' => ARIO_ROOT . '/_storage', '_storage/sessions' => ARIO_ROOT . '/_storage/sessions', '_storage/logs' => ARIO_ROOT . '/_storage/logs', 'uploads' => ARIO_ROOT . '/uploads'] as $label => $dir) {
            $ok = is_dir($dir) && is_writable($dir);
            $add('w_' . $label, 'پوشه قابل نوشتن: ' . $label, $ok, 'required', $ok ? 'بله' : 'خیر', 'دسترسی پوشه را 755 (یا 775) بگذارید.');
        }
        $probe = ARIO_ROOT . '/_storage/.write-test';
        $canWrite = @file_put_contents($probe, 'x') !== false; if ($canWrite) @unlink($probe);
        $add('write_test', 'نوشتن واقعی فایل در _storage', $canWrite, 'required', $canWrite ? 'موفق' : 'ناموفق');
        $mem = self::bytes((string)ini_get('memory_limit'));
        $add('memory', 'memory_limit ≥ 128MB', $mem === -1 || $mem >= 128 * 1048576, 'recommended', (string)ini_get('memory_limit'), 'برای import و پردازش تصویر.');
        $t = (int)ini_get('max_execution_time');
        $add('time', 'max_execution_time ≥ 30 ثانیه', $t === 0 || $t >= 30, 'recommended', $t === 0 ? 'نامحدود' : "$t ثانیه", 'import به قطعه‌های کوچک تقسیم می‌شود، ولی زمان بیشتر بهتر است.');
        $up = self::bytes((string)ini_get('upload_max_filesize'));
        $add('upload', 'upload_max_filesize ≥ 8MB', $up >= 8 * 1048576, 'recommended', (string)ini_get('upload_max_filesize'), 'برای تصویر محصول و فایل CSV.');
        $add('open_basedir', 'open_basedir', true, 'recommended', (string)(ini_get('open_basedir') ?: 'بدون محدودیت'));
        return $r;
    }

    /** پوشهٔ خصوصی بیرون از ریشهٔ وب (مثلاً /home/USER/ario-private-sina). null اگر ساخته نشد. */
    public static function privateDir(): ?string
    {
        $root = rtrim(str_replace('\\', '/', (string)(realpath(ARIO_ROOT) ?: ARIO_ROOT)), '/');
        $slug = preg_replace('/[^A-Za-z0-9_-]+/', '', basename($root)) ?: 'site';
        $cands = [];
        if (preg_match('#^(/home\d*/[^/]+)/(?:public_html|www|htdocs)(?:/|$)#', $root, $m)) $cands[] = $m[1] . '/ario-private-' . $slug;
        $cands[] = dirname($root) . '/ario-private-' . $slug;
        foreach ($cands as $d) {
            if (str_starts_with($d . '/', $root . '/')) continue;
            if ((is_dir($d) || @mkdir($d, 0750, true)) && is_writable($d)) { @file_put_contents($d . '/.htaccess', "Require all denied\n"); return $d; }
        }
        return null;
    }

    /** .htaccess را در بلوک مدیریت‌شده می‌نویسد و بخش‌های دیگر (مثلاً Directory Privacy کنترل‌پنل) را دست‌نخورده می‌گذارد. */
    public static function ensureHtaccess(): bool
    {
        $dist = ARIO_ROOT . '/htaccess.dist';
        if (!is_file($dist)) return is_file(ARIO_ROOT . '/.htaccess');
        $block = "# BEGIN ARIO\n" . rtrim((string)file_get_contents($dist)) . "\n# END ARIO\n";
        $file = ARIO_ROOT . '/.htaccess';
        $cur = is_file($file) ? (string)file_get_contents($file) : '';
        if (preg_match('/# BEGIN ARIO\n.*?# END ARIO\n?/s', $cur)) $new = preg_replace('/# BEGIN ARIO\n.*?# END ARIO\n?/s', str_replace('\\', '\\\\', $block), $cur);
        else $new = $block . ($cur !== '' ? "\n" . $cur : '');
        if ($new === $cur) return true;
        return @file_put_contents($file, $new, LOCK_EX) !== false;
    }
    public static function bytes(string $v): int
    {
        $v = trim($v); if ($v === '-1') return -1;
        $n = (int)$v; $u = strtolower(substr($v, -1));
        return match ($u) { 'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n };
    }
    public static function preflightOk(array $checks): bool
    {
        foreach ($checks as $c) if ($c['level'] === 'required' && !$c['ok']) return false;
        return true;
    }

    /** اتصال را می‌آزماید و پیش‌نیازهای دیتابیس را بررسی می‌کند. @return array{ok:bool,message:string,version?:string} */
    public static function testDb(string $host, string $name, string $user, string $pass, string $prefix): array
    {
        if (!preg_match('/^[A-Za-z0-9_]{1,20}$/', $prefix)) return ['ok' => false, 'message' => 'پیشوند جدول فقط حروف لاتین، عدد و _ (حداکثر ۲۰ نویسه).'];
        try {
            [$h, $port] = DB::splitHost($host);
            $pdo = DB::connect($h, $name, $user, $pass, $prefix, $port);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'اتصال برقرار نشد: ' . self::safeMsg($e->getMessage(), $pass)];
        }
        $ver = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
        $all = (int)DB::val('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()');
        $mine = (int)DB::val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE ?", [str_replace('_', '\\_', $prefix) . '%']);
        $hasArio = (int)DB::val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN (?, ?)", [$prefix . 'settings', $prefix . 'users']) === 2;
        $status = ['tables_total' => $all, 'tables_prefix' => $mine, 'state' => $mine === 0 ? ($all === 0 ? 'empty' : 'other_tables') : ($hasArio ? 'ario_existing' : 'prefix_conflict')];
        if ($status['state'] === 'ario_existing') {
            $rows = [];
            foreach (['users', 'products', 'articles', 'pages', 'leads'] as $t) { try { $rows[] = $t . '=' . (int)DB::val("SELECT COUNT(*) FROM `{$prefix}{$t}`"); } catch (\Throwable) {} }
            return ['ok' => false, 'resumable' => true, 'status' => $status, 'message' => 'در این دیتابیس نصب قبلی آریو با همین پیشوند هست (' . implode('، ', $rows) . '). چیزی پاک نمی‌شود؛ برای ادامه با همان نصب و داده‌ها گزینهٔ «ادامهٔ نصب قبلی» را بزنید، یا پیشوند دیگری بدهید.', 'version' => $ver];
        }
        if ($status['state'] === 'prefix_conflict') return ['ok' => false, 'status' => $status, 'message' => 'در این دیتابیس ' . $mine . ' جدول با همین پیشوند هست که جدول آریو نیست. چیزی پاک نمی‌شود؛ پیشوند دیگری بدهید.', 'version' => $ver];
        $note = $status['state'] === 'other_tables' ? ' (در دیتابیس ' . $all . ' جدول دیگر هست؛ دست‌نخورده می‌ماند)' : '';
        try {
            $pdo->exec("CREATE TABLE `{$prefix}_probe` (id INT PRIMARY KEY, t VARCHAR(20)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $pdo->exec("INSERT INTO `{$prefix}_probe` VALUES (1, 'نیم‌فاصله‌ی فارسی')");
            $back = (string)$pdo->query("SELECT t FROM `{$prefix}_probe` WHERE id = 1")->fetchColumn();
            $pdo->exec("DROP TABLE `{$prefix}_probe`");
            if ($back !== 'نیم‌فاصله‌ی فارسی') return ['ok' => false, 'message' => 'نمایه نویسه‌ها (utf8mb4) درست کار نمی‌کند.', 'version' => $ver];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'کاربر دیتابیس مجوز ساخت جدول ندارد یا utf8mb4 پشتیبانی نمی‌شود: ' . self::safeMsg($e->getMessage(), $pass), 'version' => $ver];
        }
        return ['ok' => true, 'status' => $status, 'message' => 'اتصال، ساخت جدول و ذخیره متن فارسی با موفقیت آزمایش شد.' . $note, 'version' => $ver];
    }
    private static function safeMsg(string $m, string $pass): string
    {
        return $pass !== '' ? str_replace($pass, '***', $m) : $m;
    }

    /**
     * نصب نهایی: config → جداول → مدیر → تنظیمات → صفحه خانه → برندها → (اختیاری) محصول نمونه.
     * @param array{db_host:string,db_name:string,db_user:string,db_pass:string,db_prefix:string,admin_user:string,admin_pass:string,admin_name:string,site_name:string,demo:bool} $in
     */
    public static function install(array $in): array
    {
        if (is_file(ARIO_STORAGE . '/install.lock')) throw new \RuntimeException('نصب قبلاً انجام شده است.');
        $t = self::testDb($in['db_host'], $in['db_name'], $in['db_user'], $in['db_pass'], $in['db_prefix']);
        $resume = !empty($in['resume']) && !empty($t['resumable']);
        if (!$t['ok'] && !$resume) throw new \RuntimeException($t['message']);
        if (!preg_match('/^[A-Za-z0-9_.\-]{3,40}$/', $in['admin_user'])) throw new \RuntimeException('نام کاربری مدیر: ۳ تا ۴۰ نویسه لاتین/عدد.');
        if (mb_strlen($in['admin_pass']) < 10) throw new \RuntimeException('گذرواژه مدیر دست‌کم ۱۰ نویسه باشد.');
        $log = [];
        $cfg = ['db_host' => $in['db_host'], 'db_name' => $in['db_name'], 'db_user' => $in['db_user'], 'db_pass' => $in['db_pass'], 'db_prefix' => $in['db_prefix'],
            'app_key' => bin2hex(random_bytes(32)), 'installed_at' => gmdate('c'), 'version' => ARIO_VERSION];
        if ($resume) { $old = @include ARIO_STORAGE . '/config.php'; }   // نصب قبلی فقط وقتی دوباره به همین دیتابیس وصل می‌شود؛ app_key تازه است و نشست‌ها بی‌اعتبار می‌شوند
        $base = Base::clean((string)($in['base_path'] ?? ''));
        $cfg['base_path'] = $base;
        $cfg['cookie_name'] = $base === '' ? 'ARIOSESS' : 'ARIO_' . substr(sha1($base . '|' . $in['db_name'] . '|' . $in['db_prefix']), 0, 8);
        $hosts = strtolower(trim((string)($in['localize_hosts'] ?? '')));
        if ($base !== '' && $hosts !== '' && preg_match('/^[a-z0-9.\-]+(,[a-z0-9.\-]+)*$/', $hosts)) $cfg['localize_hosts'] = $hosts;
        $cfg['test_mode'] = !empty($in['test_mode']) ? 1 : 0;
        $pd = self::privateDir(); if ($pd) $cfg['private_dir'] = $pd;
        if (!empty($in['media_source'])) $cfg['media_source'] = rtrim((string)$in['media_source'], '/');
        Config::write($cfg);
        $log[] = 'پیکربندی در _storage/config.php نوشته شد';
        try {
            $applied = Migrator::run();
            $log[] = ($resume ? 'جدول‌های نصب قبلی حفظ شد؛ مهاجرت‌های جدید: ' : 'جدول‌ها ساخته شد: ') . (implode(', ', $applied) ?: '—');
            if ($resume) {
                if (!DB::val('SELECT id FROM {p}users WHERE username = ?', [$in['admin_user']])) DB::insert('users', ['username' => $in['admin_user'], 'pass_hash' => password_hash($in['admin_pass'], PASSWORD_DEFAULT), 'display_name' => $in['admin_name'] ?: $in['admin_user'], 'role' => 'admin', 'active' => 1, 'created_at' => DB::now()]);
                else DB::exec('UPDATE {p}users SET pass_hash = ?, active = 1 WHERE username = ?', [password_hash($in['admin_pass'], PASSWORD_DEFAULT), $in['admin_user']]);
                Cache::bump();
                file_put_contents(ARIO_STORAGE . '/install.lock', gmdate('c') . "\n");
                $log[] = 'مدیر تنظیم شد و قفل نصب ایجاد شد (داده‌های قبلی دست‌نخورده)';
                return $log;
            }
            DB::insert('users', ['username' => $in['admin_user'], 'pass_hash' => password_hash($in['admin_pass'], PASSWORD_DEFAULT), 'display_name' => $in['admin_name'] ?: $in['admin_user'],
                'role' => 'admin', 'active' => 1, 'created_at' => DB::now()]);
            $log[] = 'کاربر مدیر ساخته شد';
            Settings::set('site_name', $in['site_name'] ?: 'گروه صنعتی آریو');
            Settings::set('robots_index', '0');
            Seed::homePage();
            $log[] = 'صفحه خانه و بلوک‌ها ساخته شد';
            $np = Seed::pages(); $log[] = 'صفحه‌های شرکتی/خدماتی از طرح ساخته شد (' . $np . ')';
            Rich::defaultFaqs();
            (new Importer())->seedBrands();
            $log[] = 'برندها (Felder Group ← Felder/Hammer و دیگر برندها) ساخته شد';
            Seed::landings();
            if ($in['demo']) { $n = Seed::demoProduct(); Seed::landings(); $log[] = 'محصول نمونه K945S (شناسه منبع 41802) از seed عمومی ساخته شد'; }
            Search::reindex(); Cache::bump();
            file_put_contents(ARIO_STORAGE . '/install.lock', gmdate('c') . "\n");
            $log[] = 'قفل نصب ایجاد شد';
        } catch (\Throwable $e) {
            if (!$resume) @unlink(Config::path());           // نصب نیمه‌کاره قابل تکرار بماند (جدول‌ها پاک نمی‌شوند)
            throw new \RuntimeException('نصب ناموفق: ' . self::safeMsg($e->getMessage(), $in['db_pass']) . ' (جدول‌های ساخته‌شده را پاک کنید یا پیشوند دیگری بدهید)');
        }
        return $log;
    }
}
