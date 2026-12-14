<?php
declare(strict_types=1);
/** راه‌اندازی مشترک: autoload، منطقه زمانی، رمزگذاری، توابع کمکی. */
if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('این نسخه از آریو به PHP 8.1 یا بالاتر نیاز دارد. نسخه فعلی: ' . PHP_VERSION);
}
if (!defined('ARIO_ROOT')) define('ARIO_ROOT', dirname(__DIR__));
const ARIO_VERSION = '0.5.2-sina';
const ARIO_APP = __DIR__;
define('ARIO_STORAGE', ARIO_ROOT . '/_storage');

@ini_set('display_errors', '0'); @ini_set('log_errors', '1'); @ini_set('expose_php', '0');   // خطا هرگز به بازدیدکننده نشان داده نمی‌شود
mb_internal_encoding('UTF-8');
date_default_timezone_set('Asia/Tehran');

spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'Ario\\', 5) !== 0) return;
    $rel = str_replace('\\', '/', substr($class, 5));
    $file = str_starts_with($rel, 'Controllers/') ? ARIO_APP . '/controllers/' . substr($rel, 12) . '.php' : ARIO_APP . '/core/' . $rel . '.php';
    if (is_file($file)) require $file;
});

/** escape برای HTML */
function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

if (PHP_SAPI !== 'cli') \Ario\Http::securityHeaders();   // هدرهای امنیتی پایه برای همهٔ درخواست‌ها
