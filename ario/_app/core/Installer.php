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
        $exists = DB::val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE ?", [str_replace('_', '\_', $prefix) . '%']);
        if ((int)$exists > 0) return ['ok' => false, 'message' => 'در این دیتابیس با همین پیشوند جدول وجود دارد. پیشوند دیگری بدهید یا دیتابیس خالی بسازید.', 'version' => $ver];
        try {
            $pdo->exec("CREATE TABLE `{$prefix}_probe` (id INT PRIMARY KEY, t VARCHAR(20)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $pdo->exec("INSERT INTO `{$prefix}_probe` VALUES (1, 'نیم‌فاصله‌ی فارسی')");
            $back = (string)$pdo->query("SELECT t FROM `{$prefix}_probe` WHERE id = 1")->fetchColumn();
            $pdo->exec("DROP TABLE `{$prefix}_probe`");
            if ($back !== 'نیم‌فاصله‌ی فارسی') return ['ok' => false, 'message' => 'نمایه نویسه‌ها (utf8mb4) درست کار نمی‌کند.', 'version' => $ver];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'کاربر دیتابیس مجوز ساخت جدول ندارد یا utf8mb4 پشتیبانی نمی‌شود: ' . self::safeMsg($e->getMessage(), $pass), 'version' => $ver];
        }
        return ['ok' => true, 'message' => 'اتصال، ساخت جدول و ذخیره متن فارسی با موفقیت آزمایش شد.', 'version' => $ver];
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
        if (!$t['ok']) throw new \RuntimeException($t['message']);
        if (!preg_match('/^[A-Za-z0-9_.\-]{3,40}$/', $in['admin_user'])) throw new \RuntimeException('نام کاربری مدیر: ۳ تا ۴۰ نویسه لاتین/عدد.');
        if (mb_strlen($in['admin_pass']) < 10) throw new \RuntimeException('گذرواژه مدیر دست‌کم ۱۰ نویسه باشد.');
        $log = [];
        $cfg = ['db_host' => $in['db_host'], 'db_name' => $in['db_name'], 'db_user' => $in['db_user'], 'db_pass' => $in['db_pass'], 'db_prefix' => $in['db_prefix'],
            'app_key' => bin2hex(random_bytes(32)), 'installed_at' => gmdate('c'), 'version' => ARIO_VERSION];
        Config::write($cfg);
        $log[] = 'پیکربندی در _storage/config.php نوشته شد';
        try {
            $applied = Migrator::run();
            $log[] = 'جدول‌ها ساخته شد: ' . implode(', ', $applied);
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
            @unlink(Config::path());           // نصب نیمه‌کاره قابل تکرار بماند
            throw new \RuntimeException('نصب ناموفق: ' . self::safeMsg($e->getMessage(), $in['db_pass']) . ' (جدول‌های ساخته‌شده را پاک کنید یا پیشوند دیگری بدهید)');
        }
        return $log;
    }
}
