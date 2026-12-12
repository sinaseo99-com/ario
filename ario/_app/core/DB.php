<?php
declare(strict_types=1);
namespace Ario;

use PDO;
use PDOStatement;

/** پوشش نازک PDO. همه کوئری‌ها پارامتری‌اند؛ {p} با پیشوند جدول جایگزین می‌شود. */
final class DB
{
    private static ?PDO $pdo = null;
    public static string $prefix = 'ario_';

    public static function connect(string $host, string $name, string $user, string $pass, string $prefix = 'ario_', ?int $port = null): PDO
    {
        $dsn = 'mysql:host=' . $host . ($port ? ';port=' . $port : '') . ';dbname=' . $name . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+00:00'",
        ]);
        self::$prefix = $prefix;
        return self::$pdo = $pdo;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $c = Config::all();
            if (!$c) throw new \RuntimeException('برنامه نصب نشده است');
            [$host, $port] = self::splitHost((string)$c['db_host']);
            self::connect($host, (string)$c['db_name'], (string)$c['db_user'], (string)$c['db_pass'], (string)($c['db_prefix'] ?? 'ario_'), $port);
        }
        return self::$pdo;
    }

    /** «localhost:3307» → [host, port] */
    public static function splitHost(string $h): array
    {
        if (preg_match('/^(.+):(\d+)$/', $h, $m)) return [$m[1], (int)$m[2]];
        return [$h, null];
    }

    public static function q(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare(str_replace('{p}', self::$prefix, $sql));
        $st->execute($params);
        return $st;
    }
    public static function all(string $sql, array $params = []): array { return self::q($sql, $params)->fetchAll(); }
    public static function one(string $sql, array $params = []): ?array { $r = self::q($sql, $params)->fetch(); return $r === false ? null : $r; }
    public static function val(string $sql, array $params = []): mixed { $r = self::q($sql, $params)->fetchColumn(); return $r === false ? null : $r; }
    public static function exec(string $sql, array $params = []): int { return self::q($sql, $params)->rowCount(); }
    public static function insert(string $table, array $row): int
    {
        $cols = array_keys($row);
        $sql = 'INSERT INTO {p}' . $table . ' (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
        self::q($sql, array_values($row));
        return (int)self::pdo()->lastInsertId();
    }
    public static function update(string $table, array $row, string $where, array $params = []): int
    {
        $set = implode(',', array_map(fn($c) => "`$c`=?", array_keys($row)));
        return self::exec('UPDATE {p}' . $table . ' SET ' . $set . ' WHERE ' . $where, array_merge(array_values($row), $params));
    }
    public static function tx(callable $fn): mixed
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) return $fn();   // تو در تو: به تراکنش بیرونی می‌پیوندد
        $pdo->beginTransaction();
        try { $r = $fn(); $pdo->commit(); return $r; }
        catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
    public static function now(): string { return gmdate('Y-m-d H:i:s'); }
}
