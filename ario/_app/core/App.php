<?php
declare(strict_types=1);
namespace Ario;

use Ario\Controllers as C;

final class App
{
    public static function run(): void
    {
        set_exception_handler([self::class, 'fail']);
        // آزمون rewrite برای نصب‌کننده: مسیر فارسی و غیرفایلی باید به front controller برسد
        if (str_starts_with(Http::path(), '/_ario/ping')) { header('Cache-Control: no-store'); Http::text('ario-ok|' . rawurldecode(substr(Http::path(), strlen('/_ario/ping')))); }
        if (!Config::exists() || !is_file(ARIO_STORAGE . '/install.lock')) {
            if (is_dir(ARIO_ROOT . '/install')) Http::redirect('/install/');
            Http::text('برنامه نصب نشده است.', 'text/plain', 503);
        }
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        $path = Http::path();
        $method = Http::method();
        $key = Text::pathKey($path);

        if ($key === '') { (new \Ario\Controllers\HomeController())->index(); return; }
        if (preg_match('#^admin(/|$)#', $key)) { (new \Ario\Controllers\AdminController())->dispatch(substr($key, 5)); return; }
        switch ($key) {
            case 'robots.txt': (new C\SeoController())->robots(); return;
            case 'sitemap.xml': (new C\SeoController())->sitemap(); return;
            case 'inquiry': $method === 'POST' ? (new C\InquiryController())->submit() : (new C\InquiryController())->form(); return;
            case 'inquiry/thanks': (new C\InquiryController())->thanks(); return;
            case 'product': (new C\ListingController())->products(); return;
        }
        if (($cat = DB::one('SELECT * FROM {p}categories WHERE public_path IS NOT NULL AND public_path = ?', [$key])) ||
            ($cat = self::categoryByKey($key))) { (new C\ListingController())->category($cat); return; }
        if ($p = Catalog::byPath($path)) { (new C\ProductController())->show($p, $path); return; }
        self::notFound();
    }

    private static function categoryByKey(string $key): ?array
    {
        foreach (DB::all('SELECT * FROM {p}categories WHERE public_path IS NOT NULL') as $c) if (Text::pathKey($c['public_path']) === $key) return $c;
        return null;
    }

    public static function notFound(): never
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        $main = '<main class="catalogpage"><div class="detail"><div class="detailcopy"><h1>صفحه پیدا نشد</h1><p>نشانی واردشده در سایت آریو وجود ندارد یا جابه‌جا شده است.</p><a class="action" href="/">بازگشت به خانه</a> <a class="action" href="/product/">همه محصولات</a></div></div></main>';
        echo Layout::page(['title' => 'صفحه پیدا نشد | آریو', 'robots' => 'noindex,nofollow', 'css' => ['design', 'studio', 'collection', 'editorial', 'finish', 'modern', 'catalog', 'ario']], $main);
        exit;
    }

    public static function fail(\Throwable $e): void
    {
        $dir = ARIO_STORAGE . '/logs';
        if (is_dir($dir) && is_writable($dir)) @file_put_contents($dir . '/error.log', '[' . gmdate('c') . '] ' . get_class($e) . ': ' . preg_replace('/\b09\d{9}\b/', '09*********', $e->getMessage()) . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n", FILE_APPEND | LOCK_EX);
        if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=utf-8'); }
        echo '<!doctype html><meta charset="utf-8"><title>خطا</title><body style="font-family:sans-serif;padding:3rem;direction:rtl"><h1>خطای سرور</h1><p>مشکلی پیش آمد. لطفاً چند دقیقه بعد دوباره تلاش کنید.</p>';
        if (Config::get('debug')) echo '<pre dir="ltr">' . e($e->getMessage()) . "\n" . e($e->getTraceAsString()) . '</pre>';
    }
}
