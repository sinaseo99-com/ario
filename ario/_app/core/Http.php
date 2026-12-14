<?php
declare(strict_types=1);
namespace Ario;

final class Http
{
    public static function method(): string { return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'); }

    /** مسیر خام درخواست (بدون query) به صورت رمزگشایی‌شده؛ نرمال‌سازی بعداً در Text::pathKey */
    public static function path(): string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $q = strpos($uri, '?');
        $raw = Base::strip($q === false ? $uri : substr($uri, 0, $q));
        $raw = preg_replace('#/{2,}#', '/', $raw) ?? '/';   // «/product//» با «/product/» یکی خوانده می‌شود، بدون ریدایرکت
        return $raw === '' ? '/' : $raw;
    }
    /** هدرهای امنیتی پایه برای همهٔ پاسخ‌ها (سازگار با اسکریپت/استایل درون‌خطی فعلی؛ فقط قابِ بیگانه، base، فرم بیرونی و plugin را می‌بندد). */
    public static function securityHeaders(): void
    {
        if (headers_sent()) return;
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header("Content-Security-Policy: base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'");
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
        header('Cross-Origin-Opener-Policy: same-origin');
        header_remove('X-Powered-By');
        if (self::isHttps()) header('Strict-Transport-Security: max-age=31536000');
    }
    public static function ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; }
    public static function ipHash(): string { return sha1(self::ip() . '|' . Config::get('app_key', '')); }
    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') || ($_SERVER['SERVER_PORT'] ?? '') === '443';
    }
    /** آدرس پایه سایت. اگر در تنظیمات base_url باشد همان، وگرنه از درخواست. */
    public static function baseUrl(): string
    {
        $cfg = trim((string)Settings::get('base_url', ''));
        if ($cfg !== '') return rtrim($cfg, '/');
        return self::origin() . Base::prefix();
    }
    /** scheme://host بدون مسیر پایه */
    public static function origin(): string
    {
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        if (!preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)) $host = 'localhost';
        return (self::isHttps() ? 'https' : 'http') . '://' . $host;
    }
    public static function redirect(string $to, int $code = 302): never
    {
        header('Location: ' . Base::url($to), true, $code);
        exit;
    }
    public static function json(array $data, int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(Base::json($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    public static function text(string $body, string $type = 'text/plain', int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: ' . $type . '; charset=utf-8');
        echo $body;
        exit;
    }
    public static function post(string $key, string $default = ''): string
    {
        $v = $_POST[$key] ?? $default;
        return is_string($v) ? $v : $default;
    }
    public static function get(string $key, string $default = ''): string
    {
        $v = $_GET[$key] ?? $default;
        return is_string($v) ? $v : $default;
    }
}
