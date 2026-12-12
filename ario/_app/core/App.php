<?php
declare(strict_types=1);
namespace Ario;

use Ario\Controllers as C;

final class App
{
    /** پس از جایگزینی دستی فایل‌ها (آپلود ZIP تازه) مهاجرت‌های جدید یک‌بار و با قفل اجرا می‌شوند؛ نشانهٔ اجرا در _storage/cache است. */
    private static function autoMigrate(): void
    {
        $files = array_merge(glob(ARIO_APP . '/migrations/*.sql') ?: [], glob(ARIO_APP . '/migrations/*.php') ?: []); sort($files);
        $mark = ARIO_STORAGE . '/cache/migrated-' . substr(sha1(implode('|', array_map('basename', $files)) . ARIO_VERSION), 0, 12);
        if (is_file($mark) || !is_dir(ARIO_STORAGE . '/cache') || !is_writable(ARIO_STORAGE . '/cache')) return;
        $lock = @fopen(ARIO_STORAGE . '/cache/migrate.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return;
        try { Migrator::run(); foreach (glob(ARIO_STORAGE . '/cache/migrated-*') ?: [] as $old) @unlink($old); @file_put_contents($mark, gmdate('c')); }
        catch (\Throwable $e) { @file_put_contents(ARIO_STORAGE . '/logs/error.log', '[' . gmdate('c') . '] migrate: ' . $e->getMessage() . "\n", FILE_APPEND); }
        finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    public static function run(): void
    {
        set_exception_handler([self::class, 'fail']);
        Base::start();
        // آزمون rewrite برای نصب‌کننده: مسیر فارسی و غیرفایلی باید به front controller برسد
        if (str_starts_with(Http::path(), '/_ario/ping')) { header('Cache-Control: no-store'); Http::text('ario-ok|' . rawurldecode(substr(Http::path(), strlen('/_ario/ping')))); }
        if (!Config::exists() || !is_file(ARIO_STORAGE . '/install.lock')) {
            if (is_dir(ARIO_ROOT . '/install')) Http::redirect('/install/');
            Http::text('برنامه نصب نشده است.', 'text/plain', 503);
        }
        self::autoMigrate();
        header('X-Content-Type-Options: nosniff');
        if (Config::get('test_mode') || Settings::get('robots_index') !== '1') header('X-Robots-Tag: noindex, nofollow');
        if (Config::get('test_mode')) { header('Cache-Control: no-cache, must-revalidate'); header('X-LiteSpeed-Cache-Control: no-cache'); }   // نسخهٔ آزمایشی: کش صفحه‌ای نگه داشته نشود
        header('Referrer-Policy: strict-origin-when-cross-origin');
        $path = Http::path();
        $method = Http::method();
        $key = Text::pathKey($path);

        if ($key === '' && (isset($_GET['s']) && is_string($_GET['s']))) { (new C\SearchController())->page(); return; }
        if ($key === '') { (new \Ario\Controllers\HomeController())->index(); return; }
        if (preg_match('#^blog/page/(\d+)$#', $key, $m)) { (int)$m[1] === 1 ? Http::redirect('/blog/', 301) : (new C\JournalController())->home((int)$m[1]); return; }
        if (preg_match('#^cat/([a-z0-9\-]+)(?:/page/(\d+))?$#', $key, $m) && \Ario\Journal::topicBySlug($m[1])) { $pn = isset($m[2]) ? (int)$m[2] : 1; $pn === 1 && isset($m[2]) ? Http::redirect(\Ario\Journal::topicUrl($m[1]), 301) : (new C\JournalController())->topic($m[1], $pn); return; }
        if (preg_match('#^author/([a-z0-9\-]+)$#', $key, $m) && \Ario\Journal::authorBySlug($m[1])) { (new C\JournalController())->author($m[1]); return; }
        if (preg_match('#^admin(/|$)#', $key)) { (new \Ario\Controllers\AdminController())->dispatch(substr($key, 5)); return; }
        switch ($key) {
            case 'robots.txt': (new C\SeoController())->robots(); return;
            case 'sitemap.xml': (new C\SeoController())->sitemap(); return;
            case 'inquiry': $method === 'POST' ? (new C\InquiryController())->submit() : (new C\InquiryController())->form(); return;
            case 'inquiry/thanks': (new C\InquiryController())->thanks(); return;
            case 'product': (new C\ListingController())->products(); return;
            case 'search': (new C\SearchController())->page(); return;
            case 'search/suggest': (new C\SearchController())->suggest(); return;
            case 'service-request': $method === 'POST' ? (new C\InquiryController())->service() : self::notFound(); return;
            case 'cron/run':
                if (!hash_equals(\Ario\Backup::cronToken(), Http::get('token'))) { http_response_code(403); exit('forbidden'); }
                Http::json(['ok' => true] + \Ario\Backup::cron()); return;
            case 'compare': (new C\CompareController())->table(); return;
            case 'feedback': $method === 'POST' ? (new C\FeedbackController())->submit() : self::notFound(); return;
            case 'blog': (new C\JournalController())->home(1); return;
            case 'all-posts': (new C\JournalController())->home(1, true); return;
            case 'blog/search': (new C\JournalController())->search(); return;
            case 'blog/comment': $method === 'POST' ? (new C\JournalController())->comment() : self::notFound(); return;
            case 'blog/newsletter': $method === 'POST' ? (new C\JournalController())->newsletter() : Http::redirect('/blog/#newsletter', 301); return;
        }
        if ($rd = DB::one('SELECT id, to_path, code FROM {p}redirects WHERE from_hash = ? AND enabled = 1', [Text::pathHash($path)])) { DB::exec('UPDATE {p}redirects SET hits = hits + 1 WHERE id = ?', [$rd['id']]); Http::redirect($rd['to_path'], (int)$rd['code']); }
        if (($cat = DB::one('SELECT * FROM {p}categories WHERE public_path IS NOT NULL AND public_path = ?', [$key])) ||
            ($cat = self::categoryByKey($key))) { (new C\ListingController())->category($cat); return; }
        if (preg_match('#^brand/([a-z0-9\-]+)$#', $key, $bm) && ($br = DB::one("SELECT * FROM {p}brands WHERE slug = ? AND kind = 'brand' AND filter_value IS NULL", [$bm[1]]))) { (new C\LandingController())->brand($br); return; }
        $link = DB::one('SELECT target_type, target_id, path_raw, is_canonical FROM {p}permalinks WHERE path_hash = ?', [Text::pathHash($path)]);
        if ($link && $link['target_type'] === 'product' && ($p = Catalog::byPath($path))) { (new C\ProductController())->show($p, $path); return; }
        if ($link && $link['target_type'] === 'page' && ($pg = DB::one('SELECT * FROM {p}pages WHERE id = ?', [$link['target_id']]))) {
            $canon = (string)DB::val("SELECT path_raw FROM {p}permalinks WHERE target_type = 'page' AND target_id = ? AND is_canonical = 1 LIMIT 1", [$pg['id']]);
            (new C\PageController())->show($pg, $path, $canon ?: $link['path_raw']); return;
        }
        if ($link && $link['target_type'] === 'article' && ($a = DB::one('SELECT * FROM {p}articles WHERE id = ?', [$link['target_id']]))) {
            $canon = (string)DB::val("SELECT path_raw FROM {p}permalinks WHERE target_type = 'article' AND target_id = ? AND is_canonical = 1 LIMIT 1", [$a['id']]);
            $prev = $a['status'] !== 'published' && Http::get('preview') === '1' && \Ario\Auth::user() && \Ario\Auth::can('articles');
            (new C\ArticleController())->show($a, $canon ?: $link['path_raw'], $prev); return;
        }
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
        echo Layout::page(['title' => 'صفحه پیدا نشد | آریو', 'robots' => 'noindex,nofollow', 'css' => 'seven', 'js' => ['navigation', 'finish', 'page-motion', 'search', 'seven']], Pages::notFoundMain());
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
