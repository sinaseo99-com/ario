<?php
declare(strict_types=1);
namespace Ario;

/** توکن امضاشده بدون نشست (برای فرم‌های عمومی و سازگار با کش) + توکن نشست برای پنل. */
final class Csrf
{
    private const TTL = 21600; // ۶ ساعت

    public static function public(string $purpose): string
    {
        $ts = time();
        return $ts . '.' . hash_hmac('sha256', $purpose . '|' . $ts, (string)Config::get('app_key'));
    }
    public static function verifyPublic(string $purpose, string $token): bool
    {
        if (!preg_match('/^(\d{10})\.([a-f0-9]{64})$/', $token, $m)) return false;
        $age = time() - (int)$m[1];
        if ($age < -60 || $age > self::TTL) return false;
        return hash_equals(hash_hmac('sha256', $purpose . '|' . $m[1], (string)Config::get('app_key')), $m[2]);
    }
    public static function session(): string
    {
        Auth::start();
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
        return $_SESSION['csrf'];
    }
    public static function verifySession(string $token): bool
    {
        Auth::start();
        return !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
    }
}
