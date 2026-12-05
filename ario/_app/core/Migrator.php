<?php
declare(strict_types=1);
namespace Ario;

final class Migrator
{
    /** @return list<string> نسخه‌های اجراشده در این نوبت */
    public static function run(): array
    {
        DB::exec('CREATE TABLE IF NOT EXISTS {p}schema_migrations (version VARCHAR(40) NOT NULL, applied_at DATETIME NOT NULL, PRIMARY KEY (version)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $done = array_column(DB::all('SELECT version FROM {p}schema_migrations'), 'version');
        $files = glob(ARIO_APP . '/migrations/*.sql') ?: [];
        sort($files);
        $applied = [];
        foreach ($files as $f) {
            $ver = basename($f, '.sql');
            if (in_array($ver, $done, true)) continue;
            $sql = (string)file_get_contents($f);
            $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
            foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $stmt) DB::pdo()->exec(str_replace('{p}', DB::$prefix, $stmt));
            DB::insert('schema_migrations', ['version' => $ver, 'applied_at' => DB::now()]);
            $applied[] = $ver;
        }
        // مهاجرت‌های محتوایی PHP (فایل یک تابع برمی‌گرداند): همان جدول نسخه‌ها، فقط یک‌بار
        $done = array_column(DB::all('SELECT version FROM {p}schema_migrations'), 'version');
        $php = glob(ARIO_APP . '/migrations/*.php') ?: []; sort($php);
        foreach ($php as $f) {
            $ver = basename($f, '.php');
            if (in_array($ver, $done, true)) continue;
            $fn = require $f; if (is_callable($fn)) $fn();
            DB::insert('schema_migrations', ['version' => $ver, 'applied_at' => DB::now()]);
            $applied[] = $ver;
        }
        return $applied;
    }
}
